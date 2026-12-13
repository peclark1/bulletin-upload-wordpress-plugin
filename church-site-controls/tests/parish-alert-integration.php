<?php
// Isolated tests for manual alert validation, public feed and RSS review rules.
// These do not substitute for real WordPress integration or browser tests.
define('DAY_IN_SECONDS',86400);
define('HOUR_IN_SECONDS',3600);
define('CSC_ALERT_WEATHER_POLICY_URL','https://stpeterpr.org/weather-policy/');
function add_action(...$args) {}
function add_filter(...$args) {}
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function sanitize_textarea_field($s) { return trim(strip_tags($s)); }
function wp_strip_all_tags($s) { return strip_tags($s); }
function wp_parse_url($url,$component=-1) { return parse_url($url,$component); }
function home_url() { return 'https://stpeterpr.org'; }
function get_template() { return $GLOBALS['theme']; }
function current_user_can($cap) { return in_array($cap,$GLOBALS['caps'],true); }
function get_option($key,$default=false) { return $GLOBALS['options'][$key] ?? $default; }
function maybe_serialize($v) { return serialize($v); }
function wp_cache_delete(...$args) {}
function sanitize_key($v) { return preg_replace('/[^a-z0-9_-]/','',strtolower($v)); }
function wp_safe_remote_get($url,$args) { $GLOBALS['fetches']++; return $GLOBALS['http_response']; }
function wp_remote_retrieve_response_code($r) { return $r['status']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function wp_next_scheduled($hook) { return $GLOBALS['next_cron'] ?? false; }
function wp_schedule_event($time,$interval,$hook) { $GLOBALS['next_cron']=$time; return true; }
function wp_clear_scheduled_hook($hook) { unset($GLOBALS['next_cron']); }
function nocache_headers() {}
function check_admin_referer($action) { return true; }
function get_current_user_id() { return 1; }
function wp_generate_uuid4() { static $n=0; return sprintf('12345678-1234-1234-1234-%012d',++$n); }
function admin_url($path) { return 'https://stpeterpr.org/wp-admin/'.$path; }
function add_query_arg($args,$url) { return $url.'?'.http_build_query($args); }
function wp_safe_redirect($url) { throw new PreviewResponse(302,$url); }
function wp_die($message,$title='',$args=array()) { throw new PreviewResponse($args['response'] ?? 500,$message); }
function esc_html($value) { return htmlspecialchars($value,ENT_QUOTES,'UTF-8'); }
function wp_unslash($v) { return $v; }
function is_user_logged_in() { return $GLOBALS['logged_in'] ?? false; }
function check_ajax_referer($action,$field,$die) { return $GLOBALS['valid_nonce'] ?? false; }
class PreviewResponse extends Exception {
    public $status,$data;
    function __construct($status,$data) { $this->status=$status; $this->data=$data; }
}
function wp_send_json_error($data,$status) { throw new PreviewResponse($status,$data); }
function wp_send_json_success($data) { throw new PreviewResponse(200,$data); }
class TestDB {
    public $options='wp_options';
    function prepare($sql,...$args) { return array($sql,$args); }
    function query($prepared) {
        list($sql,$args)=$prepared;
        if (strpos($sql,'INSERT IGNORE')===0) {
            list($key,$value)=$args;
            if (isset($GLOBALS['options'][$key])) return 0;
        } else {
            list($value,$key,$before)=$args;
            if (!isset($GLOBALS['options'][$key]) || serialize($GLOBALS['options'][$key])!==$before) return 0;
            if ($before===$value) return 0;
        }
        $GLOBALS['options'][$key]=unserialize($value);
        return 1;
    }
}
$GLOBALS['wpdb']=new TestDB();
$GLOBALS['fetches']=0;
class WP_Error {
    private $message,$code;
    function __construct($code,$message) { $this->message=$message; $this->code=$code; }
    function get_error_code() { return $this->code; }
    function get_error_message() { return $this->message; }
}
function is_wp_error($v) { return $v instanceof WP_Error; }
class WP_REST_Response {
    public $data,$headers=array();
    function __construct($data,$status) { $this->data=$data; }
    function header($name,$value) { $this->headers[$name]=$value; }
}
class CSC_Controls {
    const LIVE_SITE='https://stpeterpr.org';
    static function site_identity() { return $GLOBALS['site']; }
}
require_once __DIR__.'/../includes/class-csc-alert-rules.php';
require_once __DIR__.'/../includes/class-csc-parish-alerts.php';
require_once __DIR__.'/../includes/class-csc-alert-flocknote.php';
require_once __DIR__.'/../includes/class-csc-alert-automatic.php';
function check($test,$label) {
    if (!$test) { fwrite(STDERR,"FAIL: ".$label.PHP_EOL); exit(1); }
}
$GLOBALS['site']=CSC_Controls::LIVE_SITE;
$GLOBALS['theme']='kadence';
$GLOBALS['caps']=array('edit_pages','publish_pages');
$now=time();
$row=array('status'=>'publish','category'=>'weather','title'=>'Test headline','message'=>'Test content','starts_at'=>$now-30,'expires_at'=>$now+3600);
$GLOBALS['options']=array(CSC_Parish_Alerts::OPTION=>array('records'=>array(
    $row,'12345678-1234-1234-1234-123456789abc'=>array_merge($row,array('status'=>'draft','title'=>'Private draft')),
    array_merge($row,array('expires_at'=>$now-1,'starts_at'=>$now-3600)),
    array_merge($row,array('starts_at'=>$now+60)),
    array_merge($row,array('status'=>'withdrawn')),
    array_merge($row,array('category'=>'cancellation','title'=>'Second active alert','actor'=>99)),
),'audit'=>array(array('private'=>'do not disclose'))));
check(CSC_Parish_Alerts::can_manage(),'editor permission');
$GLOBALS['caps']=array('edit_pages');
check(!CSC_Parish_Alerts::can_manage(),'cannot publish without publish_pages');
$GLOBALS['caps']=array('publish_pages');
check(!CSC_Parish_Alerts::can_manage(),'cannot manage without edit_pages');
$GLOBALS['caps']=array('edit_pages','publish_pages');
check(!CSC_Parish_Alerts::enabled(),'public display off by default');
check(CSC_Parish_Alerts::feed()->data['items']===array(),'disabled feed empty even with published records');
ob_start(); CSC_Parish_Alerts::shell(); check(ob_get_clean()==='','no disabled public shell');
$draft_id='12345678-1234-1234-1234-123456789abc';
check(CSC_Parish_Alerts::preview_item($draft_id)['title']==='Private draft','authorized saved draft preview even when public off');
check(CSC_Parish_Alerts::preview_item('invalid')===null,'invalid preview id rejected');
$GLOBALS['caps']=array();
check(CSC_Parish_Alerts::preview_item($draft_id)===null,'unauthorized draft preview rejected');
$GLOBALS['caps']=array('edit_pages','publish_pages');
check(!CSC_Alert_Flocknote::scheduled_enabled(),'scheduled checks off by default');
check(CSC_Alert_Flocknote::schedules(array())[CSC_Alert_Flocknote::INTERVAL]['interval']===120,'two minute target');
define('CSC_PRODUCTION_ALERTS_ENABLED',true);
$response=CSC_Parish_Alerts::feed();
check(count($response->data['items'])===2,'only active published items');
check($response->data['items'][0]['category']==='cancellation','severity ordering');
check(!isset($response->data['items'][0]['actor']) && !isset($response->data['audit']),'no private data');
check(strpos($response->headers['Cache-Control'],'no-store')!==false,'cache control');
$GLOBALS['site']='https://stpeterpr.org/design-demo';
check(!CSC_Parish_Alerts::enabled() && !CSC_Parish_Alerts::can_manage(),'wrong site rejected');
check(CSC_Parish_Alerts::feed()->data['items']===array(),'wrong site feed empty');
$GLOBALS['site']=CSC_Controls::LIVE_SITE;
$input=array('category'=>'weather','title'=>'<b>Snow</b>','message'=>'Office closed','start'=>'2026-12-09T08:00','expiry'=>'2026-12-09T12:00');
$result=CSC_Parish_Alerts::validate($input,strtotime('2026-12-09T13:00:00Z'));
check(!is_wp_error($result) && $result['title']==='Snow','valid sanitized manual alert');
foreach (array(array('category'=>'unknown'),array('message'=>''),array('expiry'=>'2026-12-09T07:00'),array('expiry'=>'2026-12-20T08:00'),array('start'=>array())) as $bad) {
    check(is_wp_error(CSC_Parish_Alerts::validate(array_merge($input,$bad),strtotime('2026-12-09T13:00:00Z'))),'reject invalid input');
}
check(!CSC_Alert_Flocknote::configured(),'Flocknote disabled by default');
$baseline=strtotime('2026-12-08T12:00:00Z');
$xml='<rss version="2.0"><channel><item><guid>old</guid><title>WEATHER ALERT: Old</title><description>Old notice</description><pubDate>Tue, 08 Dec 2026 11:00:00 +0000</pubDate></item></channel></rss>';
$rows=CSC_Alert_Flocknote::parse($xml);
check(!is_wp_error($rows) && count($rows)===1,'valid RSS parsed');
$state=CSC_Alert_Flocknote::advance(array(),$rows,$baseline);
check(count($state['seen'])===1 && !$state['candidates'],'first fetch baselines only');
check($state['last_attempt']===$baseline && $state['last_error']==='','successful poll diagnostics');
$make=static function($guid,$category,$title,$message,$time) {
    return array('guid'=>hash('sha256',$guid),'category'=>$category,'title'=>$title,'message'=>$message,'published'=>$time);
};
$poll=array(
    $make('new1','weather','WEATHER ALERT: Snow','Office closed',$baseline+60),
    $make('new2','weather','WEATHER ALERT: Snow','Office closed',$baseline+61),
    $make('ordinary',null,'Weekly bulletin','See you Sunday',$baseline+60),
    $make('past','weather','WEATHER ALERT: Old again','Old',$baseline-1),
    $make('future','weather','WEATHER ALERT: Future','Untrusted timestamp',$baseline+3600),
    $make('missing','weather','WEATHER ALERT: Missing','No timestamp',null)
);
$state=CSC_Alert_Flocknote::advance($state,$poll,$baseline+120);
check(count($state['candidates'])===1,'new marked notice only, duplicate/ordinary/old/future filtered');
define('CSC_ALERT_FLOCKNOTE_REVIEW_ENABLED',true);
define('CSC_ALERT_FLOCKNOTE_FEED_URL','https://rss.flocknote.com/12345');
$GLOBALS['options'][CSC_Alert_Flocknote::OPTION]=$state;
$guid=hash('sha256','new1');
check(CSC_Alert_Flocknote::candidate($guid,$baseline+120)['title']==='WEATHER ALERT: Snow','eligible source can prefill a draft');
check(CSC_Alert_Flocknote::candidate($guid,$baseline+3*DAY_IN_SECONDS)===null,'expired source cannot prefill');
$GLOBALS['caps']=array();
check(CSC_Alert_Flocknote::candidate($guid,$baseline+120)===null,'private review source permission');
$GLOBALS['caps']=array('edit_pages','publish_pages');
check(!CSC_Alert_Flocknote::scheduled_enabled(),'review enabled does not enable scheduling');
define('CSC_ALERT_FLOCKNOTE_SCHEDULE_ENABLED',true);
check(CSC_Alert_Flocknote::scheduled_enabled(),'explicit schedule opt-in');
$GLOBALS['site']='https://stpeterpr.org/design-demo';
check(!CSC_Alert_Flocknote::scheduled_enabled(),'schedule refused on wrong site');
$GLOBALS['site']=CSC_Controls::LIVE_SITE;
$state=CSC_Alert_Flocknote::advance($state,$poll,$baseline+180);
check(count($state['candidates'])===1,'repeat GUID does not duplicate');
$state=CSC_Alert_Flocknote::advance($state,$poll,$baseline+3*DAY_IN_SECONDS);
check(count($state['candidates'])===0,'old candidates expire without replay');
foreach (array('<broken','<!DOCTYPE rss [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss/>','<rss><channel><item><title>No GUID</title></item></channel></rss>') as $invalid) {
    check(is_wp_error(CSC_Alert_Flocknote::parse($invalid)),'invalid or unsafe RSS refused');
}
// Real AJAX callback guards (stubbed WordPress transport).
$_POST=array('id'=>$draft_id,'nonce'=>'dummy');
$GLOBALS['logged_in']=false;
$GLOBALS['valid_nonce']=true;
try { CSC_Parish_Alerts::preview_ajax(); check(false,'must terminate'); }
catch (PreviewResponse $e) { check($e->status===403,'anonymous preview denied'); }
$GLOBALS['logged_in']=true;
$GLOBALS['valid_nonce']=false;
try { CSC_Parish_Alerts::preview_ajax(); check(false,'must terminate'); }
catch (PreviewResponse $e) { check($e->status===403,'bad nonce denied'); }
$GLOBALS['valid_nonce']=true;
try { CSC_Parish_Alerts::preview_ajax(); check(false,'must terminate'); }
catch (PreviewResponse $e) { check($e->status===200 && $e->data['title']==='Private draft','authorized nonce returns draft'); }
// Draft removal requires a current revision, draft status and confirmation.
$stored=$GLOBALS['options'][CSC_Parish_Alerts::OPTION];
$stored['records']['published-id']=$row;
$GLOBALS['options'][CSC_Parish_Alerts::OPTION]=$stored;
$revision=hash('sha256',serialize($stored));
$_POST=array('id'=>$draft_id,'intent'=>'delete','revision'=>$revision);
try { CSC_Parish_Alerts::save(); check(false,'must terminate'); }
catch (PreviewResponse $e) { check($e->status===400,'unconfirmed deletion rejected'); }
$_POST['confirm_delete']='1';
$_POST['id']='published-id';
try { CSC_Parish_Alerts::save(); check(false,'must terminate'); }
catch (PreviewResponse $e) { check($e->status===400,'published deletion rejected'); }
$_POST['id']=$draft_id;
$_POST['revision']=str_repeat('0',64);
try { CSC_Parish_Alerts::save(); check(false,'must terminate'); }
catch (PreviewResponse $e) { check($e->status===409,'stale deletion rejected'); }
$_POST['revision']=$revision;
try { CSC_Parish_Alerts::save(); check(false,'must terminate'); }
catch (PreviewResponse $e) { check($e->status===302,'confirmed draft deleted'); }
$after=$GLOBALS['options'][CSC_Parish_Alerts::OPTION];
check(!isset($after['records'][$draft_id]) && isset($after['records']['published-id']),'only selected draft removed');
$last=end($after['audit']);
check($last['intent']==='delete' && $last['before']['title']==='Private draft' && $last['after']===null,'draft deletion audit retained');
// Existing dev1 baseline survives failed and successful checks.
$existing=array('baseline'=>time()-3600,'seen'=>array('old'=>time()-3600),'candidates'=>array(),'last_success'=>time()-100);
$GLOBALS['options'][CSC_Alert_Flocknote::OPTION]=$existing;
$GLOBALS['http_response']=new WP_Error('http_request_not_executed','blocked URL');
check(is_wp_error(CSC_Alert_Flocknote::poll_once()),'blocked request reported');
$failed=$GLOBALS['options'][CSC_Alert_Flocknote::OPTION];
check($failed['baseline']===$existing['baseline'] && $failed['last_success']===$existing['last_success'],'failed poll preserves baseline and last success');
check(strpos($failed['last_error'],'allowlist')!==false,'actionable blocked HTTP diagnostic');
check(is_wp_error(CSC_Alert_Flocknote::poll_once()) && $GLOBALS['fetches']===1,'immediate duplicate fetch refused');
$GLOBALS['options'][CSC_Alert_Flocknote::OPTION]['last_attempt']=time()-30;
$GLOBALS['http_response']=array('status'=>200,'body'=>'<rss><channel><item><guid>fresh</guid><title>PARISH ALERT: New</title><description>Notice</description><pubDate>'.gmdate('D, d M Y H:i:s').' +0000</pubDate></item></channel></rss>');
check(CSC_Alert_Flocknote::poll_once()===true,'successful check after failure');
$updated=$GLOBALS['options'][CSC_Alert_Flocknote::OPTION];
check($updated['baseline']===$existing['baseline'] && $updated['last_error']==='' && count($updated['candidates'])===1,'recovery preserves baseline and imports new review candidate');
$GLOBALS['caps']=array('manage_options');
CSC_Alert_Flocknote::reconcile_schedule();
$next=$GLOBALS['next_cron'];
CSC_Alert_Flocknote::reconcile_schedule();
check($next===$GLOBALS['next_cron'],'schedule reconciliation idempotent');
CSC_Alert_Flocknote::deactivate();
check(empty($GLOBALS['next_cron']),'deactivation clears schedule');
echo "Manual alerts and Flocknote review tests passed.\n";

// Automatic protocol, live activation guard, correction and isolation.
$GLOBALS['caps']=array('edit_pages','publish_pages');
$at=strtotime('2026-12-13T15:00:00Z');
$makeAuto=static function($id,$subject,$ts,$body='Possibly truncated ...') {
    return array('guid'=>hash('sha256',$id),'category'=>CSC_Alert_Rules::category($subject),'title'=>$subject,'message'=>$body,'published'=>$ts);
};
$base=array('records'=>array(),'audit'=>array());
$source=$makeAuto('a','CANCELLATION: No Mass, Rosary or Stations at either church today | through today',$at);
$auto=CSC_Alert_Automatic::transition($base,$source,$at,'demo-a');
check(count($auto['records'])===1 && $auto['records']['demo-a']['status']==='publish','complete subject accepted');
check($auto['records']['demo-a']['expires_at']===strtotime('2026-12-14T06:00:00Z'),'same-day expiry at Central midnight');
check(strpos($auto['records']['demo-a']['message'],'Possibly truncated')===false,'RSS body never automatically displayed');
check(CSC_Alert_Automatic::transition($auto,$source,$at+1,'demo-repeat')===$auto,'same source replay ignored');
$duplicate=CSC_Alert_Automatic::transition($auto,$makeAuto('duplicate',$source['title'],$at+1),$at+1,'demo-duplicate');
check(count($duplicate['records'])===1 && $duplicate['auto_seen'][hash('sha256','duplicate')]['result']==='duplicate','semantic duplicate suppressed');
$corrected=$makeAuto('update','CANCELLATION: UPDATE: 12:10 PM Mass will take place at St. Peter’s; evening Masses canceled | through today | replaces No Mass, Rosary or Stations at either church today',$at+60);
$updated=CSC_Alert_Automatic::transition($duplicate,$corrected,$at+60,'demo-b');
check($updated['records']['demo-a']['status']==='withdrawn' && $updated['records']['demo-b']['status']==='publish','explicit correction atomically replaces original');
check(count($updated['audit'])===3,'publish, replace, publish audited');
check(!CSC_Alert_Rules::active($updated['records']['demo-b'],strtotime('2026-12-14T06:00:00Z')),'corrected notice expires');
foreach (array(
    'Weekly bulletin',
    'CANCELLATION: No Church activities today',
    'CANCELLATION: No Mass ... | through today',
    'CANCELLATION: No Mass tomorrow | through today',
    'CANCELLATION: No Mass | through 2026-02-30',
    'CANCELLATION: No Mass today | through 2026-12-15',
    'CANCELLATION: No Mass | through 2026-12-31',
    'CANCELLATION: UPDATE: New plan | through today | replaces Unknown alert',
    'CANCELLATION: New plan | through today | replaces No Mass'
) as $i=>$bad) {
    $held=CSC_Alert_Automatic::transition($base,$makeAuto('bad'.$i,$bad,$at),$at,'bad');
    check(!$held['records'] && $held['auto_seen'][hash('sha256','bad'.$i)]['result']==='review','ambiguous/unmarked notice held: '.$bad);
}
$future=CSC_Alert_Automatic::interpret($makeAuto('f','CANCELLATION: No 9 AM Mass at St. Peter’s on December 18 | through 2026-12-18',$at),$at);
check(!is_wp_error($future) && $future['expires_at']===strtotime('2026-12-19T06:00:00Z'),'advance cancellation date honored');
$manual=$auto;
unset($manual['records']['demo-a']['auto_key']);
$held=CSC_Alert_Automatic::transition($manual,$corrected,$at+60,'no-replace');
check(count($held['records'])===1 && $held['records']['demo-a']['status']==='publish','manual edit never overwritten by automatic update');
$old=$GLOBALS['options'][CSC_Parish_Alerts::OPTION];
check(!CSC_Alert_Automatic::enabled(),'automatic publication defaults off even when public alerts enabled');
check(CSC_Parish_Alerts::process_automatic(array($source),$at)===true && $GLOBALS['options'][CSC_Parish_Alerts::OPTION]===$old,'disabled processing never changes live storage');
// Demo data is stored separately and public feed cannot see it.
$updated['now']=$at+60;
$demoId='12345678-1234-1234-1234-999999999999';
$updated['records'][$demoId]=$updated['records']['demo-b'];
$GLOBALS['options'][CSC_Alert_Automatic::DEMO_OPTION]=$updated;
check(strpos(CSC_Parish_Alerts::preview_item($demoId)['title'],'DEMO')===0,'manager can preview simulated alert');
check(CSC_Parish_Alerts::feed()->data['items']===array_values(CSC_Parish_Alerts::feed()->data['items']),'public feed remains normal');
check(strpos(json_encode(CSC_Parish_Alerts::feed()->data),'12:10 PM Mass will take place')===false,'demo data never enters public feed');
$GLOBALS['caps']=array();
check(CSC_Parish_Alerts::preview_item($demoId)===null,'anonymous cannot see demo');
$GLOBALS['caps']=array('edit_pages','publish_pages');
$GLOBALS['options'][CSC_Alert_Automatic::DEMO_OPTION]['now']=strtotime('2026-12-14T06:00:00Z');
check(CSC_Parish_Alerts::preview_item($demoId)===null,'demo expiry uses simulated clock');
// Explicit enable with activation boundary; fixed test clock is intentional.
define('CSC_ALERT_FLOCKNOTE_AUTO_ENABLED',true);
define('CSC_ALERT_FLOCKNOTE_AUTO_START','2026-12-13T08:59');
check(CSC_Alert_Automatic::enabled(),'explicit automatic publication enable');
$GLOBALS['options'][CSC_Parish_Alerts::OPTION]=$base;
$beforeCutoff=$makeAuto('before','CANCELLATION: No Mass at St. Peter’s | through today',$at-61);
check(CSC_Parish_Alerts::process_automatic(array($beforeCutoff,$source),$at)===true,'live automatic processing committed');
$live=$GLOBALS['options'][CSC_Parish_Alerts::OPTION];
check(count($live['records'])===1 && !isset($live['auto_seen'][$beforeCutoff['guid']]),'never replay preactivation alert');
check(CSC_Parish_Alerts::process_automatic(array($source),$at+1)===true && $GLOBALS['options'][CSC_Parish_Alerts::OPTION]===$live,'repeated polling is idempotent');
$GLOBALS['site']='https://example.org';
check(!CSC_Alert_Automatic::enabled(),'wrong installation cannot automatically publish');
echo "Automatic alerts, correction, expiration and isolated preview tests passed.\n";
