<?php
/* Isolated backend regression tests for Parish Promotions on staging. */
class CSC_Controls {
    const SITE = 'https://stpeterpr.org/design-demo';
    const VERSION = '0.4.2';
    public static function site_identity() {
        return untrailingslashit(home_url()) === self::SITE &&
            untrailingslashit(site_url()) === self::SITE ? self::SITE : false;
    }
    public static function permission() { return current_user_can('manage_options'); }
    public static function is_staging_site() {
        return self::site_identity() === self::SITE;
    }
}
class WP_Error {
    private $message; private $data;
    public function __construct($code, $message, $data = array()) { $this->message = $message; $this->data = $data; }
    public function get_error_data() { return $this->data; }
    public function get_error_message() { return $this->message; }
}
class WP_REST_Response {
    public $data; public $status; public $headers = array();
    public function __construct($data, $status) { $this->data = $data; $this->status = $status; }
    public function header($name, $value) { $this->headers[$name] = $value; }
}
$GLOBALS['url'] = CSC_Controls::SITE;
$GLOBALS['template'] = 'kadence';
$GLOBALS['can_edit'] = true;
$GLOBALS['posts'] = array();
$GLOBALS['meta'] = array();
$GLOBALS['live_mode'] = '0';
$GLOBALS['registered'] = array();
$GLOBALS['hooks'] = array();
$GLOBALS['count'] = 0;
function check_backend($ok, $message) {
    if (!$ok) { fwrite(STDERR, "FAILED: $message\n"); exit(1); }
    $GLOBALS['count']++;
}
function home_url() { return $GLOBALS['url']; }
function site_url() { return $GLOBALS['url']; }
function untrailingslashit($s) { return rtrim($s, '/'); }
function get_template() { return $GLOBALS['template']; }
function get_option($key, $default = false) { return $key === CSC_Parish_Promotions::MODE_OPTION ? $GLOBALS['live_mode'] : $default; }
function current_user_can($cap, $id = 0) { return in_array($cap, array('edit_pages','manage_options','publish_pages','edit_post'), true) && $GLOBALS['can_edit']; }
function register_post_type($type, $options) { $GLOBALS['registered'][$type] = $options; }
function register_rest_route($ns, $route, $options) { $GLOBALS['registered']['rest'] = array($ns, $route, $options); }
function add_action($name, $callback) { $GLOBALS['hooks'][$name] = $callback; }
function get_posts($options) { return $GLOBALS['posts']; }
function get_post_meta($id, $key, $single = true) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function get_post($id) {
    if ($id === 3636) { return $GLOBALS['weekly_page'] ?? null; }
    foreach ($GLOBALS['posts'] as $post) { if ($post->ID === $id) return $post; }
    return null;
}
function wp_attachment_is_image($id) { return in_array($id, array(3487,3449,3437,5001,5002,5003), true); }
function wp_get_attachment_image_url($id, $size) { return (wp_attachment_is_image($id) || $id === 7001) ? 'https://stpeterpr.org/design-demo/wp-content/uploads/' . $id . '.jpg' : false; }
function get_post_mime_type($id) { return in_array($id, array(7001,7002), true) ? 'application/pdf' : 'image/jpeg'; }
function wp_get_attachment_metadata($id) { return $id === 7001 ? array('sizes'=>array('full'=>array('file'=>'7001-pdf.jpg'))) : array(); }
function wp_get_attachment_url($id) { return 'https://stpeterpr.org/design-demo/wp-content/uploads/' . $id . (in_array($id,array(7001,7002),true) ? '.pdf' : '.jpg'); }
function has_shortcode($content, $tag) { return strpos($content, '[' . $tag . ']') !== false; }
function get_permalink($id) { return CSC_Controls::SITE . '/?page_id=' . $id; }
function wp_get_attachment_image_srcset($id, $size) { return ''; }
function wp_date($format) { return '2026-10-18'; }
function is_admin() { return false; }
function wp_parse_url($url, $part) { return parse_url($url, $part); }
function admin_url($path) { return 'https://stpeterpr.org/design-demo/wp-admin/' . $path; }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function esc_url_raw($url, $protocols = array()) { return preg_match('/^https?:\/\//i', $url) ? $url : ''; }
function is_wp_error($value) { return $value instanceof WP_Error; }
function absint($value) { return abs((int) $value); }
function wp_unslash($value) { return stripslashes($value); }
function esc_html($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function sanitize_textarea_field($s) { return trim(strip_tags($s)); }
function wp_die($message, $response = 500, $args = array()) { throw new RuntimeException($message, (int)($args['response'] ?? $response)); }
function check_admin_referer($action) {
    if (!isset($_POST['_wpnonce']) || $_POST['_wpnonce'] !== $action) {
        throw new RuntimeException('Nonce mismatch');
    }
}
class Test_Promo_DB {
    public $prefix = 'wp_';
    public $busy = false;
    public function prepare($sql, $key) { return $sql; }
    public function get_var($sql) { return $this->busy && strpos($sql,'GET_LOCK')!==false ? '0' : '1'; }
}
$wpdb = new Test_Promo_DB();
function wp_json_encode($v) { return json_encode($v); }
function wp_generate_uuid4() { static $n=0; return 'test-change-'.++$n; }
function get_current_user_id() { return 1; }
function add_option($k,$v,$unused='',$autoload=false) { $GLOBALS['audit'][$k]=$v; return true; }
function update_option($k,$v,$autoload=false) { $GLOBALS['audit'][$k]=$v; return true; }
function wp_slash($v) { return $v; }
function clean_post_cache($id) {}
function wp_insert_post($data,$error=false) {
    $id=6000+count($GLOBALS['posts']);
    $GLOBALS['posts'][]=(object)array('ID'=>$id,'post_type'=>$data['post_type'],'post_title'=>$data['post_title'],'post_status'=>$data['post_status'],'post_modified_gmt'=>'2026-10-18 12:00:00');
    $GLOBALS['meta'][$id]=$data['meta_input'];
    return $id;
}
function wp_update_post($data,$error=false) {
    $p=get_post($data['ID']);
    foreach (array('post_title','post_status') as $k) { if (isset($data[$k])) $p->$k=$data[$k]; }
    if (isset($data['meta_input'])) $GLOBALS['meta'][$p->ID]=$data['meta_input'];
    return $p->ID;
}
require __DIR__ . '/../includes/class-csc-parish-promotions.php';
require __DIR__ . '/../includes/class-csc-promotion-abilities.php';

CSC_Parish_Promotions::register_type();
check_backend(isset($GLOBALS['registered'][CSC_Parish_Promotions::TYPE]), 'registers private promotion post type');
$settings = $GLOBALS['registered'][CSC_Parish_Promotions::TYPE];
check_backend($settings['public'] === false && $settings['show_in_rest'] === false && $settings['show_ui'] === false, 'promotion records are not public posts or editable through generic REST');
CSC_Parish_Promotions::rest_routes();
check_backend($GLOBALS['registered']['rest'][0] === 'parish-promotions/v1' &&
    $GLOBALS['registered']['rest'][1] === '/carousel' &&
    $GLOBALS['registered']['rest'][2]['methods'] === 'GET', 'public feed is read-only GET');
check_backend(CSC_Parish_Promotions::enabled() === false, 'prototype mode remains default');
check_backend(CSC_Parish_Promotions::valid_window('2026-10-18', '2026-10-18'), 'display end date is inclusive');
check_backend(!CSC_Parish_Promotions::valid_window('2026-10-20', '2026-10-19'), 'reversed dates rejected');
check_backend(!CSC_Parish_Promotions::valid_window('2026-02-30', '2026-10-19'), 'invalid calendar day rejected');
check_backend(!CSC_Parish_Promotions::valid_window('18-10-2026', '2026-10-20'), 'date input must be ISO');
check_backend(!CSC_Parish_Promotions::valid_window('', '2026-10-20'), 'missing date rejected');

$make = static function ($id, $status, $start, $end, $order, $image) {
    $post = (object) array(
        'ID' => $id, 'post_type' => CSC_Parish_Promotions::TYPE,
        'post_title' => 'Promotion ' . $id, 'post_status' => $status,
        'post_modified_gmt' => '2026-10-17 16:00:00',
    );
    $GLOBALS['posts'][] = $post;
    foreach (array(
        'image_id'=>$image, 'start'=>$start, 'end'=>$end, 'sort'=>$order,
        'alt'=>'Alt for ' . $id, 'info_url'=>'https://stpeterpr.org/design-demo/?page_id=22',
        'signup_url'=>'https://stpeterpr.org/design-demo/?page_id=24',
        'info_label'=>'Details', 'signup_label'=>'Register',
    ) as $key=>$value) {
        $GLOBALS['meta'][$id]['_csc_promo_' . $key] = $value;
    }
};
$make(15,'publish','2026-10-01','2026-10-18',200,5001); // end today
$make(11,'publish','2026-10-18','2026-11-30',50,5002); // begins today
$make(12,'draft','2026-10-01','2026-10-30',0,5003); // not yet public
$make(13,'publish','2026-10-19','2026-11-30',0,5003); // future
$make(14,'publish','2026-09-01','2026-10-17',0,5003); // expired
$make(16,'publish','2026-10-01','2026-10-30',0,999); // missing image
$active = CSC_Parish_Promotions::active_records();
check_backend(count($active) === 2 && $active[0]['id'] === 11 && $active[1]['id'] === 15, 'only valid published-in-window posters render, ordered by sort');
$feed = CSC_Parish_Promotions::public_feed();
check_backend($feed['mode'] === 'demo' && count($feed['items']) === 3, 'archived pilot remains until staff switches');
check_backend($feed['items'][0]['info_url'] === '' && $feed['items'][0]['signup_url'] === '', 'historical samples have no invented active buttons');
$GLOBALS['live_mode'] = '1';
$feed = CSC_Parish_Promotions::public_feed();
check_backend($feed['mode'] === 'managed' && count($feed['items']) === 2, 'managed mode uses live staff records rather than archived posters');
check_backend($feed['items'][0]['title'] === 'Promotion 11' && $feed['items'][0]['info_label'] === 'Details' && $feed['items'][0]['signup_label'] === 'Register', 'public feed returns correct staff CTA data');
check_backend(!array_key_exists('start', $feed['items'][0]) && !array_key_exists('id', $feed['items'][0]), 'public feed excludes internal record metadata');
check_backend($feed['presentation']==='legacy','legacy public layout remains default');
check_backend($feed['items'][0]['event_when']==='' && $feed['items'][0]['description']==='','legacy records need no metadata migration');
$GLOBALS['meta'][11]['_csc_promo_event_when']='Wednesday at 5:30 PM';
$GLOBALS['meta'][11]['_csc_promo_event_where']="St. Peter's";
$GLOBALS['meta'][11]['_csc_promo_description']='A short announcement.';
$enhanced=CSC_Parish_Promotions::public_feed();
check_backend($enhanced['items'][0]['event_when']==='Wednesday at 5:30 PM' && $enhanced['items'][0]['event_where']==="St. Peter's" && $enhanced['items'][0]['description']==='A short announcement.','optional details included in public feed');
// The same source of truth controls both pages; no page write is needed.
check_backend($enhanced['weekly_items'] === array(), 'weekly feed disabled before shortcode is installed');
$GLOBALS['weekly_page']=(object)array('ID'=>3636,'post_type'=>'page','post_status'=>'publish','post_content'=>'[parish_promotions_weekly_events]');
$GLOBALS['meta'][11]['_csc_promo_info_url']='';
$weekly=CSC_Parish_Promotions::public_feed();
check_backend(count($weekly['weekly_items'])===2, 'Weekly Events includes only active records');
check_backend($weekly['items'][0]['info_url']===CSC_Controls::SITE.'/?page_id=3636#parish-promotion-11', 'automatic More Information link uses stable anchor');
check_backend($weekly['items'][1]['info_url']===CSC_Controls::SITE.'/?page_id=22', 'explicit legacy link preserved');
check_backend($weekly['weekly_items'][0]['anchor']==='parish-promotion-11' && $weekly['weekly_items'][0]['flyer_url']===wp_get_attachment_url(5002),'original flyer opens from unique anchor');
check_backend(!in_array(15,array_column(CSC_Parish_Promotions::active_records('2026-10-19'),'id'),true),'inclusive end expires next local day');
get_post(11)->post_status='draft';
check_backend(count(CSC_Parish_Promotions::public_feed()['weekly_items'])===1, 'withdrawn flyer disappears immediately');
get_post(11)->post_status='publish';
check_backend(CSC_Parish_Promotions::valid_flyer(7001) && !CSC_Parish_Promotions::valid_flyer(7002), 'PDF with preview accepted, previewless PDF refused');
$GLOBALS['meta'][11]['_csc_promo_image_id']=7001;
$pdf=CSC_Parish_Promotions::public_feed()['weekly_items'][0];
check_backend(substr($pdf['image']['src'],-4)==='.jpg' && substr($pdf['flyer_url'],-4)==='.pdf','PDF renders preview and links original');
$GLOBALS['meta'][11]['_csc_promo_image_id']=5002;
$GLOBALS['weekly_page']->post_content='';
check_backend(CSC_Parish_Promotions::public_feed()['weekly_items']===array() && CSC_Parish_Promotions::public_feed()['items'][0]['info_url']==='', 'no broken generated link if shortcode removed');
$GLOBALS['weekly_page']->post_content='[parish_promotions_weekly_events]';
$GLOBALS['live_mode']='0';
check_backend(CSC_Parish_Promotions::public_feed()['weekly_items']===array(), 'demo posters never enter Weekly Events');
$GLOBALS['live_mode']='1';
$response = CSC_Parish_Promotions::rest_feed();
check_backend($response->status === 200 && strpos($response->headers['Cache-Control'], 'no-store') !== false, 'date-sensitive endpoint forbids caching');
$GLOBALS['posts'] = array();
check_backend(CSC_Parish_Promotions::public_feed()['items'] === array(), 'no published active entries means no carousel');
$GLOBALS['url'] = 'https://stpeterpr.org';
check_backend(CSC_Parish_Promotions::public_feed()['mode'] === 'off' && !CSC_Parish_Promotions::enabled(), 'production disabled regardless of saved mode');
$GLOBALS['registered'] = array();
CSC_Parish_Promotions::register_type();
check_backend(!isset($GLOBALS['registered'][CSC_Parish_Promotions::TYPE]), 'production never registers private promotion type');
$GLOBALS['url'] = CSC_Controls::SITE;
$GLOBALS['can_edit'] = false;
$_POST = array('_wpnonce' => 'csc_promotion_save');
try { CSC_Parish_Promotions::save(); check_backend(false,'unauthorized save must fail'); }
catch (RuntimeException $e) { check_backend(strpos($e->getMessage(), 'not authorized') !== false, 'unauthorized save rejected'); }
$GLOBALS['can_edit'] = true;
$_POST = array(
    '_wpnonce'=>'csc_promotion_save', 'promotion_id'=>'0',
    'title'=>'Test', 'image_id'=>'5001', 'start'=>'2026-02-30', 'end'=>'2026-10-22',
    'sort'=>'100', 'status'=>'publish', 'info_url'=>'', 'signup_url'=>'',
);
try { CSC_Parish_Promotions::save(); check_backend(false, 'invalid display window must fail'); }
catch (RuntimeException $e) { check_backend(strpos($e->getMessage(), 'start and end') !== false, 'invalid date rejected before write'); }
$_POST['start'] = '2026-10-18';
$_POST['info_url'] = 'javascript:alert(1)';
try { CSC_Parish_Promotions::save(); check_backend(false, 'javascript URL must fail'); }
catch (RuntimeException $e) { check_backend(strpos($e->getMessage(), 'complete') !== false, 'unsafe URL rejected before write'); }
$_POST['info_url'] = '';
$_POST['image_id'] = '12';
try { CSC_Parish_Promotions::save(); check_backend(false, 'non-image must fail'); }
catch (RuntimeException $e) { check_backend(strpos($e->getMessage(), 'Media Library') !== false, 'invalid media ID refused'); }

// A newly created record must return to a blank Add form rather than
// quietly editing it. Existing records must retain a clearly marked edit route.
$created_url = CSC_Parish_Promotions::save_redirect_url(4217, true);
check_backend(strpos($created_url, 'notice=created') !== false &&
    strpos($created_url, 'saved_id=4217') !== false &&
    strpos($created_url, 'edit=') === false,
    'first save returns to blank Add form with edit link to created record');
$updated_url = CSC_Parish_Promotions::save_redirect_url(4215, false);
check_backend(strpos($updated_url, 'notice=updated') !== false &&
    strpos($updated_url, 'edit=4215') !== false &&
    strpos($updated_url, 'saved_id=') === false,
    'saving an edited record keeps existing item in edit mode');

// Guard the UI contract that avoids accidentally overwriting the last save.
$source = file_get_contents(__DIR__ . '/../includes/class-csc-parish-promotions.php');
check_backend(strpos($source, 'class="page-title-action csc-promo-add-new"') !== false &&
    strpos($source, 'Add New Promotion') !== false,
    'Add New action is prominent at the top of the admin screen');
check_backend(strpos($source, 'Save Changes updates this record') !== false &&
    strpos($source, 'After you save, it will reset') !== false,
    'existing vs new promotion forms explicitly describe save behavior');
check_backend(strpos($source, 'Edit this promotion') !== false &&
    strpos($source, 'self::save_redirect_url($saved_id, !$id)') !== false,
    'created confirmation links to edit and save POST uses tested redirect helper');

$js = file_get_contents(__DIR__ . '/../assets/promotions-preview.js');
$admin = file_get_contents(__DIR__ . '/../assets/promotions-admin.js');
check_backend(strpos($js, "cache: 'no-store'") !== false && strpos($js, 'Date.now()') !== false, 'browser fetch avoids stale website caches');
check_backend(strpos($js, 'response.json()') !== false && strpos($js, "buildFeed(feed)") !== false, 'carousel hydrates from public managed feed');
check_backend(strpos($js, "root.dataset.mode === 'managed'") !== false, 'fetch errors fail closed rather than display expired promotions');
check_backend(strpos($admin, "wp.media") !== false && strpos($admin, "image.sizes") !== false, 'staff use native image library');
// MCP and staff share the existing validation and data model.
$call = static function ($name,$args=array()) { return CSC_Promotion_Abilities::dispatch($name,$args); };
$input=array('title'=>'Advent prayer','image_id'=>5001,'start'=>'2026-10-18','end'=>'2026-10-20','status'=>'publish','info_url'=>'https://stpeterpr.org/design-demo/?page_id=22#prayer','event_when'=>'Wednesday at 5:30 PM','event_where'=>"St. Peter's",'description'=>'Join us for prayer.');
$GLOBALS['can_edit']=false;
check_backend(is_wp_error($call('list-promotions')), 'MCP list requires authorization');
$GLOBALS['can_edit']=true;
$GLOBALS['url']='https://example.org';
check_backend(is_wp_error($call('create-promotion',$input)), 'MCP wrong site blocked');
$GLOBALS['url']=CSC_Controls::SITE;
$wpdb->busy=true;
check_backend(is_wp_error($call('create-promotion',$input)), 'concurrent write blocked');
$wpdb->busy=false;
check_backend(is_wp_error($call('create-promotion',array_replace($input,array('image_id'=>-5001)))), 'invalid image ID rejected');
check_backend(is_wp_error($call('create-promotion',array_replace($input,array('end'=>'2026-02-30')))), 'invalid date rejected');
check_backend(is_wp_error($call('create-promotion',array_replace($input,array('info_url'=>'javascript:alert(1)')))), 'unsafe link rejected');
check_backend(is_wp_error($call('create-promotion',array_replace($input,array('unknown'=>true)))), 'unknown field rejected');
$created=$call('create-promotion',$input);
check_backend(!is_wp_error($created) && $created['active']===true && $created['record']['status']==='publish', 'MCP create published and active');
check_backend($created['record']['event_when']==='Wednesday at 5:30 PM','MCP optional event details persisted');
check_backend(is_wp_error($call('create-promotion',array_replace($input,array('description'=>str_repeat('x',601))))),'oversized event description refused');
$id=$created['record']['id']; $rev=$created['record']['revision'];
check_backend(count($call('list-promotions')['records'])===1, 'MCP list includes persisted promotion');
check_backend(is_wp_error($call('create-promotion',$input)), 'overlapping duplicate rejected');
check_backend(is_wp_error($call('update-promotion',array('id'=>$id,'expected_revision'=>str_repeat('0',64),'end'=>'2026-10-21'))), 'stale revision rejected');
$changed=$call('update-promotion',array('id'=>$id,'expected_revision'=>$rev,'end'=>'2026-10-21'));
check_backend(!is_wp_error($changed) && $changed['record']['end']==='2026-10-21' && $changed['record']['info_url']===$input['info_url'] && $changed['record']['event_when']===$input['event_when'] && $changed['record']['description']===$input['description'], 'partial update preserves other fields');
check_backend($changed['record']['revision']!==$rev, 'metadata-only edit changes revision even in same second');
$withdrawn=$call('update-promotion',array('id'=>$id,'expected_revision'=>$changed['record']['revision'],'status'=>'draft'));
check_backend(!is_wp_error($withdrawn) && !$withdrawn['active'] && $withdrawn['record']['status']==='draft', 'withdraw without deleting');
check_backend(count(CSC_Parish_Promotions::records())===1 && count(CSC_Parish_Promotions::active_records())===0, 'withdrawn record retained');
check_backend($GLOBALS['audit']['csc_promotion_change_'.$changed['change_id']]['before']['end']==='2026-10-20', 'durable prior values recorded');
echo $GLOBALS['count'] . " Parish Promotions admin/backend tests passed.\n";

