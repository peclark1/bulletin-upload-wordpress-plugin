<?php
// Standalone boundary tests: WordPress storage/HTTP and the PDF merger are
// controlled doubles. Real PDF fidelity and live HTTPS transfer need staging.
define('ABSPATH', __DIR__);
define('DAY_IN_SECONDS', 86400);
define('MB_IN_BYTES', 1048576);
class WP_Error {
    private $code;
    public function __construct($code, $message = '') { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error($x) { return $x instanceof WP_Error; }
function add_action(...$args) {}
function add_shortcode(...$args) {}
function current_user_can($cap) { return $GLOBALS['authorized']; }
function get_current_user_id() { return 42; }
function absint($x) { return abs((int) $x); }
function trailingslashit($s) { return rtrim($s, '/') . '/'; }
function wp_parse_url($s) { return parse_url($s); }
function wp_parse_args($a, $b) { return array_merge($b, $a); }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
function set_transient($key, $value, $ttl) { $GLOBALS['transients'][$key] = $value; return true; }
function delete_transient($key) { unset($GLOBALS['transients'][$key]); }
function sanitize_file_name($s) { return basename($s); }
function __($s, $domain = '') { return $s; }
function wp_safe_remote_get($url, $args) {
    $GLOBALS['last_request'] = $args;
    file_put_contents($args['filename'], $GLOBALS['source']);
    return array('code' => $GLOBALS['http_code']);
}
function wp_remote_retrieve_response_code($r) { return $r['code']; }
class CBP_Storage {
    public static function private_root() { return $GLOBALS['root']; }
    public static function ensure_directories() { return true; }
    public static function create_job_directory($uid) {
        $path = self::private_root() . '/job-' . bin2hex(random_bytes(5));
        mkdir($path, 0700);
        return $path;
    }
    public static function delete_tree($path) {
        foreach (glob($path . '/*') ?: array() as $file) { unlink($file); }
        rmdir($path);
    }
}
class CBP_PDF_Merger {
    public static function is_pdf($file) {
        return is_readable($file) && file_get_contents($file, false, null, 0, 5) === '%PDF-';
    }
    public static function merge($inputs, $output) {
        if ($GLOBALS['merge_fails']) { return new WP_Error('cbp_merge_failed'); }
        $GLOBALS['merge_inputs'] = $inputs;
        $data = '';
        foreach ($inputs as $input) { $data .= file_get_contents($input); }
        file_put_contents($output, $data);
        return true;
    }
}
require __DIR__ . '/../includes/class-cbp-plugin.php';
require __DIR__ . '/../includes/class-cbp-schedule-v38.php';
function check($condition, $message) {
    if (! $condition) { throw new RuntimeException($message); }
}
function code($result, $expected) {
    check(is_wp_error($result) && $result->get_error_code() === $expected, 'Expected error ' . $expected);
}
$root = sys_get_temp_dir() . '/cbp-agent-test-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$authorized = true;
$source = "%PDF-1.4\nweekly test data";
$http_code = 200;
$merge_fails = false;
$transients = array();
$front = $root . '/front.pdf';
$back = $root . '/back.pdf';
file_put_contents($front, "%PDF-1.4\nfront");
file_put_contents($back, "%PDF-1.4\nback");
$options = array('cbp_settings' => array('front_cover' => $front, 'back_cover' => $back));
$url = 'https://sdmntprcentralus.oaiusercontent.com/files/01234567-89ab-cdef-0123-456789abcdef/raw?sp=r&se=2026-12-10T00%3A00%3A00Z&sig=test';
$api = CBP_Schedule_V38::instance();
try {
    check(CBP_Schedule_V38::valid_source_url($url), 'Valid signed URL rejected');
    foreach (array(
        str_replace('https:', 'http:', $url),
        str_replace('oaiusercontent.com', 'oaiusercontent.com.example.net', $url),
        str_replace('sdmntprcentralus.', 'user@sdmntprcentralus.', $url),
        str_replace('oaiusercontent.com/', 'oaiusercontent.com:443/', $url),
        str_replace('/raw?', '/other?', $url),
        str_replace('sp=r', 'sp=rw', $url),
        str_replace('&sig=test', '', $url),
        $url . '#fragment',
        "https://127.0.0.1/files/test/raw?sp=r&se=x&sig=x",
        "https://sdmntprcentralus.oaiusercontent.com/\nfiles/test/raw?sp=r&se=x&sig=x",
    ) as $bad) {
        check(! CBP_Schedule_V38::valid_source_url($bad), 'Unsafe source accepted');
    }
    $args = array('source_url' => $url, 'expected_size' => strlen($source));
    $authorized = false;
    code($api->ability_probe_bulletin_source($args), 'cbp_forbidden');
    $authorized = true;
    $probe = $api->ability_probe_bulletin_source($args);
    check(! is_wp_error($probe) && $probe['source_sha256'] === hash('sha256', $source), 'Probe checksum mismatch');
    check($last_request['redirection'] === 0 && $last_request['sslverify'] === true && $last_request['limit_response_size'] === strlen($source) + 1, 'Unsafe fetch options');
    check(! glob($root . '/job-*') && ! $transients, 'Probe left state behind');
    $http_code = 302;
    code($api->ability_probe_bulletin_source($args), 'cbp_source_fetch');
    $http_code = 200;
    code($api->ability_probe_bulletin_source(array_merge($args, array('expected_size' => strlen($source) + 1))), 'cbp_source_mismatch');
    check(! glob($root . '/job-*'), 'Failed transfer left temporary files');
    $prepare = array_merge($args, array('date' => '2026-12-13', 'filename' => 'weekly.pdf', 'expected_source_sha256' => $probe['source_sha256']));
    code($api->ability_prepare_bulletin_preview(array_merge($prepare, array('date' => '2026-02-31'))), 'cbp_prepare_arguments');
    code($api->ability_prepare_bulletin_preview(array_merge($prepare, array('expected_source_sha256' => str_repeat('0', 64)))), 'cbp_source_changed');
    $merge_fails = true;
    code($api->ability_prepare_bulletin_preview($prepare), 'cbp_merge_failed');
    check(! glob($root . '/job-*') && ! $transients, 'Merge failure left pending state');
    $merge_fails = false;
    $transients['cbp_schedule_review_42'] = array('bulletin_date' => '2026-12-06');
    code($api->ability_prepare_bulletin_preview($prepare), 'cbp_pending_work');
    unset($transients['cbp_schedule_review_42']);
    $result = $api->ability_prepare_bulletin_preview($prepare);
    check(! is_wp_error($result) && ! $result['reused'], 'Initial preview creation failed');
    $preview = get_transient('cbp_preview_42');
    check($preview['date'] === '2026-12-13' && $preview['sha256'] === hash_file('sha256', $preview['path']), 'Invalid preview record');
    check(file_get_contents($preview['path']) === file_get_contents($front) . $source . file_get_contents($back), 'Incorrect assembly order');
    check($preview['manifest'] === array('Front cover', 'weekly.pdf', 'Back cover'), 'Incorrect manifest');
    check(count($transients) === 1, 'Unexpected state change');
    $reused = $api->ability_prepare_bulletin_preview($prepare);
    check(! is_wp_error($reused) && $reused['reused'] && $reused['sha256'] === $preview['sha256'], 'Identical source not reused');
    code($api->ability_prepare_bulletin_preview(array_merge($prepare, array('date' => '2026-12-20'))), 'cbp_pending_work');
    check(get_transient('cbp_preview_42') === $preview && count(glob($root . '/job-*')) === 1, 'Existing preview overwritten or temporary jobs leaked');
    // Direct transport: multi-chunk PDF, retries, malformed chunks, and hash verification.
    $direct = "%PDF-1.7\n" . str_repeat("A", 100000);
    $chunk_size = CBP_Schedule_V38::DIRECT_CHUNK_BYTES;
    $direct_args = array('expected_size' => strlen($direct), 'expected_source_sha256' => hash('sha256', $direct));
    $append = function ($offset, $data) use ($api, $direct_args) {
        return $api->ability_transfer_bulletin_source(array_merge($direct_args, array(
            'operation' => 'append', 'offset' => $offset, 'chunk_base64' => base64_encode($data),
        )));
    };
    $authorized = false;
    code($append(0, substr($direct, 0, $chunk_size)), 'cbp_forbidden');
    $authorized = true;
    code($append($chunk_size, substr($direct, $chunk_size, $chunk_size)), 'cbp_chunk_offset');
    code($append(0, 'bad'), 'cbp_chunk_invalid');
    $first = $append(0, substr($direct, 0, $chunk_size));
    check($first['received_bytes'] === $chunk_size && ! $first['complete'], 'First direct chunk failed');
    $retry = $append(0, substr($direct, 0, $chunk_size));
    check($retry['received_bytes'] === $chunk_size, 'Duplicate chunk appended twice');
    code($append(0, substr_replace(substr($direct, 0, $chunk_size), 'B', 15, 1)), 'cbp_chunk_conflict');
    $prepare_direct = array_merge($direct_args, array('operation' => 'prepare', 'date' => '2026-12-20', 'filename' => 'direct.pdf'));
    code($api->ability_transfer_bulletin_source($prepare_direct), 'cbp_transfer_incomplete');
    for ($offset = $chunk_size; $offset < strlen($direct); $offset += $chunk_size) {
        $final = $append($offset, substr($direct, $offset, $chunk_size));
        check(! is_wp_error($final), 'Direct append failed');
    }
    check($final['complete'] && $final['source_sha256'] === $direct_args['expected_source_sha256'], 'Direct checksum failed');
    code($api->ability_transfer_bulletin_source($prepare_direct), 'cbp_pending_work');
    check(get_transient('cbp_preview_42') === $preview, 'Direct preparation overwrote pending work');
    CBP_Storage::delete_tree($preview['job']);
    delete_transient('cbp_preview_42');
    $prepared = $api->ability_transfer_bulletin_source($prepare_direct);
    check(! is_wp_error($prepared) && $prepared['source_cleanup_complete'], 'Direct preview preparation failed');
    $direct_preview = get_transient('cbp_preview_42');
    check(file_get_contents($direct_preview['path']) === file_get_contents($front) . $direct . file_get_contents($back), 'Direct assembly order mismatch');
    $bad_hash = array('expected_size' => strlen($source), 'expected_source_sha256' => str_repeat('0', 64), 'operation' => 'append', 'offset' => 0, 'chunk_base64' => base64_encode($source));
    code($api->ability_transfer_bulletin_source($bad_hash), 'cbp_source_hash_mismatch');
    check(! glob($root . '/agent-source-42/*.part'), 'Source transfer left a private partial file');
    CBP_Storage::delete_tree($root . '/agent-source-42');
    echo "Agent preview boundary tests passed\n";
} finally {
    foreach (glob($root . '/job-*') ?: array() as $job) { CBP_Storage::delete_tree($job); }
    if (is_dir($root . '/agent-source-42')) { CBP_Storage::delete_tree($root . '/agent-source-42'); }
    foreach (glob($root . '/*') ?: array() as $file) { unlink($file); }
    rmdir($root);
}
