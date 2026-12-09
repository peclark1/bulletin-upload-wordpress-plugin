<?php
/**
 * Date-controlled homepage highlights. Separate from urgent Parish Alerts
 * and existing image promotions. Explicit production opt-in; private previews
 * use an authenticated AJAX request rather than embedding drafts in HTML.
 */
final class CSC_Parish_Highlights {
    const OPTION = 'csc_parish_highlights_v1';
    const SLUG = 'parish-highlights';
    const HOME_ID = 3498;
    const ZONE = 'America/Chicago';

    public static function authorized() {
        return CSC_Controls::site_identity() !== false && get_template() === 'kadence';
    }
    public static function enabled() {
        return self::authorized() && (CSC_Controls::is_staging_site() ||
            (defined('CSC_PRODUCTION_HIGHLIGHTS_ENABLED') && CSC_PRODUCTION_HIGHLIGHTS_ENABLED === true));
    }
    public static function can_manage() {
        return self::authorized() && current_user_can('edit_pages') && current_user_can('publish_pages');
    }
    private static function require_manager() {
        if (!self::can_manage()) { wp_die('You are not authorized to manage Parish Highlights.', '', array('response'=>403)); }
    }
    private static function state() {
        $state = get_option(self::OPTION, array());
        return is_array($state) ? $state : new WP_Error('csc_highlight_state','Highlight storage is invalid.');
    }
    private static function revision($state) { return hash('sha256', serialize($state)); }
    private static function persist($before,$after) {
        global $wpdb;
        if (get_option(self::OPTION,null) === null) {
            if ($before !== array()) { return false; }
            $changed = $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s,%s,'no')",
                self::OPTION, maybe_serialize($after)));
        } else {
            $changed = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s",
                maybe_serialize($after), self::OPTION, maybe_serialize($before)));
        }
        wp_cache_delete(self::OPTION,'options');
        wp_cache_delete('alloptions','options');
        wp_cache_delete('notoptions','options');
        return $changed === 1;
    }
    public static function valid_date($date) {
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)) { return false; }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone(self::ZONE));
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }
    public static function today($now = null) {
        return (new DateTimeImmutable('@'.($now ?? time())))->setTimezone(new DateTimeZone(self::ZONE))->format('Y-m-d');
    }
    public static function validate($input) {
        foreach (array('title','message','start','end','url') as $key) {
            if (!isset($input[$key]) || !is_string($input[$key])) {
                return new WP_Error('csc_highlight_input','Enter a title, text, and display dates.');
            }
        }
        $title = sanitize_text_field($input['title']);
        $message = sanitize_textarea_field($input['message']);
        if ($title === '' || strlen($title)>160 || $message === '' || strlen($message)>2400) {
            return new WP_Error('csc_highlight_text','Enter a title (up to 160 bytes) and text (up to 2400 bytes).');
        }
        if (!self::valid_date($input['start']) || !self::valid_date($input['end']) || $input['start'] > $input['end']) {
            return new WP_Error('csc_highlight_dates','Enter valid inclusive start and end dates.');
        }
        $url = trim($input['url']);
        if ($url !== '') {
            $url = esc_url_raw($url,array('https'));
            $parts = wp_parse_url($url);
            if (!$url || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https' ||
                empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
                return new WP_Error('csc_highlight_url','Enter a complete HTTPS link to the full schedule, or leave it blank.');
            }
        }
        return array('title'=>$title,'message'=>$message,'start'=>$input['start'],'end'=>$input['end'],'url'=>$url);
    }
    public static function active($row,$today) {
        return is_array($row) && ($row['status'] ?? '') === 'publish' &&
            self::valid_date($row['start'] ?? null) && self::valid_date($row['end'] ?? null) &&
            $row['start'] <= $today && $today <= $row['end'];
    }
    public static function public_item($row) {
        $expiry = (new DateTimeImmutable($row['end'].' 00:00:00',new DateTimeZone(self::ZONE)))->modify('+1 day')->getTimestamp();
        return array('title'=>$row['title'],'message'=>$row['message'],'url'=>$row['url'],'expires_at'=>$expiry);
    }
    public static function items($state,$now) {
        $items = array();
        foreach ($state as $row) {
            if (self::active($row,self::today($now))) { $items[] = self::public_item($row); }
        }
        return $items;
    }
    public static function feed() {
        $now = time();
        $state = self::enabled() ? self::state() : array();
        $response = new WP_REST_Response(array('server_time'=>$now,'items'=>is_wp_error($state)?array():self::items($state,$now)),200);
        $response->header('Cache-Control','no-store, no-cache, must-revalidate, max-age=0');
        $response->header('Pragma','no-cache');
        return $response;
    }
    public static function routes() {
        if (!self::authorized()) { return; }
        register_rest_route('parish-highlights/v1','/active',array('methods'=>'GET','callback'=>array(__CLASS__,'feed'),'permission_callback'=>'__return_true'));
    }
    public static function preview_requested() {
        return self::authorized() && isset($_GET['csc_highlight_preview']) && $_GET['csc_highlight_preview'] === '1';
    }
    public static function preview_headers() {
        if (!self::preview_requested()) { return; }
        if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE',true); }
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0');
    }
    public static function preview_ajax() {
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0');
        $id = isset($_POST['id']) && is_string($_POST['id']) ? wp_unslash($_POST['id']) : '';
        if (!is_user_logged_in() || !self::can_manage() || !check_ajax_referer('csc_highlight_preview_'.$id,'nonce',false)) {
            wp_send_json_error(array('message'=>'Preview access denied.'),403);
        }
        $state = self::state();
        $row = !is_wp_error($state) ? ($state[$id] ?? null) : null;
        if (!$row || $row['status'] !== 'draft') { wp_send_json_error(array('message'=>'Draft not found.'),404); }
        wp_send_json_success(array_intersect_key($row,array_flip(array('title','message','url'))));
    }
    private static function preview_url($id) {
        return add_query_arg('csc_highlight_preview','1',home_url('/')).'#csc-highlight-preview='.rawurlencode($id).
            '&nonce='.rawurlencode(wp_create_nonce('csc_highlight_preview_'.$id));
    }
    public static function register() {
        add_shortcode('parish_highlights',array(__CLASS__,'shortcode'));
    }
    public static function enqueue() {
        if (!self::authorized() || !is_page(self::HOME_ID) || (!self::enabled() && !self::preview_requested())) { return; }
        $base = plugin_dir_url(dirname(__DIR__).'/church-site-controls.php');
        wp_enqueue_style('csc-parish-highlights',$base.'assets/parish-highlights.css',array(),CSC_Controls::VERSION);
        wp_enqueue_script('csc-parish-highlights',$base.'assets/parish-highlights.js',array(),CSC_Controls::VERSION,true);
    }
    public static function shortcode() {
        if (!self::authorized() || !is_page(self::HOME_ID) || (!self::enabled() && !self::preview_requested())) { return ''; }
        return '<section class="csc-parish-highlights" aria-label="Parish Highlights" data-feed="'.
            esc_url(rest_url('parish-highlights/v1/active')).'" data-preview="'.
            esc_url(admin_url('admin-ajax.php')).'" hidden></section>';
    }
    public static function menu() {
        if (!self::can_manage()) { return; }
        add_menu_page('Parish Highlights','Parish Highlights','publish_pages',self::SLUG,array(__CLASS__,'screen'),'dashicons-megaphone',28);
    }
    private static function admin_url() { return admin_url('admin.php?page='.self::SLUG); }
    private static function status($row,$today) {
        if ($row['status'] !== 'publish') { return ucfirst($row['status']); }
        if ($row['end'] < $today) { return 'Expired'; }
        return $row['start'] > $today ? 'Scheduled' : 'Active';
    }
    public static function screen() {
        self::require_manager();
        $state = self::state();
        if (is_wp_error($state)) { wp_die(esc_html($state->get_error_message())); }
        $id = isset($_GET['edit']) && is_string($_GET['edit']) ? sanitize_key(wp_unslash($_GET['edit'])) : '';
        $today = self::today();
        $row = $id !== '' ? ($state[$id] ?? null) : array('title'=>'','message'=>'','start'=>$today,'end'=>$today,'url'=>'','status'=>'draft');
        if (!$row) { wp_die('Highlight not found.','',array('response'=>404)); }
        $base = self::admin_url();
        ?>
        <div class="wrap">
          <h1>Parish Highlights <a class="page-title-action" href="<?php echo esc_url($base); ?>">Add New Highlight</a></h1>
          <p>Use readable text for seasonal schedules and important upcoming parish information. Highlights are separate from urgent alerts and promotional flyers.</p>
          <p><strong><?php echo self::enabled() ? 'Public display enabled.' : 'Public display OFF — draft and private preview only.'; ?></strong> Display dates are inclusive, Central Time.</p>
          <?php if (isset($_GET['saved'])) : ?><div class="notice notice-success"><p>Highlight changes saved.</p></div><?php endif; ?>
          <h2><?php echo $id === '' ? 'Create a highlight' : 'Edit highlight'; ?></h2>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:760px">
            <?php wp_nonce_field('csc_highlight_save'); ?>
            <input type="hidden" name="action" value="csc_highlight_save">
            <input type="hidden" name="id" value="<?php echo esc_attr($id); ?>">
            <input type="hidden" name="revision" value="<?php echo esc_attr(self::revision($state)); ?>">
            <p><label for="csc-h-title"><strong>Headline</strong></label><br><input class="large-text" id="csc-h-title" name="title" required maxlength="160" value="<?php echo esc_attr($row['title']); ?>"></p>
            <p><label for="csc-h-message"><strong>Schedule or description</strong></label><br><textarea class="large-text" id="csc-h-message" name="message" required rows="6" maxlength="2400"><?php echo esc_textarea($row['message']); ?></textarea><br><span class="description">Use a separate line for each Mass time or event. No flyer or HTML needed.</span></p>
            <p><label for="csc-h-start"><strong>First day showing</strong></label><br><input type="date" name="start" id="csc-h-start" required value="<?php echo esc_attr($row['start']); ?>"></p>
            <p><label for="csc-h-end"><strong>Last day showing</strong></label><br><input type="date" name="end" id="csc-h-end" required value="<?php echo esc_attr($row['end']); ?>"></p>
            <p><label for="csc-h-url"><strong>Full schedule link (optional)</strong></label><br><input type="url" class="large-text" name="url" id="csc-h-url" value="<?php echo esc_attr($row['url']); ?>"></p>
            <?php if ($row['status'] === 'publish') : ?>
                <button class="button button-primary" name="operation" value="publish" <?php disabled(!self::enabled()); ?>>Save published changes</button>
                <button class="button" name="operation" value="draft">Withdraw to draft</button>
            <?php else : ?>
                <button class="button button-primary" name="operation" value="draft">Save draft</button>
                <?php if ($id !== '' && self::enabled()) : ?><button class="button" name="operation" value="publish">Publish highlight</button><?php endif; ?>
            <?php endif; ?>
          </form>
          <h2>Saved highlights</h2>
          <table class="widefat striped"><thead><tr><th>Headline</th><th>Status</th><th>Display dates</th><th>Actions</th></tr></thead><tbody>
          <?php foreach ($state as $key=>$saved) : ?>
            <tr><td><?php echo esc_html($saved['title']); ?></td><td><?php echo esc_html(self::status($saved,$today)); ?></td>
              <td><?php echo esc_html($saved['start'].' through '.$saved['end']); ?></td><td>
              <a href="<?php echo esc_url(add_query_arg('edit',$key,$base)); ?>">Edit</a>
              <?php if ($saved['status']==='draft') : ?>
                <a class="button button-small" target="_blank" rel="noopener" href="<?php echo esc_url(self::preview_url($key)); ?>">Website preview</a>
              <?php endif; ?>
              </td></tr>
          <?php endforeach; ?>
          <?php if (!$state) : ?><tr><td colspan="4">No highlights yet.</td></tr><?php endif; ?>
          </tbody></table>
          <p class="description">Website preview requires the [parish_highlights] shortcode on the homepage, immediately above Weekend Mass.</p>
        </div>
        <?php
    }
    public static function save() {
        self::require_manager();
        check_admin_referer('csc_highlight_save');
        $input = wp_unslash($_POST);
        $id = isset($input['id']) && is_string($input['id']) ? $input['id'] : '';
        $operation = $input['operation'] ?? '';
        $before = self::state();
        if (is_wp_error($before) || !is_string($input['revision'] ?? null) ||
            !hash_equals(self::revision($before),$input['revision'])) {
            wp_die('Highlights changed. Return to the list and reload before saving.','',array('response'=>409));
        }
        if ($id !== '' && !isset($before[$id])) { wp_die('Highlight not found.','',array('response'=>404)); }
        if (!in_array($operation,array('draft','publish'),true) ||
            ($operation === 'publish' && (!self::enabled() || $id === ''))) {
            wp_die('Save a draft first; publication must be enabled.','',array('response'=>403));
        }
        $row = self::validate($input);
        if (is_wp_error($row)) { wp_die(esc_html($row->get_error_message()),'',array('response'=>400)); }
        if ($operation === 'publish' && $row['end'] < self::today()) { wp_die('The last display day must not be in the past.','',array('response'=>400)); }
        $new = $id === '';
        if ($new) { $id = wp_generate_uuid4(); }
        $row['status']=$operation;
        $row['updated_at']=time();
        $row['updated_by']=get_current_user_id();
        $after=$before;
        $after[$id]=$row;
        if ($after !== $before && !self::persist($before,$after)) {
            wp_die('Another edit was saved first. Reload and try again.','',array('response'=>409));
        }
        wp_safe_redirect(add_query_arg(array('edit'=>$id,'saved'=>'1'),self::admin_url()));
        exit;
    }
}
add_action('init',array('CSC_Parish_Highlights','register'));
add_action('rest_api_init',array('CSC_Parish_Highlights','routes'));
add_action('template_redirect',array('CSC_Parish_Highlights','preview_headers'),0);
add_action('wp_enqueue_scripts',array('CSC_Parish_Highlights','enqueue'));
add_action('wp_ajax_csc_highlight_preview',array('CSC_Parish_Highlights','preview_ajax'));
add_action('admin_menu',array('CSC_Parish_Highlights','menu'));
add_action('admin_post_csc_highlight_save',array('CSC_Parish_Highlights','save'));
