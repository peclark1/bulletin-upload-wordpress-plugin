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
class WP_Error {
    private $message;
    function __construct($code,$message) { $this->message=$message; }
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
echo "Manual alerts and Flocknote review tests passed.\n";
