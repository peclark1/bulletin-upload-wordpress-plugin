<?php
require_once __DIR__ . '/../includes/class-csc-alert-rules.php';
function alert_assert($condition, $description) {
    if (!$condition) { fwrite(STDERR, "FAIL: " . $description . PHP_EOL); exit(1); }
}
alert_assert(CSC_Alert_Rules::category('WEATHER ALERT: Snow') === 'weather', 'weather prefix');
alert_assert(CSC_Alert_Rules::category('CANCELLATION: Friday Mass') === 'cancellation', 'cancellation prefix');
alert_assert(CSC_Alert_Rules::category('PARISH ALERT: Office closed') === 'parish', 'parish prefix');
foreach (array('Weekly bulletin', 'No Friday morning Mass', 'Reminder: WEATHER ALERT: Snow', 'WEATHER ALERT:', 'weather alert: Snow') as $title) {
    alert_assert(CSC_Alert_Rules::category($title) === null, 'ignore unmarked/empty title: ' . $title);
}
$zone = new DateTimeZone('America/Chicago');
alert_assert(CSC_Alert_Rules::local_timestamp('2026-12-09T08:00', $zone) === strtotime('2026-12-09T14:00:00Z'), 'winter local time');
foreach (array('2026-02-30T08:00','2026-03-08T02:30','2026-11-01T01:30','2026-12-09T24:00','tomorrow') as $value) {
    alert_assert(CSC_Alert_Rules::local_timestamp($value, $zone) === null, 'invalid or ambiguous time: ' . $value);
}
$row = array('status'=>'publish','category'=>'weather','title'=>'Snow','message'=>'Office closed','starts_at'=>100,'expires_at'=>200);
alert_assert(!CSC_Alert_Rules::active($row, 99), 'future hidden');
alert_assert(CSC_Alert_Rules::active($row, 100), 'inclusive start');
alert_assert(CSC_Alert_Rules::active($row, 199), 'before expiration');
alert_assert(!CSC_Alert_Rules::active($row, 200), 'exclusive expiry');
foreach (array('draft','withdrawn','trash') as $status) {
    alert_assert(!CSC_Alert_Rules::active(array_merge($row,array('status'=>$status)),150), 'unpublished hidden: ' . $status);
}
alert_assert(!CSC_Alert_Rules::active(array_merge($row,array('expires_at'=>100)),100),'invalid interval');
alert_assert(!CSC_Alert_Rules::active(array_merge($row,array('category'=>'unknown')),150),'unknown category');
alert_assert(!CSC_Alert_Rules::active(array_merge($row,array('message'=>'')),150),'empty message');
alert_assert(CSC_Alert_Rules::fingerprint('weather','Snow','Office  closed') === CSC_Alert_Rules::fingerprint('weather','Snow','<p>Office closed</p>'),'normalized duplicate');
alert_assert(CSC_Alert_Rules::fingerprint('weather','Snow','Office closed') !== CSC_Alert_Rules::fingerprint('weather','Snow','Mass canceled'),'distinct messages');
echo "Parish Alerts rule tests passed.\n";
