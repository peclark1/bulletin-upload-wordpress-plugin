<?php
/**
 * Manual Parish Alerts. Public output requires an explicit wp-config opt-in.
 * Store alert records and append-only audit history in one non-autoloaded
 * option; compare-and-swap prevents concurrent staff edits from overwriting.
 */
final class CSC_Parish_Alerts {
    const OPTION = 'csc_parish_alerts_v1';
    const SLUG = 'parish-alerts';
    const ZONE = 'America/Chicago';
    const LABELS = array('weather'=>'Weather alert','cancellation'=>'Cancellation','parish'=>'Parish alert');

    public static function authorized() {
        return CSC_Controls::site_identity() === CSC_Controls::LIVE_SITE && get_template() === 'kadence';
    }
    public static function enabled() {
        return self::authorized() && defined('CSC_PRODUCTION_ALERTS_ENABLED') && CSC_PRODUCTION_ALERTS_ENABLED === true;
    }
    public static function can_manage() {
        return self::authorized() && current_user_can('edit_pages') && current_user_can('publish_pages');
    }
    private static function require_manager() {
        if (!self::can_manage()) { wp_die('You are not authorized to manage Parish Alerts.', '', array('response'=>403)); }
    }
    private static function empty_state() { return array('records'=>array(),'audit'=>array()); }
    private static function state() {
        $state = get_option(self::OPTION, self::empty_state());
        if (!is_array($state) || !isset($state['records'], $state['audit']) ||
            !is_array($state['records']) || !is_array($state['audit'])) {
            return new WP_Error('csc_alert_state','Alert storage is invalid; no changes or notices will be issued.');
        }
        return $state;
    }
    private static function revision($state) { return hash('sha256', serialize($state)); }

    // A single SQL update commits the record and its audit event together.
    // Direct binary comparison protects serialized content from collation rules.
    private static function persist($before, $after) {
        global $wpdb;
        if (get_option(self::OPTION, null) === null) {
            if (self::empty_state() !== $before) { return false; }
            $changed = $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s,%s,'no')",
                self::OPTION, maybe_serialize($after)
            ));
        } else {
            $changed = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s",
                maybe_serialize($after), self::OPTION, maybe_serialize($before)
            ));
        }
        wp_cache_delete(self::OPTION, 'options');
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
        return $changed === 1;
    }

    public static function validate($input, $now) {
        $category = $input['category'] ?? '';
        if (!is_string($category) || !isset(self::LABELS[$category])) {
            return new WP_Error('csc_alert_category','Choose an alert type.');
        }
        foreach (array('title','message','start','expiry') as $key) {
            if (!isset($input[$key]) || !is_string($input[$key])) {
                return new WP_Error('csc_alert_input','Enter a headline, message, start and expiration.');
            }
        }
        $title = sanitize_text_field($input['title']);
        $message = sanitize_textarea_field($input['message']);
        if ($title === '' || strlen($title) > 240 || $message === '' || strlen($message) > 4000) {
            return new WP_Error('csc_alert_text','Use a headline up to 240 bytes and a message up to 4000 bytes.');
        }
        $zone = new DateTimeZone(self::ZONE);
        $start = CSC_Alert_Rules::local_timestamp($input['start'], $zone);
        $expiry = CSC_Alert_Rules::local_timestamp($input['expiry'], $zone);
        if ($start === null || $expiry === null || $start >= $expiry || $expiry <= $now || $expiry - $start > 7 * DAY_IN_SECONDS) {
            return new WP_Error('csc_alert_window','Enter an unambiguous Central Time start and future expiration, no more than seven days apart.');
        }
        return array('category'=>$category,'title'=>$title,'message'=>$message,'starts_at'=>$start,'expires_at'=>$expiry);
    }

    public static function feed() {
        $now = time();
        $items = array();
        $state = self::enabled() ? self::state() : self::empty_state();
        if (!is_wp_error($state)) {
            foreach ($state['records'] as $row) {
                if (!CSC_Alert_Rules::active($row, $now)) { continue; }
                $items[] = array_intersect_key($row, array_flip(array('category','title','message','expires_at')));
            }
        }
        $rank = array('cancellation'=>0,'weather'=>1,'parish'=>2);
        usort($items, static function ($a,$b) use ($rank) {
            return ($rank[$a['category']] <=> $rank[$b['category']]) ?: ($a['expires_at'] <=> $b['expires_at']);
        });
        $policy = defined('CSC_ALERT_WEATHER_POLICY_URL') ? (string) CSC_ALERT_WEATHER_POLICY_URL : '';
        // A policy URL is explicitly configured only after staff confirm the current policy.
        if (wp_parse_url($policy, PHP_URL_SCHEME) !== 'https' ||
            wp_parse_url($policy, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) { $policy = ''; }
        $response = new WP_REST_Response(array('server_time'=>$now,'items'=>$items,'policy_url'=>$policy),200);
        $response->header('Cache-Control','no-store, no-cache, must-revalidate, max-age=0');
        $response->header('Pragma','no-cache');
        return $response;
    }
    public static function routes() {
        if (!self::authorized()) { return; }
        register_rest_route('parish-alerts/v1','/active',array('methods'=>'GET','callback'=>array(__CLASS__,'feed'),'permission_callback'=>'__return_true'));
    }
    public static function enqueue() {
        if (!self::enabled()) { return; }
        $base = plugin_dir_url(dirname(__DIR__) . '/church-site-controls.php');
        wp_enqueue_style('csc-parish-alerts',$base.'assets/parish-alerts.css',array(),'0.5.0-dev1');
        wp_enqueue_script('csc-parish-alerts',$base.'assets/parish-alerts.js',array(),'0.5.0-dev1',true);
    }
    public static function shell() {
        if (!self::enabled()) { return; }
        // Never cache alert text inside page HTML. A fresh feed controls visibility.
        echo '<section id="csc-parish-alerts" aria-label="Parish alerts" aria-live="polite" data-feed="' .
            esc_url(rest_url('parish-alerts/v1/active')) . '" hidden></section>';
        echo '<noscript><p class="csc-alert-noscript">JavaScript is needed to display current parish alerts. Check parish Flocknote messages for urgent notices.</p></noscript>';
    }
    public static function menu() {
        if (!self::can_manage()) { return; }
        add_menu_page('Parish Alerts','Parish Alerts','publish_pages',self::SLUG,array(__CLASS__,'screen'),'dashicons-warning',29);
    }
    public static function admin_assets($hook) {
        if ($hook !== 'toplevel_page_' . self::SLUG || !self::can_manage()) { return; }
        $base = plugin_dir_url(dirname(__DIR__) . '/church-site-controls.php');
        wp_enqueue_style('csc-parish-alerts',$base.'assets/parish-alerts.css',array(),'0.5.0-dev1');
        wp_enqueue_script('csc-parish-alert-admin',$base.'assets/parish-alert-admin.js',array(),'0.5.0-dev1',true);
    }
    private static function local($timestamp) {
        return wp_date('Y-m-d\TH:i',(int)$timestamp,new DateTimeZone(self::ZONE));
    }
    private static function display_state($row,$now) {
        if ($row['status'] !== 'publish') { return ucfirst($row['status']); }
        if ($row['expires_at'] <= $now) { return 'Expired'; }
        return $row['starts_at'] > $now ? 'Scheduled' : 'Active';
    }
    public static function screen() {
        self::require_manager();
        $state = self::state();
        if (is_wp_error($state)) { wp_die(esc_html($state->get_error_message())); }
        $id = isset($_GET['edit']) && is_string($_GET['edit']) ? sanitize_key(wp_unslash($_GET['edit'])) : '';
        $now = time();
        $row = $id !== '' ? ($state['records'][$id] ?? null) : array(
            'category'=>'weather','title'=>'','message'=>'','starts_at'=>$now,'expires_at'=>$now+6*HOUR_IN_SECONDS,'status'=>'draft'
        );
        if (!$row) { wp_die('Alert not found.', '', array('response'=>404)); }
        $url = admin_url('admin.php?page='.self::SLUG);
        ?>
        <div class="wrap csc-alert-admin">
          <h1>Parish Alerts <a class="page-title-action" href="<?php echo esc_url($url); ?>">Add New Alert</a></h1>
          <p><?php echo self::enabled() ? '<strong>Public display enabled.</strong> Published alerts appear during their scheduled window.' : '<strong>Public display OFF.</strong> Draft and preview only; publication is locked.'; ?></p>
          <?php if (isset($_GET['saved'])) : ?><div class="notice notice-success"><p>Alert changes saved.</p></div><?php endif; ?>
          <h2><?php echo $id === '' ? 'Create an alert' : 'Edit alert'; ?></h2>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="csc-alert-form">
            <input type="hidden" name="action" value="csc_alert_save">
            <input type="hidden" name="id" value="<?php echo esc_attr($id); ?>">
            <input type="hidden" name="revision" value="<?php echo esc_attr(self::revision($state)); ?>">
            <?php wp_nonce_field('csc_alert_save'); ?>
            <p><label for="csc-alert-category"><strong>Alert type</strong></label><br>
              <select name="category" id="csc-alert-category">
                <?php foreach (self::LABELS as $value=>$label) : ?>
                  <option value="<?php echo esc_attr($value); ?>" <?php selected($row['category'],$value); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
              </select>
            </p>
            <p><label for="csc-alert-title"><strong>Headline</strong></label><br><input class="large-text" required maxlength="240" id="csc-alert-title" name="title" value="<?php echo esc_attr($row['title']); ?>"></p>
            <p><label for="csc-alert-message"><strong>Message</strong></label><br><textarea class="large-text" required rows="4" maxlength="4000" id="csc-alert-message" name="message"><?php echo esc_textarea($row['message']); ?></textarea></p>
            <p><label for="csc-alert-start"><strong>Start showing (Central Time)</strong></label><br><input type="datetime-local" required name="start" id="csc-alert-start" value="<?php echo esc_attr(self::local($row['starts_at'])); ?>"></p>
            <p><label for="csc-alert-expiry"><strong>Automatically expire (Central Time)</strong></label><br><input type="datetime-local" required name="expiry" id="csc-alert-expiry" value="<?php echo esc_attr(self::local($row['expires_at'])); ?>"></p>
            <h3>Private appearance preview — not a public alert</h3>
            <div class="csc-alert-card" id="csc-alert-preview" data-category="<?php echo esc_attr($row['category']); ?>">
              <div class="csc-alert-label"><?php echo esc_html(self::LABELS[$row['category']]); ?></div>
              <strong class="csc-alert-title"><?php echo esc_html($row['title']); ?></strong>
              <div class="csc-alert-message"><?php echo esc_html($row['message']); ?></div>
            </div>
            <p><button name="intent" value="draft" class="button button-secondary"><?php echo $row['status']==='publish' ? 'Save as draft (withdraw)' : 'Save draft'; ?></button>
              <?php if (self::enabled()) : ?><button name="intent" value="publish" class="button button-primary">Publish alert</button><?php endif; ?></p>
            <?php if (self::enabled()) : ?><p><label><input type="checkbox" name="confirm_publish" value="1"> I confirm this notice is accurate and may appear publicly.</label></p><?php endif; ?>
          </form>
          <h2>Saved alerts</h2>
          <table class="widefat striped"><thead><tr><th>Headline</th><th>Type</th><th>Status</th><th>Expires (Central)</th><th>Actions</th></tr></thead><tbody>
          <?php foreach (array_reverse($state['records'],true) as $key=>$record) : ?>
            <tr><td><?php echo esc_html($record['title']); ?></td><td><?php echo esc_html(self::LABELS[$record['category']]); ?></td><td><?php echo esc_html(self::display_state($record,$now)); ?></td><td><?php echo esc_html(str_replace('T',' ',self::local($record['expires_at']))); ?></td>
              <td><a href="<?php echo esc_url(add_query_arg('edit',$key,$url)); ?>">Edit</a>
              <?php if ($record['status']==='publish') : ?>
                <form class="csc-alert-inline" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                  <?php wp_nonce_field('csc_alert_save'); ?>
                  <input type="hidden" name="action" value="csc_alert_save"><input type="hidden" name="id" value="<?php echo esc_attr($key); ?>">
                  <input type="hidden" name="revision" value="<?php echo esc_attr(self::revision($state)); ?>">
                  <button class="button" name="intent" value="withdraw">Withdraw now</button>
                </form>
              <?php endif; ?></td></tr>
          <?php endforeach; ?>
          </tbody></table>
          <?php CSC_Alert_Flocknote::review_panel(); ?>
          <h2>Recent history</h2>
          <ul><?php foreach (array_slice(array_reverse($state['audit']),0,30) as $event) : ?>
              <li><?php echo esc_html(wp_date('Y-m-d H:i',$event['at'],new DateTimeZone(self::ZONE)).' — '.$event['intent'].' — '.$event['title'].' — user '.$event['actor']); ?></li>
          <?php endforeach; ?></ul>
        </div>
        <?php
    }
    public static function save() {
        self::require_manager();
        check_admin_referer('csc_alert_save');
        $input = wp_unslash($_POST);
        $state = self::state();
        if (is_wp_error($state)) { wp_die(esc_html($state->get_error_message())); }
        if (!is_string($input['revision'] ?? null) || !hash_equals(self::revision($state),$input['revision'])) {
            wp_die('Another alert changed. Reload Parish Alerts and try again.', '', array('response'=>409));
        }
        $id = $input['id'] ?? '';
        $intent = $input['intent'] ?? '';
        if (!is_string($id) || !in_array($intent,array('draft','publish','withdraw'),true) ||
            ($id !== '' && !isset($state['records'][$id]))) { wp_die('Invalid alert action.', '', array('response'=>400)); }
        $old = $id === '' ? null : $state['records'][$id];
        if ($intent === 'withdraw') {
            if (!$old || $old['status'] !== 'publish') { wp_die('No published alert to withdraw.'); }
            $row = $old;
            $row['status'] = 'withdrawn';
        } else {
            if ($intent === 'publish' && (!self::enabled() || ($input['confirm_publish'] ?? '') !== '1')) {
                wp_die('Public alerts must be enabled and publication explicitly confirmed.', '', array('response'=>403));
            }
            $row = self::validate($input,time());
            if (is_wp_error($row)) { wp_die(esc_html($row->get_error_message()), '', array('response'=>400)); }
            $row['status'] = $intent;
        }
        if ($id === '') { $id = wp_generate_uuid4(); }
        $next = $state;
        $next['records'][$id] = $row;
        $next['audit'][] = array('id'=>$id,'at'=>time(),'actor'=>get_current_user_id(),'intent'=>$intent,'title'=>$row['title'],'before'=>$old,'after'=>$row);
        if (!self::persist($state,$next)) { wp_die('Alert was not saved; reload and try again.', '', array('response'=>409)); }
        wp_safe_redirect(add_query_arg(array('page'=>self::SLUG,'saved'=>'1'),admin_url('admin.php')));
        exit;
    }
}
add_action('rest_api_init',array('CSC_Parish_Alerts','routes'));
add_action('wp_enqueue_scripts',array('CSC_Parish_Alerts','enqueue'));
add_action('kadence_after_header',array('CSC_Parish_Alerts','shell'),5);
add_action('admin_menu',array('CSC_Parish_Alerts','menu'));
add_action('admin_enqueue_scripts',array('CSC_Parish_Alerts','admin_assets'));
add_action('admin_post_csc_alert_save',array('CSC_Parish_Alerts','save'));
