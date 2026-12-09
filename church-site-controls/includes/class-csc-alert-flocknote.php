<?php
/**
 * Review-only Flocknote RSS importer. No automatic publication, cron or
 * inference of expiration. Existing feed entries are baselined on first poll.
 */
final class CSC_Alert_Flocknote {
    const OPTION = 'csc_alert_flocknote_review_v1';
    const MAX_BYTES = 524288;

    public static function parse($xml) {
        if (!is_string($xml) || strlen($xml) >= self::MAX_BYTES ||
            preg_match('/<!DOCTYPE|<!ENTITY/i',$xml) || !function_exists('simplexml_load_string')) {
            return new WP_Error('csc_rss_invalid','Feed is too large, unsafe, or XML support is unavailable.');
        }
        $prior = libxml_use_internal_errors(true);
        try {
            $root = simplexml_load_string($xml,'SimpleXMLElement',LIBXML_NONET | LIBXML_NOCDATA);
            if (!$root || $root->getName() !== 'rss' || !isset($root->channel)) {
                return new WP_Error('csc_rss_invalid','Expected a valid RSS channel.');
            }
            $rows = array();
            foreach ($root->channel->item as $item) {
                $guid = trim((string)$item->guid);
                if ($guid === '' || strlen($guid) > 1024) {
                    return new WP_Error('csc_rss_guid','An RSS item is missing its stable identifier.');
                }
                $title = sanitize_text_field((string)$item->title);
                $category = CSC_Alert_Rules::category($title);
                $date = trim((string)$item->pubDate);
                // RSS publication time only; never use it as event time or expiry.
                $ts = preg_match('/^(?:[A-Za-z]{3}, )?\d{1,2} [A-Za-z]{3} \d{4} \d{2}:\d{2}(?::\d{2})? (?:[+-]\d{4}|GMT|UTC)$/D',$date)
                    ? strtotime($date) : false;
                $message = sanitize_textarea_field(html_entity_decode(wp_strip_all_tags((string)$item->description),ENT_QUOTES | ENT_HTML5,'UTF-8'));
                $rows[] = array('guid'=>hash('sha256',$guid),'category'=>$category,'title'=>$title,
                    'message'=>$message,'published'=>$ts === false ? null : $ts);
                if (count($rows) > 100) { return new WP_Error('csc_rss_size','Unexpected number of RSS entries.'); }
            }
            return $rows;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prior);
        }
    }
    public static function advance($state,$rows,$now) {
        $initial = !isset($state['baseline']);
        if ($initial) { $state = array('baseline'=>$now,'seen'=>array(),'candidates'=>array()); }
        foreach ($rows as $row) {
            $guid = $row['guid'];
            if (isset($state['seen'][$guid])) { continue; }
            $state['seen'][$guid] = $now;
            if ($initial || !$row['category'] || !is_int($row['published']) ||
                $row['published'] <= $state['baseline'] ||
                $row['published'] < $now-2*DAY_IN_SECONDS || $row['published'] > $now+300 ||
                $row['message'] === '' || strlen($row['title']) > 240 || strlen($row['message']) > 4000) { continue; }
            $fingerprint = CSC_Alert_Rules::fingerprint($row['category'],$row['title'],$row['message']);
            $duplicate = false;
            foreach ($state['candidates'] as $candidate) {
                if ($candidate['fingerprint'] === $fingerprint && abs($candidate['published']-$row['published']) <= 6*HOUR_IN_SECONDS) {
                    $duplicate = true; break;
                }
            }
            if (!$duplicate) {
                $state['candidates'][$guid] = $row + array('fingerprint'=>$fingerprint,'received'=>$now);
            }
        }
        // Old records cannot be replayed into the review queue: the publication
        // age/baseline checks are independent of the seen GUID retention.
        $state['seen'] = array_filter($state['seen'],static function($at) use($now){return $at >= $now-14*DAY_IN_SECONDS;});
        $state['candidates'] = array_filter($state['candidates'],static function($row) use($now){return $row['published'] >= $now-2*DAY_IN_SECONDS;});
        $state['last_success'] = $now;
        return $state;
    }
    private static function state() { return get_option(self::OPTION,array()); }
    private static function persist($before,$after) {
        global $wpdb;
        if (get_option(self::OPTION,null) === null) {
            if ($before !== array()) { return false; }
            $changed = $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",
                self::OPTION,maybe_serialize($after)));
        } else {
            $changed = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s",
                maybe_serialize($after),self::OPTION,maybe_serialize($before)));
        }
        wp_cache_delete(self::OPTION,'options');
        wp_cache_delete('notoptions','options');
        wp_cache_delete('alloptions','options');
        return $changed === 1;
    }
    public static function configured() {
        return defined('CSC_ALERT_FLOCKNOTE_REVIEW_ENABLED') && CSC_ALERT_FLOCKNOTE_REVIEW_ENABLED === true &&
            defined('CSC_ALERT_FLOCKNOTE_FEED_URL') && is_string(CSC_ALERT_FLOCKNOTE_FEED_URL) &&
            preg_match('~^https://rss\.flocknote\.com/[0-9]+$~D', CSC_ALERT_FLOCKNOTE_FEED_URL) === 1;
    }
    public static function poll() {
        if (!CSC_Parish_Alerts::can_manage() || !self::configured()) {
            wp_die('Flocknote review is not enabled or you lack permission.','',array('response'=>403));
        }
        check_admin_referer('csc_alert_flocknote_poll');
        $before = self::state();
        $response = wp_safe_remote_get(CSC_ALERT_FLOCKNOTE_FEED_URL,array('timeout'=>8,'redirection'=>0,'limit_response_size'=>self::MAX_BYTES,'sslverify'=>true));
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            wp_die('Flocknote fetch failed. Existing alerts are unchanged.');
        }
        $rows = self::parse(wp_remote_retrieve_body($response));
        if (is_wp_error($rows)) { wp_die(esc_html($rows->get_error_message())); }
        $next = self::advance($before,$rows,time());
        if (!self::persist($before,$next)) { wp_die('Review state changed; reload and try again.','',array('response'=>409)); }
        wp_safe_redirect(admin_url('admin.php?page=parish-alerts'));
        exit;
    }
    public static function review_panel() {
        if (!CSC_Parish_Alerts::can_manage()) { return; }
        echo '<h2>Flocknote review</h2><p>Imported excerpts never publish automatically. Confirm the full original message, affected service, and expiration before manually creating an alert.</p>';
        if (!self::configured()) { echo '<p>Flocknote review is disabled pending configuration.</p>'; return; }
        $state = self::state();
        if (!empty($state['last_success'])) {
            echo '<p>Last successful check: '.esc_html(wp_date('Y-m-d H:i',$state['last_success'],new DateTimeZone('America/Chicago'))).' Central Time.</p>';
        } else { echo '<p>The first check records existing messages without importing them.</p>'; }
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="csc_alert_flocknote_poll">';
        wp_nonce_field('csc_alert_flocknote_poll');
        submit_button('Check Flocknote now','secondary');
        echo '</form>';
        foreach (array_reverse($state['candidates'] ?? array(),true) as $row) {
            if ($row['published'] < time()-2*DAY_IN_SECONDS) { continue; }
            echo '<div class="notice notice-info"><p><strong>'.esc_html($row['title']).'</strong></p><p>'.esc_html($row['message']).'</p><p>Review excerpt only — may be truncated. Create a manual alert above after verifying the original.</p></div>';
        }
    }
}
add_action('admin_post_csc_alert_flocknote_poll',array('CSC_Alert_Flocknote','poll'));
