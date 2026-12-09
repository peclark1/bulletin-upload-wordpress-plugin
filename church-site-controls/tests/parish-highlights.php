<?php
/** Standalone tests of Highlights data boundaries, dates and public guard. */
function add_action(...$args) {}
function add_shortcode(...$args) {}
function get_template() { return 'kadence'; }
function current_user_can($cap) { return true; }
function get_option($key,$default) { return $GLOBALS['test_state'] ?? $default; }
function is_wp_error($v) { return $v instanceof WP_Error; }
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function sanitize_textarea_field($s) { return trim(strip_tags($s)); }
function esc_url_raw($s,$protocols) { return $s; }
function wp_parse_url($s) { return parse_url($s); }
class WP_Error { public function __construct(...$args) {} }
class WP_REST_Response {
    public $data; public $headers=array();
    public function __construct($data,$status) { $this->data=$data; }
    public function header($k,$v) { $this->headers[$k]=$v; }
}
class CSC_Controls {
    const LIVE_SITE='https://stpeterpr.org';
    public static $identity=self::LIVE_SITE;
    public static function site_identity() { return self::$identity; }
    public static function is_staging_site() { return self::$identity==='https://stpeterpr.org/design-demo'; }
}
require dirname(__DIR__).'/includes/class-csc-parish-highlights.php';
function check($condition,$label) { if (!$condition) { fwrite(STDERR,"FAIL: $label\n"); exit(1); } }
$input=array('title'=>'Christmas Masses','message'=>"Dec. 24: 4 PM\nDec. 25: 9 AM",'start'=>'2026-12-10','end'=>'2026-12-25','url'=>'https://stpeterpr.org/weekly-events/');
$row=CSC_Parish_Highlights::validate($input);
check(!is_wp_error($row),'valid input');
check($row['message']===$input['message'],'preserve line breaks');
foreach (array('2026-02-30','2026-2-03','2026-13-01','') as $date) {
    check(!CSC_Parish_Highlights::valid_date($date),'invalid date '.$date);
}
check(CSC_Parish_Highlights::valid_date('2028-02-29'),'leap year');
check(is_wp_error(CSC_Parish_Highlights::validate(array_replace($input,array('end'=>'2026-12-09')))),'reverse window');
foreach (array('javascript:alert(1)','http://example.org','//example.org','https://user:pass@example.org') as $url) {
    check(is_wp_error(CSC_Parish_Highlights::validate(array_replace($input,array('url'=>$url)))),'unsafe link');
}
check(is_wp_error(CSC_Parish_Highlights::validate(array_replace($input,array('title'=>array('bad'))))),'reject array');
// Structured schedule: legacy rows stay readable, with no automatic migration.
$legacy=CSC_Parish_Highlights::display_item($input);
check($legacy['groups']===array() && $legacy['message']===$input['message'],'legacy text-only record');
$service=function($date,$occasion,$time,$location) {
    return array('date'=>$date,'occasion'=>$occasion,'time'=>$time,'location'=>$location);
};
$structured=array_replace($input,array(
    'title'=>'Advent & Christmas','eyebrow'=>'Celebrate the Season With Us','message'=>'',
    'schedule_title'=>'Christmas Mass Schedule','button_label'=>'View Full Advent & Christmas Schedule',
    'schedule'=>array(
        $service('2026-12-25','Christmas Day','09:00',"St. Peter's"),
        $service('2026-12-24','','20:00',"St. Mary's"),
        $service('2026-12-24','Christmas Eve','16:00',"St. Peter's"),
        $service('','','','')
    )
));
$valid=CSC_Parish_Highlights::validate($structured);
check(!is_wp_error($valid),'structured schedule without intro');
check(count($valid['schedule'])===3,'skip empty row');
check($valid['schedule'][0]['time']==='16:00' && $valid['schedule'][1]['time']==='20:00','chronological sort');
check($valid['schedule'][1]['occasion']==='Christmas Eve','same day occasion inherited');
$display=CSC_Parish_Highlights::display_item($valid);
check(count($display['groups'])===2,'group by date');
check($display['groups'][0]['label']==='Thursday, December 24','derived weekday');
check($display['groups'][0]['services'][0]['time']==='4:00 PM','twelve hour format');
check($display['groups'][0]['services'][1]['location']==="St. Mary's",'correct location');
check($display['groups'][1]['services'][0]['time']==='9:00 AM','morning format');
check($display['eyebrow']===$structured['eyebrow'] && $display['button_label']===$structured['button_label'],'custom labels');
check(!array_key_exists('schedule',$display) && !array_key_exists('start',$display),'only display fields');
$badRows=array(
    array($service('2026-02-30','','16:00','Church')),
    array($service('2026-12-24','','24:00','Church')),
    array($service('2026-12-24','','16:00','')),
    array($service('2026-12-24','Only occasion','','')),
    array($service('2026-12-24','Eve','16:00','Church'),$service('2026-12-24','Different','20:00','Church')),
    array($service('2026-12-24','','16:00','Church'),$service('2026-12-24','','16:00','Church')),
    array_fill(0,31,$service('','','','')),
    array('not a row'),
    'not an array'
);
foreach ($badRows as $bad) {
    check(is_wp_error(CSC_Parish_Highlights::validate(array_replace($structured,array('schedule'=>$bad)))),'reject invalid schedule');
}
check(is_wp_error(CSC_Parish_Highlights::validate(array_replace($structured,array('schedule_title'=>'')))),'schedule heading required');
check(is_wp_error(CSC_Parish_Highlights::validate(array_replace($structured,array('schedule'=>array())))),'empty content rejected');
check(!is_wp_error(CSC_Parish_Highlights::validate(array_replace($input,array('schedule'=>array())))),'simple text supported');

$row['status']='publish'; $row['updated_by']=77;
check(!CSC_Parish_Highlights::active($row,'2026-12-09'),'not started');
check(CSC_Parish_Highlights::active($row,'2026-12-10'),'inclusive start');
check(CSC_Parish_Highlights::active($row,'2026-12-25'),'inclusive end');
check(!CSC_Parish_Highlights::active($row,'2026-12-26'),'expired');
$draft=array_replace($row,array('status'=>'draft'));
check(!CSC_Parish_Highlights::active($draft,'2026-12-12'),'draft private');
$before=strtotime('2026-12-26T05:59:59Z');
$after=$before+1;
check(CSC_Parish_Highlights::today($before)==='2026-12-25','central day');
check(CSC_Parish_Highlights::today($after)==='2026-12-26','central midnight');
$items=CSC_Parish_Highlights::items(array($row,$draft),$before);
check(count($items)===1 && $items[0]['expires_at']===$after,'public expiry at next Central midnight');
check(!isset($items[0]['status'],$items[0]['updated_by']),'private metadata absent');
check(CSC_Parish_Highlights::items(array($row,$draft),$after)===array(),'expired removed');
$dst=array_replace($row,array('end'=>'2027-03-14'));
check(CSC_Parish_Highlights::public_item($dst)['expires_at']===strtotime('2027-03-15T05:00:00Z'),'DST boundary');
$GLOBALS['test_state']=array($row);
check(!CSC_Parish_Highlights::enabled(),'production off by default');
check(CSC_Parish_Highlights::feed()->data['items']===array(),'production gate');
check(strpos(CSC_Parish_Highlights::feed()->headers['Cache-Control'],'no-store')!==false,'no-store');
CSC_Controls::$identity=false;
check(!CSC_Parish_Highlights::can_manage(),'unauthorized installation');
CSC_Controls::$identity='https://stpeterpr.org/design-demo';
check(CSC_Parish_Highlights::enabled(),'staging authorized');
echo "Parish Highlights date, validation and public guard tests passed.\n";
