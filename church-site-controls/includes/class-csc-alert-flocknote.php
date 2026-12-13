<?php
/**
 * Review-only Flocknote RSS importer. No automatic publication or
 * inference of expiration. Existing feed entries are baselined on first poll.
 */
final class CSC_Alert_Flocknote {
    const OPTION = 'csc_alert_flocknote_review_v1';
    const MAX_BYTES = 524288;
    const CRON = 'csc_alert_flocknote_tick';
    const INTERVAL = 'csc_alert_every_two_minutes';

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
                strlen($row['title']) > 240 || strlen($row['message']) > 4000) { continue; }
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
        $state['last_attempt'] = $now;
        $state['last_error'] = '';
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
    public static function scheduled_enabled() {
        return CSC_Parish_Alerts::authorized() && self::configured() &&
            defined('CSC_ALERT_FLOCKNOTE_SCHEDULE_ENABLED') && CSC_ALERT_FLOCKNOTE_SCHEDULE_ENABLED === true;
    }
    public static function schedules($schedules) {
        $schedules[self::INTERVAL] = array('interval'=>120,'display'=>'Parish Alerts — every two minutes');
        return $schedules;
    }
    public static function reconcile_schedule() {
        if (!CSC_Parish_Alerts::authorized() || !current_user_can('manage_options')) { return; }
        if (self::scheduled_enabled()) {
            if (!wp_next_scheduled(self::CRON)) {
                wp_schedule_event(time()+120,self::INTERVAL,self::CRON);
            }
        } elseif (wp_next_scheduled(self::CRON)) {
            wp_clear_scheduled_hook(self::CRON);
        }
    }
    public static function deactivate() { wp_clear_scheduled_hook(self::CRON); }
    public static function tick() {
        if (self::scheduled_enabled()) { self::poll_once(); }
    }
    // Read only review candidates, never publish. Preserve the existing baseline
    // and queue on any network or parsing error.
    public static function poll_once() {
        if (!CSC_Parish_Alerts::authorized() || !self::configured()) {
            return new WP_Error('csc_rss_disabled','Flocknote review is disabled.');
        }
        $before = self::state();
        if (!is_array($before) || (isset($before['baseline']) &&
            (!isset($before['seen'],$before['candidates']) || !is_array($before['seen']) || !is_array($before['candidates'])))) {
            return new WP_Error('csc_rss_state','Flocknote review storage needs attention.');
        }
        $now = time();
        if (($before['last_attempt'] ?? 0) > $now-20) {
            return new WP_Error('csc_rss_busy','A check was just started. Try again shortly.');
        }
        // Reserve the attempt with the same atomic option write. A simultaneous
        // request cannot reserve it; a crashed request recovers after 20 seconds.
        $reserved = $before;
        $reserved['last_attempt'] = $now;
        if (!self::persist($before,$reserved)) {
            return new WP_Error('csc_rss_busy','Another Flocknote check is in progress.');
        }
        $response = wp_safe_remote_get(CSC_ALERT_FLOCKNOTE_FEED_URL,array(
            'timeout'=>8,'redirection'=>0,'limit_response_size'=>self::MAX_BYTES,'sslverify'=>true));
        $error = '';
        if (is_wp_error($response)) {
            $code = sanitize_key($response->get_error_code());
            if ($code === 'http_request_not_executed') {
                $error = 'WordPress blocked the HTTP request. Check the outbound HTTP allowlist for rss.flocknote.com.';
            } else {
                $error = 'Flocknote connection failed ('.($code ?: 'unknown_error').'). Check connectivity and SSL.';
            }
        } elseif (wp_remote_retrieve_response_code($response) !== 200) {
            $error = 'Flocknote returned HTTP '.(int)wp_remote_retrieve_response_code($response).'.';
        } else {
            $rows = self::parse(wp_remote_retrieve_body($response));
            if (is_wp_error($rows)) { $error = $rows->get_error_message(); }
        }
        $next = $error === '' ? self::advance($reserved,$rows,time()) : $reserved;
        if ($error !== '') { $next['last_error'] = $error; }
        // Ensure a completed failed request differs from its reservation, even
        // if the previous attempt had exactly the same error.
        $next['completed_attempt'] = $now;
        if (!self::persist($reserved,$next)) {
            return new WP_Error('csc_rss_busy','Review state changed during the check.');
        }
        if ($error !== '') { return new WP_Error('csc_rss_fetch',$error); }
        $automatic=CSC_Parish_Alerts::process_automatic($next['candidates'],time());
        return $automatic;
    }
    public static function poll() {
        if (!CSC_Parish_Alerts::can_manage() || !self::configured()) {
            wp_die('Flocknote review is not enabled or you lack permission.','',array('response'=>403));
        }
        check_admin_referer('csc_alert_flocknote_poll');
        $result = self::poll_once();
        if (is_wp_error($result) && $result->get_error_code() !== 'csc_rss_fetch') {
            wp_die(esc_html($result->get_error_message()));
        }
        wp_safe_redirect(admin_url('admin.php?page=parish-alerts'));
        exit;
    }
    public static function candidate($guid,$now) {
        if (!self::configured() || !CSC_Parish_Alerts::can_manage() || !is_string($guid) ||
            !preg_match('/^[a-f0-9]{64}$/D',$guid)) { return null; }
        $state = self::state();
        $row = $state['candidates'][$guid] ?? null;
        return is_array($row) && $row['published'] >= $now-2*DAY_IN_SECONDS ? $row : null;
    }
    public static function review_panel($records = array()) {
        if (!CSC_Parish_Alerts::can_manage()) { return; }
        echo '<h2>Flocknote review</h2><p>Imported email body excerpts are review-only. Complete explicitly marked subjects may publish only when automatic publication is enabled. Confirm the original message before manually publishing a review item.</p>';
        if (!self::configured()) { echo '<p>Flocknote review is disabled pending configuration.</p>'; return; }
        $state = self::state();
        $scheduled = self::scheduled_enabled();
        echo '<p><strong>Automatic publication: '.(CSC_Alert_Automatic::enabled()?'Enabled':'OFF — private demonstration and review only').'</strong></p>';
        $decisions=CSC_Parish_Alerts::automatic_decisions();
        echo '<p>Scheduled review: '.($scheduled ? 'Enabled (two-minute target; WordPress Cron is traffic-dependent).' : 'Off — manual checks only.').'</p>';
        if ($scheduled) {
            $next = wp_next_scheduled(self::CRON);
            echo '<p>Next scheduled check: '.esc_html($next ? wp_date('Y-m-d H:i:s',$next,new DateTimeZone('America/Chicago')).' Central Time' : 'Not registered; an administrator must reload this page.').'</p>';
        }
        if (!empty($state['last_attempt'])) {
            echo '<p>Last attempt: '.esc_html(wp_date('Y-m-d H:i:s',$state['last_attempt'],new DateTimeZone('America/Chicago'))).' Central Time.</p>';
        }
        if (!empty($state['last_error'])) {
            echo '<div class="notice notice-error"><p>'.esc_html($state['last_error']).' Existing alerts are unchanged.</p></div>';
        } elseif ($scheduled && !empty($state['last_success']) && time()-$state['last_success'] > 600) {
            echo '<div class="notice notice-warning"><p>No successful scheduled check in the last ten minutes. Verify WordPress Cron.</p></div>';
        }
        if (!empty($state['last_success'])) {
            echo '<p>Last successful check: '.esc_html(wp_date('Y-m-d H:i',$state['last_success'],new DateTimeZone('America/Chicago'))).' Central Time.</p>';
        } else { echo '<p>The first check records existing messages without importing them.</p>'; }
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="csc_alert_flocknote_poll">';
        wp_nonce_field('csc_alert_flocknote_poll');
        submit_button('Check Flocknote now','secondary');
        echo '</form>';
        foreach (array_reverse($state['candidates'] ?? array(),true) as $guid=>$row) {
            if ($row['published'] < time()-2*DAY_IN_SECONDS) { continue; }
            $existing = '';
            foreach ($records as $id=>$saved) {
                if (($saved['source_guid'] ?? '') === $guid) { $existing = $id; break; }
            }
            $link = add_query_arg(array('page'=>'parish-alerts', ($existing ? 'edit' : 'source')=>($existing ?: $guid)),admin_url('admin.php'));
            $decision=$decisions[$guid] ?? null;
            echo '<div class="notice notice-info"><p><strong>'.esc_html($row['title']).'</strong></p><p>'.esc_html($row['message']).'</p><p>Review excerpt only — may be truncated.</p>';
            if ($decision) { echo '<p><strong>'.esc_html(ucfirst($decision['result'])).':</strong> '.esc_html($decision['reason']).'</p>'; }
            if (!$decision || $decision['result']==='review' || $existing) {
                echo '<p><a class="button" href="'.esc_url($link).'">'.($existing ? 'Open linked alert' : 'Prepare draft from message').'</a></p>';
            }
            echo '</div>';
        }
    }
}
add_action('admin_post_csc_alert_flocknote_poll',array('CSC_Alert_Flocknote','poll'));
add_filter('cron_schedules',array('CSC_Alert_Flocknote','schedules'));
add_action('admin_init',array('CSC_Alert_Flocknote','reconcile_schedule'));
add_action(CSC_Alert_Flocknote::CRON,array('CSC_Alert_Flocknote','tick'));
