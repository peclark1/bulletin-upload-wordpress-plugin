<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Agent/API facade for Bulletin Publisher parser operations.
 *
 * These abilities expose only pending-review operations. They never approve
 * the generated website information and never publish a bulletin.
 */
final class CBP_Schedule_V38
{
    const ABILITY_CATEGORY = 'church-bulletin-publisher';

    private static $instance;

    public static function instance()
    {
        if (! self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('wp_abilities_api_init', array($this, 'register_abilities'));
        add_action('init', array($this, 'ensure_abilities_registered'), 100);
    }

    public function register_abilities()
    {
        if (! function_exists('wp_register_ability')) {
            return;
        }

        $this->register_ability_compat(
            'church-bulletin-publisher/parser-status',
            array(
                'label' => __('Get Bulletin Publisher parser status', 'church-bulletin-publisher'),
                'description' => __('Returns the installed Bulletin Publisher version, current private preview status, pending review revision, and active extraction pipeline. This is read-only and does not modify or publish anything.', 'church-bulletin-publisher'),
                'category' => self::ABILITY_CATEGORY,
                'execute_callback' => array($this, 'ability_parser_status'),
                'permission_callback' => array($this, 'ability_permission'),
                'output_schema' => array(
                    'type' => 'object',
                    'additionalProperties' => true,
                ),
                'meta' => $this->ability_meta(true, false, true),
            )
        );

        $this->register_ability_compat(
            'church-bulletin-publisher/run-current-preview-extraction',
            array(
                'label' => __('Run Bulletin Publisher extraction on current preview', 'church-bulletin-publisher'),
                'description' => __('Runs the exact same production parser pipeline used by the WordPress review button against the current private bulletin preview. It replaces only the pending parser review and never approves or publishes. The current preview SHA-256 is required. If a review already exists for the same bulletin, its current revision is also required to prevent overwriting newer edits.', 'church-bulletin-publisher'),
                'category' => self::ABILITY_CATEGORY,
                'execute_callback' => array($this, 'ability_run_current_preview_extraction'),
                'permission_callback' => array($this, 'ability_permission'),
                'input_schema' => array(
                    'type' => 'object',
                    'required' => array('expected_preview_sha256'),
                    'properties' => array(
                        'expected_preview_sha256' => array(
                            'type' => 'string',
                            'minLength' => 1,
                            'description' => __('SHA-256 of the current private preview returned by parser-status.', 'church-bulletin-publisher'),
                        ),
                        'expected_review_revision' => array(
                            'type' => 'string',
                            'description' => __('Current pending review revision returned by parser-status or get-review. Required when replacing an existing review for the same bulletin.', 'church-bulletin-publisher'),
                        ),
                    ),
                    'additionalProperties' => false,
                ),
                'output_schema' => array(
                    'type' => 'object',
                    'additionalProperties' => true,
                ),
                'meta' => $this->ability_meta(false, true, true),
            )
        );
        $this->register_source_abilities();
        $this->register_direct_transfer_ability();
    }

    private function register_source_abilities()
    {
        $source = array(
            'source_url' => array('type' => 'string', 'minLength' => 1, 'maxLength' => 8192),
            'expected_size' => array('type' => 'integer', 'minimum' => 5, 'maximum' => 20971520),
        );
        $prepare = array_merge($source, array(
            'date' => array('type' => 'string'),
            'filename' => array('type' => 'string', 'minLength' => 1, 'maxLength' => 255),
            'expected_source_sha256' => array('type' => 'string', 'pattern' => '^[a-f0-9]{64}$'),
        ));
        foreach (array(
            'probe-bulletin-source' => array(
                'label' => 'Probe private bulletin source transfer',
                'description' => 'Fetch an expiring OpenAI attachment download URL to temporary private storage, check its exact size and PDF header, calculate SHA-256, and remove the temporary file. Does not create a preview or review.',
                'callback' => 'ability_probe_bulletin_source',
                'properties' => $source,
            ),
            'prepare-bulletin-preview' => array(
                'label' => 'Prepare a private bulletin preview',
                'description' => 'Fetch one weekly bulletin PDF from an expiring OpenAI attachment URL, verify its probed SHA-256, assemble with the saved front and back covers using the server merger, and create a private preview for the current administrator. Refuses to overwrite pending work. Never approves or publishes.',
                'callback' => 'ability_prepare_bulletin_preview',
                'properties' => $prepare,
            ),
        ) as $slug => $spec) {
            $this->register_ability_compat('church-bulletin-publisher/' . $slug, array(
                'label' => $spec['label'],
                'description' => $spec['description'],
                'category' => self::ABILITY_CATEGORY,
                'execute_callback' => array($this, $spec['callback']),
                'permission_callback' => array($this, 'ability_permission'),
                'input_schema' => array(
                    'type' => 'object',
                    'required' => array_keys($spec['properties']),
                    'properties' => $spec['properties'],
                    'additionalProperties' => false,
                ),
                'output_schema' => array('type' => 'object', 'additionalProperties' => true),
                'meta' => $this->ability_meta(false, false, true),
            ));
        }
    }

    const DIRECT_CHUNK_BYTES = 49152; // 48 KiB raw, 64 KiB Base64.

    private function register_direct_transfer_ability()
    {
        $this->register_ability_compat('church-bulletin-publisher/transfer-bulletin-source', array(
            'label' => 'Transfer bulletin PDF directly into private storage',
            'description' => 'Append original PDF bytes in 48 KiB chunks (64 KiB Base64), verify the completed SHA-256, then prepare a private preview. Append offsets must be sequential; retries with identical bytes are accepted. Prepare never overwrites pending work. Discard removes only the matching unassembled source. Never approves or publishes.',
            'category' => self::ABILITY_CATEGORY,
            'execute_callback' => array($this, 'ability_transfer_bulletin_source'),
            'permission_callback' => array($this, 'ability_permission'),
            'input_schema' => array(
                'type' => 'object',
                'required' => array('operation', 'expected_size', 'expected_source_sha256'),
                'properties' => array(
                    'operation' => array('type' => 'string', 'enum' => array('append', 'prepare', 'discard')),
                    'expected_size' => array('type' => 'integer', 'minimum' => 5, 'maximum' => 20971520),
                    'expected_source_sha256' => array('type' => 'string', 'pattern' => '^[a-f0-9]{64}
    {
        if (! is_string($url) || strlen($url) > 8192 || preg_match('/[\\x00-\\x20\\x7f]/', $url)) {
            return false;
        }
        $parts = wp_parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || ! preg_match('/^sdmntpr[a-z0-9]+\\.oaiusercontent\\.com$/D', $parts['host'] ?? '')
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])
            || ! preg_match('#^/files/[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}/raw$#D', $parts['path'] ?? '')) {
            return false;
        }
        parse_str($parts['query'] ?? '', $query);
        return ($query['sp'] ?? '') === 'r'
            && is_string($query['sig'] ?? null) && $query['sig'] !== ''
            && is_string($query['se'] ?? null) && $query['se'] !== '';
    }

    private function with_private_source($input, callable $callback)
    {
        if (! $this->ability_permission()) {
            return new WP_Error('cbp_forbidden', 'Administrator permission required.');
        }
        $input = is_array($input) ? $input : array();
        $url = $input['source_url'] ?? '';
        $size = $input['expected_size'] ?? 0;
        if (! self::valid_source_url($url) || ! is_int($size) || $size < 5 || $size > 20 * MB_IN_BYTES) {
            return new WP_Error('cbp_source_arguments', 'Use a signed HTTPS attachment download URL and an exact PDF size of at most 20 MiB.');
        }
        $job = CBP_Storage::create_job_directory(get_current_user_id());
        if (is_wp_error($job)) {
            return $job;
        }
        try {
            $file = trailingslashit($job) . 'source.pdf';
            $response = wp_safe_remote_get($url, array(
                'timeout' => 30,
                'redirection' => 0,
                'sslverify' => true,
                'stream' => true,
                'filename' => $file,
                'limit_response_size' => $size + 1,
                'decompress' => false,
                'headers' => array('Accept-Encoding' => 'identity'),
            ));
            // Never echo a signed URL or an HTTP error body in a tool response.
            if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
                return new WP_Error('cbp_source_fetch', 'The attachment could not be fetched. Check URL expiry and server HTTPS access.');
            }
            clearstatcache(true, $file);
            if (! is_file($file) || filesize($file) !== $size || ! CBP_PDF_Merger::is_pdf($file)) {
                return new WP_Error('cbp_source_mismatch', 'The downloaded file did not match the expected PDF size and header.');
            }
            $hash = hash_file('sha256', $file);
            if (! is_string($hash)) {
                return new WP_Error('cbp_source_hash', 'Could not calculate the downloaded PDF checksum.');
            }
            return $callback($file, $hash, $size);
        } finally {
            CBP_Storage::delete_tree($job);
        }
    }

    public function ability_probe_bulletin_source($input)
    {
        return $this->with_private_source($input, function ($file, $hash, $size) {
            return array('source_sha256' => $hash, 'bytes' => $size, 'pdf_header_verified' => true);
        });
    }

    public function ability_prepare_bulletin_preview($input)
    {
        $input = is_array($input) ? $input : array();
        $expected = $input['expected_source_sha256'] ?? '';
        $date = $input['date'] ?? '';
        $filename = $input['filename'] ?? '';
        $parsed_date = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        if (! is_string($expected) || ! preg_match('/^[a-f0-9]{64}$/D', $expected)
            || ! $parsed_date || $parsed_date->format('Y-m-d') !== $date
            || ! is_string($filename) || strlen($filename) > 255
            || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'pdf') {
            return new WP_Error('cbp_prepare_arguments', 'A valid bulletin date, PDF filename and probed SHA-256 are required.');
        }
        return $this->with_private_source($input, function ($file, $hash, $size) use ($expected, $date, $filename) {
            if (! hash_equals($expected, $hash)) {
                return new WP_Error('cbp_source_changed', 'The downloaded PDF changed since the transfer probe.');
            }
            $result = CBP_Plugin::instance()->prepare_agent_preview($date, $file, $filename, $hash);
            if (is_wp_error($result)) {
                return $result;
            }
            $result['source_sha256'] = $hash;
            $result['bytes'] = $size;
            $result['note'] = 'Private preview only. Extraction, human approval and publication are separate steps.';
            return $result;
        });
    }

    public function ensure_abilities_registered()
    {
        if (class_exists('CBP_Schedule_V34')) {
            CBP_Schedule_V34::instance()->ensure_abilities_registered();
        }
        $this->register_abilities();
    }

    private function register_ability_compat($name, array $args)
    {
        if (function_exists('wp_has_ability') && wp_has_ability($name)) {
            return;
        }

        if (function_exists('doing_action')
            && doing_action('wp_abilities_api_init')
            && function_exists('wp_register_ability')) {
            wp_register_ability($name, $args);
            return;
        }

        if (class_exists('WP_Abilities_Registry')) {
            $registry = WP_Abilities_Registry::get_instance();
            if ($registry && ! $registry->is_registered($name)) {
                $registry->register($name, $args);
                return;
            }
        }

        if (! class_exists('WP_Abilities_Registry')
            && function_exists('wp_register_ability')) {
            wp_register_ability($name, $args);
        }
    }

    public function ability_permission()
    {
        return current_user_can('manage_options');
    }

    public function ability_parser_status()
    {
        $preview = get_transient($this->preview_key());
        $review = get_transient($this->review_key());

        $preview_payload = array(
            'available' => false,
            'date' => '',
            'sha256' => '',
            'readable' => false,
        );

        if (is_array($preview)) {
            $path = isset($preview['path']) ? (string) $preview['path'] : '';
            $preview_payload = array(
                'available' => $path !== '' && is_readable($path),
                'date' => sanitize_text_field((string) ($preview['date'] ?? '')),
                'sha256' => $this->preview_sha256($preview),
                'readable' => $path !== '' && is_readable($path),
            );
        }

        $review_payload = array(
            'available' => false,
            'bulletin_date' => '',
            'revision' => '',
            'pipeline_id' => '',
        );
        if (is_array($review) && ! empty($review['weekly'])) {
            $review_payload = array(
                'available' => true,
                'bulletin_date' => (string) ($review['bulletin_date'] ?? ''),
                'revision' => $this->review_revision($review),
                'pipeline_id' => (string) ($review['_pipeline']['id'] ?? ''),
            );
        }

        $merger = class_exists('CBP_PDF_Merger')
            ? CBP_PDF_Merger::diagnostic()
            : new WP_Error('cbp_merger_unavailable', 'PDF merger is not loaded.');
        return array(
            'agent_preview' => array(
                'server_merger_available' => ! is_wp_error($merger),
                'server_merger' => is_wp_error($merger) ? '' : $merger['name'],
                'server_merger_error' => is_wp_error($merger) ? $merger->get_error_code() : '',
                'source_transfer' => 'signed-attachment-https or direct-base64-chunks',
                'direct_chunk_bytes' => self::DIRECT_CHUNK_BYTES,
                'create_only' => true,
            ),
            'plugin_version' => defined('CBP_VERSION') ? (string) CBP_VERSION : '',
            'wordpress_version' => function_exists('get_bloginfo') ? (string) get_bloginfo('version') : '',
            'php_version' => PHP_VERSION,
            'pipeline' => array(
                'id' => 'cbp-production-extraction-v1',
                'shared_browser_and_api_path' => true,
                'legacy_repairs' => 'V6-V33 synchronous',
                'final_normalizer' => class_exists('CBP_Weekly_Normalizer') ? 'CBP_Weekly_Normalizer' : '',
                'legacy_shutdown_hooks_removed_after_run' => true,
            ),
            'preview' => $preview_payload,
            'review' => $review_payload,
            'safety' => array(
                'can_modify_pending_review' => true,
                'can_approve_review' => false,
                'can_publish_bulletin' => false,
            ),
        );
    }

    public function ability_run_current_preview_extraction($input)
    {
        $input = is_array($input) ? $input : array();
        $preview = get_transient($this->preview_key());
        if (! is_array($preview) || empty($preview['path']) || ! is_readable($preview['path'])) {
            return new WP_Error(
                'cbp_preview_missing',
                __('There is no readable private bulletin preview to extract. Create the preview first.', 'church-bulletin-publisher')
            );
        }

        $expected_preview = trim((string) ($input['expected_preview_sha256'] ?? ''));
        $actual_preview = $this->preview_sha256($preview);
        if ($expected_preview === '' || $actual_preview === '' || ! hash_equals($actual_preview, $expected_preview)) {
            return new WP_Error(
                'cbp_stale_preview',
                __('The private bulletin preview changed after it was inspected. Read parser status again before running extraction.', 'church-bulletin-publisher')
            );
        }

        $review = get_transient($this->review_key());
        $preview_date = sanitize_text_field((string) ($preview['date'] ?? ''));
        if (is_array($review)
            && ! empty($review['weekly'])
            && (string) ($review['bulletin_date'] ?? '') === $preview_date) {
            $expected_revision = trim((string) ($input['expected_review_revision'] ?? ''));
            $actual_revision = $this->review_revision($review);
            if ($expected_revision === '' || ! hash_equals($actual_revision, $expected_revision)) {
                return new WP_Error(
                    'cbp_stale_review',
                    __('A pending review already exists for this bulletin. Read parser status or get-review again and provide its current revision before replacing it.', 'church-bulletin-publisher')
                );
            }
        }

        $result = CBP_Schedule_V5::instance()->run_extraction_pipeline('ability');
        if (is_wp_error($result)) {
            return $result;
        }

        $review_payload = CBP_Schedule_V34::instance()->ability_get_review();
        if (is_wp_error($review_payload)) {
            return $review_payload;
        }

        return array(
            'status' => $this->ability_parser_status(),
            'review' => $review_payload,
            'note' => __('Extraction completed into the pending review only. A human must still review and approve before publication.', 'church-bulletin-publisher'),
        );
    }

    private function ability_meta($readonly, $destructive, $idempotent)
    {
        return array(
            'public' => true,
            'show_in_rest' => true,
            'mcp' => array(
                'public' => true,
            ),
            'annotations' => array(
                'readonly' => (bool) $readonly,
                'destructive' => (bool) $destructive,
                'idempotent' => (bool) $idempotent,
            ),
        );
    }

    private function preview_sha256(array $preview)
    {
        $sha = trim((string) ($preview['sha256'] ?? ''));
        if ($sha !== '') {
            return $sha;
        }

        $path = isset($preview['path']) ? (string) $preview['path'] : '';
        if ($path !== '' && is_readable($path)) {
            $calculated = hash_file('sha256', $path);
            return is_string($calculated) ? $calculated : '';
        }

        return '';
    }

    private function review_revision(array $review)
    {
        $relevant = array(
            'bulletin_date' => (string) ($review['bulletin_date'] ?? ''),
            'candidates' => isset($review['candidates']) && is_array($review['candidates']) ? $review['candidates'] : array(),
            'weekly' => isset($review['weekly']) && is_array($review['weekly']) ? $review['weekly'] : array(),
        );
        $json = function_exists('wp_json_encode') ? wp_json_encode($relevant) : json_encode($relevant);
        return hash('sha256', (string) $json);
    }

    private function preview_key()
    {
        return 'cbp_preview_' . get_current_user_id();
    }

    private function review_key()
    {
        return 'cbp_schedule_review_' . get_current_user_id();
    }
}
),
                    'offset' => array('type' => 'integer', 'minimum' => 0, 'maximum' => 20971520),
                    'chunk_base64' => array('type' => 'string', 'maxLength' => 65536),
                    'date' => array('type' => 'string'),
                    'filename' => array('type' => 'string', 'minLength' => 1, 'maxLength' => 255),
                ),
                'additionalProperties' => false,
            ),
            'output_schema' => array('type' => 'object', 'additionalProperties' => true),
            'meta' => $this->ability_meta(false, false, false),
        ));
    }

    public function ability_transfer_bulletin_source($input)
    {
        if (! $this->ability_permission()) {
            return new WP_Error('cbp_forbidden', 'Administrator permission required.');
        }
        $input = is_array($input) ? $input : array();
        $operation = $input['operation'] ?? '';
        $size = $input['expected_size'] ?? 0;
        $sha = $input['expected_source_sha256'] ?? '';
        if (! in_array($operation, array('append', 'prepare', 'discard'), true)
            || ! is_int($size) || $size < 5 || $size > 20 * MB_IN_BYTES
            || ! is_string($sha) || ! preg_match('/^[a-f0-9]{64}$/D', $sha)) {
            return new WP_Error('cbp_transfer_arguments', 'A supported operation, exact size and SHA-256 are required.');
        }
        $offset = $input['offset'] ?? null;
        $bytes = null;
        if ($operation === 'append') {
            $encoded = $input['chunk_base64'] ?? '';
            if (! is_int($offset) || $offset < 0 || $offset >= $size || $offset % self::DIRECT_CHUNK_BYTES !== 0
                || ! is_string($encoded) || strlen($encoded) > 65536) {
                return new WP_Error('cbp_chunk_arguments', 'Use a valid 48 KiB byte offset and Base64 chunk.');
            }
            $bytes = base64_decode($encoded, true);
            if (! is_string($bytes) || base64_encode($bytes) !== $encoded
                || strlen($bytes) !== min(self::DIRECT_CHUNK_BYTES, $size - $offset)
                || ($offset === 0 && substr($bytes, 0, 5) !== '%PDF-')) {
                return new WP_Error('cbp_chunk_invalid', 'The chunk length, encoding or initial PDF header is invalid.');
            }
        }
        $date = $input['date'] ?? '';
        $filename = $input['filename'] ?? '';
        if ($operation === 'prepare') {
            $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
            if (! $parsed || $parsed->format('Y-m-d') !== $date
                || ! is_string($filename) || strlen($filename) > 255
                || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'pdf') {
                return new WP_Error('cbp_prepare_arguments', 'A valid bulletin date and PDF filename are required.');
            }
        }

        $ready = CBP_Storage::ensure_directories();
        if (is_wp_error($ready)) {
            return $ready;
        }
        // One bounded, private transfer slot per administrator. This lock is
        // separate from the pending-preview commit lock and survives retries.
        $slot = trailingslashit(CBP_Storage::private_root()) . 'agent-source-' . absint(get_current_user_id());
        if (! is_dir($slot) && ! @mkdir($slot, 0700) && ! is_dir($slot)) {
            return new WP_Error('cbp_transfer_storage', 'Could not create private transfer storage.');
        }
        $lock = @fopen($slot . '/transfer.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock) { fclose($lock); }
            return new WP_Error('cbp_transfer_busy', 'Another source transfer is in progress.');
        }
        try {
            $file = $slot . '/' . $sha . '-' . $size . '.part';
            // Remove only abandoned transfer files, never pending previews.
            foreach (glob($slot . '/*.part') ?: array() as $old) {
                if (filemtime($old) < time() - 3600) {
                    @unlink($old);
                }
            }
            if ($operation === 'discard') {
                if (is_file($file) && ! @unlink($file)) {
                    return new WP_Error('cbp_transfer_cleanup', 'Could not discard the private transfer.');
                }
                return array('discarded' => true);
            }

            if ($operation === 'append') {
                foreach (glob($slot . '/*.part') ?: array() as $other) {
                    if ($other !== $file) {
                        return new WP_Error('cbp_transfer_exists', 'A different private source is staged. Discard it or let it expire first.');
                    }
                }
                clearstatcache(true, $file);
                $length = is_file($file) ? filesize($file) : 0;
                if ($length === false || $offset > $length || ($offset < $length && $offset + strlen($bytes) > $length)) {
                    return new WP_Error('cbp_chunk_offset', 'Unexpected chunk offset. Resume at the last acknowledged byte count.');
                }
                if ($offset < $length) {
                    $existing = file_get_contents($file, false, null, $offset, strlen($bytes));
                    if ($existing !== $bytes) {
                        return new WP_Error('cbp_chunk_conflict', 'A retry contains different bytes. No source was changed.');
                    }
                } else {
                    $handle = @fopen($file, 'c+b');
                    if (! $handle) {
                        return new WP_Error('cbp_transfer_storage', 'Could not open the private transfer.');
                    }
                    @chmod($file, 0600);
                    try {
                        if (fseek($handle, $length) !== 0 || fwrite($handle, $bytes) !== strlen($bytes) || ! fflush($handle)) {
                            ftruncate($handle, $length);
                            return new WP_Error('cbp_chunk_write', 'Could not store the complete chunk.');
                        }
                    } finally {
                        fclose($handle);
                    }
                    $length += strlen($bytes);
                }
                @touch($file);
                if ($length === $size) {
                    if (! CBP_PDF_Merger::is_pdf($file) || ! hash_equals($sha, (string) hash_file('sha256', $file))) {
                        @unlink($file);
                        return new WP_Error('cbp_source_hash_mismatch', 'The complete transfer did not match the expected PDF SHA-256.');
                    }
                    return array('received_bytes' => $length, 'complete' => true, 'source_sha256' => $sha);
                }
                return array('received_bytes' => $length, 'complete' => false);
            }

            clearstatcache(true, $file);
            if (! is_file($file) || filesize($file) !== $size
                || ! CBP_PDF_Merger::is_pdf($file) || ! hash_equals($sha, (string) hash_file('sha256', $file))) {
                return new WP_Error('cbp_transfer_incomplete', 'The private source is incomplete or does not match the expected hash.');
            }
            $result = CBP_Plugin::instance()->prepare_agent_preview($date, $file, $filename, $sha);
            if (is_wp_error($result)) {
                return $result;
            }
            $result['source_sha256'] = $sha;
            $result['bytes'] = $size;
            $result['source_cleanup_complete'] = @unlink($file);
            $result['note'] = 'Private preview only. Extraction, approval and publication are separate steps.';
            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function valid_source_url($url)
    {
        if (! is_string($url) || strlen($url) > 8192 || preg_match('/[\\x00-\\x20\\x7f]/', $url)) {
            return false;
        }
        $parts = wp_parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || ! preg_match('/^sdmntpr[a-z0-9]+\\.oaiusercontent\\.com$/D', $parts['host'] ?? '')
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])
            || ! preg_match('#^/files/[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}/raw$#D', $parts['path'] ?? '')) {
            return false;
        }
        parse_str($parts['query'] ?? '', $query);
        return ($query['sp'] ?? '') === 'r'
            && is_string($query['sig'] ?? null) && $query['sig'] !== ''
            && is_string($query['se'] ?? null) && $query['se'] !== '';
    }

    private function with_private_source($input, callable $callback)
    {
        if (! $this->ability_permission()) {
            return new WP_Error('cbp_forbidden', 'Administrator permission required.');
        }
        $input = is_array($input) ? $input : array();
        $url = $input['source_url'] ?? '';
        $size = $input['expected_size'] ?? 0;
        if (! self::valid_source_url($url) || ! is_int($size) || $size < 5 || $size > 20 * MB_IN_BYTES) {
            return new WP_Error('cbp_source_arguments', 'Use a signed HTTPS attachment download URL and an exact PDF size of at most 20 MiB.');
        }
        $job = CBP_Storage::create_job_directory(get_current_user_id());
        if (is_wp_error($job)) {
            return $job;
        }
        try {
            $file = trailingslashit($job) . 'source.pdf';
            $response = wp_safe_remote_get($url, array(
                'timeout' => 30,
                'redirection' => 0,
                'sslverify' => true,
                'stream' => true,
                'filename' => $file,
                'limit_response_size' => $size + 1,
                'decompress' => false,
                'headers' => array('Accept-Encoding' => 'identity'),
            ));
            // Never echo a signed URL or an HTTP error body in a tool response.
            if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
                return new WP_Error('cbp_source_fetch', 'The attachment could not be fetched. Check URL expiry and server HTTPS access.');
            }
            clearstatcache(true, $file);
            if (! is_file($file) || filesize($file) !== $size || ! CBP_PDF_Merger::is_pdf($file)) {
                return new WP_Error('cbp_source_mismatch', 'The downloaded file did not match the expected PDF size and header.');
            }
            $hash = hash_file('sha256', $file);
            if (! is_string($hash)) {
                return new WP_Error('cbp_source_hash', 'Could not calculate the downloaded PDF checksum.');
            }
            return $callback($file, $hash, $size);
        } finally {
            CBP_Storage::delete_tree($job);
        }
    }

    public function ability_probe_bulletin_source($input)
    {
        return $this->with_private_source($input, function ($file, $hash, $size) {
            return array('source_sha256' => $hash, 'bytes' => $size, 'pdf_header_verified' => true);
        });
    }

    public function ability_prepare_bulletin_preview($input)
    {
        $input = is_array($input) ? $input : array();
        $expected = $input['expected_source_sha256'] ?? '';
        $date = $input['date'] ?? '';
        $filename = $input['filename'] ?? '';
        $parsed_date = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        if (! is_string($expected) || ! preg_match('/^[a-f0-9]{64}$/D', $expected)
            || ! $parsed_date || $parsed_date->format('Y-m-d') !== $date
            || ! is_string($filename) || strlen($filename) > 255
            || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'pdf') {
            return new WP_Error('cbp_prepare_arguments', 'A valid bulletin date, PDF filename and probed SHA-256 are required.');
        }
        return $this->with_private_source($input, function ($file, $hash, $size) use ($expected, $date, $filename) {
            if (! hash_equals($expected, $hash)) {
                return new WP_Error('cbp_source_changed', 'The downloaded PDF changed since the transfer probe.');
            }
            $result = CBP_Plugin::instance()->prepare_agent_preview($date, $file, $filename, $hash);
            if (is_wp_error($result)) {
                return $result;
            }
            $result['source_sha256'] = $hash;
            $result['bytes'] = $size;
            $result['note'] = 'Private preview only. Extraction, human approval and publication are separate steps.';
            return $result;
        });
    }

    public function ensure_abilities_registered()
    {
        if (class_exists('CBP_Schedule_V34')) {
            CBP_Schedule_V34::instance()->ensure_abilities_registered();
        }
        $this->register_abilities();
    }

    private function register_ability_compat($name, array $args)
    {
        if (function_exists('wp_has_ability') && wp_has_ability($name)) {
            return;
        }

        if (function_exists('doing_action')
            && doing_action('wp_abilities_api_init')
            && function_exists('wp_register_ability')) {
            wp_register_ability($name, $args);
            return;
        }

        if (class_exists('WP_Abilities_Registry')) {
            $registry = WP_Abilities_Registry::get_instance();
            if ($registry && ! $registry->is_registered($name)) {
                $registry->register($name, $args);
                return;
            }
        }

        if (! class_exists('WP_Abilities_Registry')
            && function_exists('wp_register_ability')) {
            wp_register_ability($name, $args);
        }
    }

    public function ability_permission()
    {
        return current_user_can('manage_options');
    }

    public function ability_parser_status()
    {
        $preview = get_transient($this->preview_key());
        $review = get_transient($this->review_key());

        $preview_payload = array(
            'available' => false,
            'date' => '',
            'sha256' => '',
            'readable' => false,
        );

        if (is_array($preview)) {
            $path = isset($preview['path']) ? (string) $preview['path'] : '';
            $preview_payload = array(
                'available' => $path !== '' && is_readable($path),
                'date' => sanitize_text_field((string) ($preview['date'] ?? '')),
                'sha256' => $this->preview_sha256($preview),
                'readable' => $path !== '' && is_readable($path),
            );
        }

        $review_payload = array(
            'available' => false,
            'bulletin_date' => '',
            'revision' => '',
            'pipeline_id' => '',
        );
        if (is_array($review) && ! empty($review['weekly'])) {
            $review_payload = array(
                'available' => true,
                'bulletin_date' => (string) ($review['bulletin_date'] ?? ''),
                'revision' => $this->review_revision($review),
                'pipeline_id' => (string) ($review['_pipeline']['id'] ?? ''),
            );
        }

        $merger = class_exists('CBP_PDF_Merger')
            ? CBP_PDF_Merger::diagnostic()
            : new WP_Error('cbp_merger_unavailable', 'PDF merger is not loaded.');
        return array(
            'agent_preview' => array(
                'server_merger_available' => ! is_wp_error($merger),
                'server_merger' => is_wp_error($merger) ? '' : $merger['name'],
                'server_merger_error' => is_wp_error($merger) ? $merger->get_error_code() : '',
                'source_transfer' => 'signed-attachment-https',
                'create_only' => true,
            ),
            'plugin_version' => defined('CBP_VERSION') ? (string) CBP_VERSION : '',
            'wordpress_version' => function_exists('get_bloginfo') ? (string) get_bloginfo('version') : '',
            'php_version' => PHP_VERSION,
            'pipeline' => array(
                'id' => 'cbp-production-extraction-v1',
                'shared_browser_and_api_path' => true,
                'legacy_repairs' => 'V6-V33 synchronous',
                'final_normalizer' => class_exists('CBP_Weekly_Normalizer') ? 'CBP_Weekly_Normalizer' : '',
                'legacy_shutdown_hooks_removed_after_run' => true,
            ),
            'preview' => $preview_payload,
            'review' => $review_payload,
            'safety' => array(
                'can_modify_pending_review' => true,
                'can_approve_review' => false,
                'can_publish_bulletin' => false,
            ),
        );
    }

    public function ability_run_current_preview_extraction($input)
    {
        $input = is_array($input) ? $input : array();
        $preview = get_transient($this->preview_key());
        if (! is_array($preview) || empty($preview['path']) || ! is_readable($preview['path'])) {
            return new WP_Error(
                'cbp_preview_missing',
                __('There is no readable private bulletin preview to extract. Create the preview first.', 'church-bulletin-publisher')
            );
        }

        $expected_preview = trim((string) ($input['expected_preview_sha256'] ?? ''));
        $actual_preview = $this->preview_sha256($preview);
        if ($expected_preview === '' || $actual_preview === '' || ! hash_equals($actual_preview, $expected_preview)) {
            return new WP_Error(
                'cbp_stale_preview',
                __('The private bulletin preview changed after it was inspected. Read parser status again before running extraction.', 'church-bulletin-publisher')
            );
        }

        $review = get_transient($this->review_key());
        $preview_date = sanitize_text_field((string) ($preview['date'] ?? ''));
        if (is_array($review)
            && ! empty($review['weekly'])
            && (string) ($review['bulletin_date'] ?? '') === $preview_date) {
            $expected_revision = trim((string) ($input['expected_review_revision'] ?? ''));
            $actual_revision = $this->review_revision($review);
            if ($expected_revision === '' || ! hash_equals($actual_revision, $expected_revision)) {
                return new WP_Error(
                    'cbp_stale_review',
                    __('A pending review already exists for this bulletin. Read parser status or get-review again and provide its current revision before replacing it.', 'church-bulletin-publisher')
                );
            }
        }

        $result = CBP_Schedule_V5::instance()->run_extraction_pipeline('ability');
        if (is_wp_error($result)) {
            return $result;
        }

        $review_payload = CBP_Schedule_V34::instance()->ability_get_review();
        if (is_wp_error($review_payload)) {
            return $review_payload;
        }

        return array(
            'status' => $this->ability_parser_status(),
            'review' => $review_payload,
            'note' => __('Extraction completed into the pending review only. A human must still review and approve before publication.', 'church-bulletin-publisher'),
        );
    }

    private function ability_meta($readonly, $destructive, $idempotent)
    {
        return array(
            'public' => true,
            'show_in_rest' => true,
            'mcp' => array(
                'public' => true,
            ),
            'annotations' => array(
                'readonly' => (bool) $readonly,
                'destructive' => (bool) $destructive,
                'idempotent' => (bool) $idempotent,
            ),
        );
    }

    private function preview_sha256(array $preview)
    {
        $sha = trim((string) ($preview['sha256'] ?? ''));
        if ($sha !== '') {
            return $sha;
        }

        $path = isset($preview['path']) ? (string) $preview['path'] : '';
        if ($path !== '' && is_readable($path)) {
            $calculated = hash_file('sha256', $path);
            return is_string($calculated) ? $calculated : '';
        }

        return '';
    }

    private function review_revision(array $review)
    {
        $relevant = array(
            'bulletin_date' => (string) ($review['bulletin_date'] ?? ''),
            'candidates' => isset($review['candidates']) && is_array($review['candidates']) ? $review['candidates'] : array(),
            'weekly' => isset($review['weekly']) && is_array($review['weekly']) ? $review['weekly'] : array(),
        );
        $json = function_exists('wp_json_encode') ? wp_json_encode($relevant) : json_encode($relevant);
        return hash('sha256', (string) $json);
    }

    private function preview_key()
    {
        return 'cbp_preview_' . get_current_user_id();
    }

    private function review_key()
    {
        return 'cbp_schedule_review_' . get_current_user_id();
    }
}
