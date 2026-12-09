<?php
/**
 * Pure rules for Parish Alerts. No WordPress I/O or publication side effects.
 * The importer must never interpret ordinary parish messages as alerts.
 */
final class CSC_Alert_Rules {
    const PREFIXES = array(
        'WEATHER ALERT:' => 'weather',
        'CANCELLATION:' => 'cancellation',
        'PARISH ALERT:' => 'parish',
    );

    public static function category($title) {
        if (!is_string($title)) { return null; }
        $title = trim($title);
        foreach (self::PREFIXES as $prefix => $category) {
            if (strpos($title, $prefix) === 0 && trim(substr($title, strlen($prefix))) !== '') {
                return $category;
            }
        }
        return null;
    }

    // Explicit local wall-clock input; reject normalized invalid dates and
    // non-existent or ambiguous DST times rather than guessing an expiration.
    public static function local_timestamp($value, DateTimeZone $zone) {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value)) {
            return null;
        }
        $wall = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('UTC'));
        if (!$wall || $wall->format('Y-m-d\TH:i') !== $value) { return null; }
        $nominal = $wall->getTimestamp();
        $transitions = $zone->getTransitions($nominal - 172800, $nominal + 172800);
        $offsets = array();
        if ($transitions === false) {
            $offsets[] = $zone->getOffset($wall);
        } else {
            foreach ($transitions as $transition) { $offsets[] = $transition['offset']; }
        }
        $matches = array();
        foreach (array_unique($offsets) as $offset) {
            $candidate = $nominal - $offset;
            $local = (new DateTimeImmutable('@' . $candidate))->setTimezone($zone);
            if ($local->format('Y-m-d\TH:i') === $value) { $matches[] = $candidate; }
        }
        return count($matches) === 1 ? $matches[0] : null;
    }

    public static function active($row, $now) {
        if (!is_array($row) || !is_int($now)) { return false; }
        return ($row['status'] ?? null) === 'publish' &&
            in_array($row['category'] ?? null, array_values(self::PREFIXES), true) &&
            is_string($row['title'] ?? null) && trim($row['title']) !== '' &&
            is_string($row['message'] ?? null) && trim($row['message']) !== '' &&
            is_int($row['starts_at'] ?? null) && is_int($row['expires_at'] ?? null) &&
            $row['starts_at'] < $row['expires_at'] &&
            $row['starts_at'] <= $now && $now < $row['expires_at'];
    }

    // Stable duplicate candidate key, not a permanent suppression identifier.
    // Compare within a bounded import window and preserve each source GUID.
    public static function fingerprint($category, $title, $message) {
        $normalize = static function ($value) {
            $value = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $value = preg_replace('/\s+/u', ' ', trim($value));
            return trim((string) $value);
        };
        return hash('sha256', json_encode(array($category, $normalize($title), $normalize($message)),
            JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
