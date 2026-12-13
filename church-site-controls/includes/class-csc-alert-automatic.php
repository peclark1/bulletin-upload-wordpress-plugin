<?php
/**
 * Conservative automatic alert protocol and shared live/demo state transition.
 * RSS descriptions are excerpts, never authoritative public alert text.
 */
final class CSC_Alert_Automatic {
    const ZONE = 'America/Chicago';
    const DEMO_OPTION = 'csc_alert_demo_v1';

    public static function enabled() {
        return CSC_Parish_Alerts::enabled() && CSC_Alert_Flocknote::configured() &&
            defined('CSC_ALERT_FLOCKNOTE_AUTO_ENABLED') && CSC_ALERT_FLOCKNOTE_AUTO_ENABLED === true &&
            self::cutoff() !== null;
    }

    // Explicit activation boundary prevents a newly enabled system replaying
    // messages from before launch. Set again at each intentional reactivation.
    public static function cutoff() {
        if (!defined('CSC_ALERT_FLOCKNOTE_AUTO_START') || !is_string(CSC_ALERT_FLOCKNOTE_AUTO_START)) { return null; }
        return CSC_Alert_Rules::local_timestamp(CSC_ALERT_FLOCKNOTE_AUTO_START,new DateTimeZone(self::ZONE));
    }

    public static function local_day($ts) {
        return (new DateTimeImmutable('@'.$ts))->setTimezone(new DateTimeZone(self::ZONE))->format('Y-m-d');
    }

    public static function interpret($row,$now) {
        $subject = $row['title'] ?? '';
        $category = CSC_Alert_Rules::category($subject);
        $published = $row['published'] ?? null;
        if (!$category || !is_int($published) || $published > $now || $published < $now-172800) {
            return new WP_Error('review','Not a fresh, explicitly marked alert.');
        }
        // The final date is a deliberately simple completeness/expiry marker.
        // "today" is resolved using the original message's Central date.
        // Updates name the exact original public headline, not an arbitrary
        // guess at which unrelated cancellation should disappear.
        if (strlen($subject)>240 || preg_match('/\.\.\.|…/u',$subject) ||
            !preg_match('/^(?:WEATHER ALERT|CANCELLATION|PARISH ALERT):\s*(?:(UPDATE):\s*)?([^|]+?)\s*\|\s*through\s+(today|\d{4}-\d{2}-\d{2})(?:\s*\|\s*replaces\s+([^|]+))?$/D',$subject,$m)) {
            return new WP_Error('review','Use a complete headline followed by | through today or | through YYYY-MM-DD.');
        }
        $update = !empty($m[1]);
        $title = trim($m[2]);
        $replaces = trim($m[4] ?? '');
        if ($title === '' || strlen($title)>160 || ($update !== ($replaces !== '')) ||
            preg_match('/\b(?:tomorrow|yesterday|next week)\b/i',$title)) {
            return new WP_Error('review','Use a self-contained headline, and name the exact previous headline for an update. Avoid relative dates other than today.');
        }
        $day = $m[3] === 'today' ? self::local_day($published) : $m[3];
        $zone = new DateTimeZone(self::ZONE);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d',$day,$zone);
        if (!$dt || $dt->format('Y-m-d') !== $day || $day < self::local_day($published) ||
            (preg_match('/\btoday\b/i',$title) && $day !== self::local_day($published))) {
            return new WP_Error('review','The affected date is invalid or inconsistent with today.');
        }
        $expiry = $dt->modify('+1 day')->getTimestamp();
        if ($expiry <= $now || $expiry > $published + 7*86400) {
            return new WP_Error('review','Alert is expired or extends beyond the seven-day limit.');
        }
        // An exact date on the banner prevents a late reader misreading "today".
        $message = 'Applies through '.$dt->format('l, F j, Y').'. See the parish Flocknote message for additional details.';
        return array('category'=>$category,'title'=>$title,'message'=>$message,'starts_at'=>$now,
            'expires_at'=>$expiry,'status'=>'publish','source_guid'=>$row['guid'],
            'auto_key'=>hash('sha256',$category."\n".$title."\n".$day."\n".$replaces),
            'auto_published'=>$published,'replaces'=>$replaces);
    }

    // State contains normal records/audit plus durable handled GUID decisions.
    // Returns a new state; caller atomically commits it or retries next poll.
    public static function transition($state,$source,$now,$id) {
        $guid = $source['guid'] ?? '';
        if (!is_string($guid) || !preg_match('/^[a-f0-9]{64}$/D',$guid)) { return $state; }
        if (isset($state['auto_seen'][$guid])) { return $state; }
        $decision = array('at'=>$now,'result'=>'review','reason'=>'');
        // Never re-import something a staff member previously handled, even
        // after deleting or withdrawing the record.
        foreach ($state['audit'] as $event) {
            if (($event['after']['source_guid'] ?? '') === $guid || ($event['before']['source_guid'] ?? '') === $guid) {
                $decision['reason']='Already handled by staff or automation.';
                $state['auto_seen'][$guid]=$decision;
                return $state;
            }
        }
        $record = self::interpret($source,$now);
        if (is_wp_error($record)) {
            $decision['reason']=$record->get_error_message();
            $state['auto_seen'][$guid]=$decision;
            return $state;
        }
        foreach ($state['auto_seen'] ?? array() as $handled) {
            if (($handled['key'] ?? '') === $record['auto_key']) {
                $decision['reason']='Duplicate of an already processed notice.';
                $decision['result']='duplicate';
                $state['auto_seen'][$guid]=$decision;
                return $state;
            }
        }
        $target = null;
        if ($record['replaces'] !== '') {
            $matches = array();
            foreach ($state['records'] as $key=>$old) {
                // Never replace manually edited alerts or unrelated notices.
                if (isset($old['auto_key'],$old['auto_published']) &&
                    CSC_Alert_Rules::active($old,$now) && $old['title'] === $record['replaces'] &&
                    $old['auto_published'] < $record['auto_published']) { $matches[]=$key; }
            }
            if (count($matches) !== 1) {
                $decision['reason']='Update needs exactly one earlier active automatic alert with that headline.';
                $state['auto_seen'][$guid]=$decision;
                return $state;
            }
            $target=$matches[0];
        } else {
            // An overlapping exact headline needs a deliberate UPDATE, not a
            // second conflicting banner. Distinct notices remain independent.
            foreach ($state['records'] as $old) {
                if (CSC_Alert_Rules::active($old,$now) && $old['title'] === $record['title']) {
                    $decision['reason']='An active alert with this headline exists; send an explicit update.';
                    $state['auto_seen'][$guid]=$decision;
                    return $state;
                }
            }
        }
        unset($record['replaces']);
        if ($target !== null) {
            $old=$state['records'][$target];
            $withdrawn=$old;
            $withdrawn['status']='withdrawn';
            $state['records'][$target]=$withdrawn;
            $state['audit'][]=array('id'=>$target,'at'=>$now,'actor'=>0,'intent'=>'flocknote-replaced',
                'title'=>$old['title'],'before'=>$old,'after'=>$withdrawn);
        }
        $state['records'][$id]=$record;
        $state['audit'][]=array('id'=>$id,'at'=>$now,'actor'=>0,'intent'=>'flocknote-publish',
            'title'=>$record['title'],'before'=>null,'after'=>$record);
        $state['auto_seen'][$guid]=array('at'=>$now,'result'=>'published','reason'=>'Validated complete subject.',
            'key'=>$record['auto_key'],'id'=>$id);
        return $state;
    }

    public static function demo_state() {
        $state=get_option(self::DEMO_OPTION,null);
        if ($state===null) { return array('records'=>array(),'audit'=>array(),'auto_seen'=>array(),'now'=>time()); }
        return is_array($state) && isset($state['records'],$state['audit'],$state['auto_seen'],$state['now']) &&
            is_array($state['records']) && is_array($state['audit']) && is_array($state['auto_seen']) && is_int($state['now']) ? $state : null;
    }

    public static function demo_preview($id) {
        if (!CSC_Parish_Alerts::can_manage()) { return null; }
        $state=self::demo_state();
        $row=$state['records'][$id] ?? null;
        if (!$state || !CSC_Alert_Rules::active($row,$state['now'])) { return null; }
        return array('category'=>$row['category'],'title'=>'DEMO — '.$row['title'],'message'=>$row['message']);
    }

    private static function demo_revision($stored) {
        return hash('sha256',serialize($stored));
    }
    private static function demo_persist($before,$after) {
        global $wpdb;
        if ($before===null) {
            $changed=$wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",
                self::DEMO_OPTION,maybe_serialize($after)));
        } else {
            $changed=$wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s",
                maybe_serialize($after),self::DEMO_OPTION,maybe_serialize($before)));
        }
        wp_cache_delete(self::DEMO_OPTION,'options');
        wp_cache_delete('notoptions','options');
        wp_cache_delete('alloptions','options');
        return $changed===1;
    }
    public static function demo_action() {
        if (!CSC_Parish_Alerts::can_manage()) { wp_die('Not authorized.','',array('response'=>403)); }
        check_admin_referer('csc_alert_demo');
        $stored=get_option(self::DEMO_OPTION,null);
        $state=self::demo_state();
        if (!$state) { wp_die('Demo storage invalid.'); }
        $action=isset($_POST['demo_action']) && is_string($_POST['demo_action']) ? wp_unslash($_POST['demo_action']) : '';
        $revision=isset($_POST['demo_revision']) && is_string($_POST['demo_revision']) ? wp_unslash($_POST['demo_revision']) : '';
        if (!hash_equals(self::demo_revision($stored),$revision)) {
            wp_die('Demo changed. Reload and retry.','',array('response'=>409));
        }
        if ($action==='reset') {
            $next=array('records'=>array(),'audit'=>array(),'auto_seen'=>array(),'now'=>time());
        } elseif ($action==='advance') {
            $next=$state;
            $zone=new DateTimeZone(self::ZONE);
            $next['now']=(new DateTimeImmutable('@'.$state['now']))->setTimezone($zone)->modify('+1 day')->getTimestamp();
        } elseif ($action==='send') {
            $subject=isset($_POST['demo_subject']) && is_string($_POST['demo_subject']) ? sanitize_text_field(wp_unslash($_POST['demo_subject'])) : '';
            $body=isset($_POST['demo_body']) && is_string($_POST['demo_body']) ? sanitize_textarea_field(wp_unslash($_POST['demo_body'])) : '';
            if ($subject==='' || strlen($subject)>240 || strlen($body)>4000 || count($state['auto_seen'])>=50) { wp_die('Enter a short subject and optional message. Reset after 50 examples.'); }
            // Synthetic RSS goes through the very same parser as the real feed.
            $next=$state;
            $next['now']++;
            $guid=wp_generate_uuid4();
            $xml='<rss version="2.0"><channel><item><guid>'.$guid.'</guid><title>'.
                htmlspecialchars($subject,ENT_XML1|ENT_QUOTES,'UTF-8').'</title><description>'.
                htmlspecialchars($body,ENT_XML1|ENT_QUOTES,'UTF-8').'</description><pubDate>'.
                gmdate('D, d M Y H:i:s',$next['now']).' GMT</pubDate></item></channel></rss>';
            $rows=CSC_Alert_Flocknote::parse($xml);
            if (is_wp_error($rows) || count($rows)!==1) { wp_die('Demo RSS could not be parsed.'); }
            $next=self::transition($next,$rows[0],$next['now'],wp_generate_uuid4());
        } else { wp_die('Unknown demo action.'); }
        // Separate storage; even the public gate cannot expose this data.
        if ($next!==$stored && !self::demo_persist($stored,$next)) {
            wp_die('Demo could not be saved.');
        }
        wp_safe_redirect(admin_url('admin.php?page=parish-alerts#csc-alert-demo'));
        exit;
    }

    public static function demo_panel() {
        if (!CSC_Parish_Alerts::can_manage()) { return; }
        $state=self::demo_state();
        if (!$state) { echo '<p>Demo storage needs attention.</p>'; return; }
        $day=self::local_day($state['now']);
        $revision=self::demo_revision(get_option(self::DEMO_OPTION,null));
        ?>
        <h2 id="csc-alert-demo">Private demonstration — simulate Flocknote</h2>
        <p><strong>No email or text is sent. No public alert can be created here.</strong> The same validation, update and expiry rules run against isolated demonstration records.</p>
        <p>Demonstration date (Central): <?php echo esc_html($day); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:850px">
          <?php wp_nonce_field('csc_alert_demo'); ?>
          <input type="hidden" name="action" value="csc_alert_demo">
          <input type="hidden" name="demo_revision" value="<?php echo esc_attr($revision); ?>">
          <p><label for="csc-demo-subject"><strong>Flocknote email subject</strong></label><br><input class="large-text" id="csc-demo-subject" name="demo_subject" maxlength="240" value="<?php echo esc_attr('CANCELLATION: No Mass, Rosary or Stations at either church today | through today'); ?>"></p>
          <p><label for="csc-demo-body"><strong>Email message (optional)</strong></label><br><textarea class="large-text" id="csc-demo-body" name="demo_body" rows="3">Stay home and be safe.</textarea></p>
          <p><button class="button button-primary" name="demo_action" value="send">Simulate sending Flocknote</button> <button class="button" name="demo_action" value="advance">Advance demo one day</button> <button class="button" name="demo_action" value="reset">Reset demo</button></p>
        </form>
        <p>For a future date use <code>| through YYYY-MM-DD</code>. For a correction use <code>CANCELLATION: UPDATE: New headline | through today | replaces Exact previous headline</code>. Ordinary messages and incomplete subjects never publish.</p>
        <h3>Demonstration alerts</h3>
        <?php foreach (array_reverse($state['records'],true) as $id=>$row) :
            $active=CSC_Alert_Rules::active($row,$state['now']);
            $url=add_query_arg('csc_alert_preview','1',home_url('/')).'#csc-alert-preview='.rawurlencode($id).'&nonce='.rawurlencode(wp_create_nonce('csc_alert_preview_'.$id)); ?>
          <p><strong><?php echo esc_html($row['title']); ?></strong> — <?php echo esc_html($active?'Active':($row['status']==='withdrawn'?'Replaced':'Expired')); ?>
          <?php if ($active) : ?><a class="button" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url($url); ?>">Website preview</a><?php endif; ?></p>
        <?php endforeach; ?>
        <h3>Demo decisions</h3>
        <?php foreach (array_reverse($state['auto_seen']) as $decision) : ?>
          <p><?php echo esc_html(ucfirst($decision['result']).': '.$decision['reason']); ?></p>
        <?php endforeach;
    }
}
add_action('admin_post_csc_alert_demo',array('CSC_Alert_Automatic','demo_action'));
