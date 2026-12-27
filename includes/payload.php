<?php
/**
 * Content types → the text a QR code holds. Pure functions: no WordPress calls, so tests run without it.
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are plain text, escaped where they're shown (esc_html, or JSON in REST)

final class Honeill_QR_Payload
{
    /** @return array<string,string> Type => label, in the order the editor shows them. */
    public static function types(): array
    {
        return array(
            'page' => __('This page', 'honeill-qr-codes'),
            'url' => __('Link', 'honeill-qr-codes'),
            'text' => __('Text', 'honeill-qr-codes'),
            'wifi' => __('Wi-Fi network', 'honeill-qr-codes'),
            'vcard' => __('Contact card', 'honeill-qr-codes'),
            'email' => __('Email', 'honeill-qr-codes'),
            'phone' => __('Phone call', 'honeill-qr-codes'),
            'sms' => __('Text message', 'honeill-qr-codes'),
            'map' => __('Map location', 'honeill-qr-codes'),
            'event' => __('Calendar event', 'honeill-qr-codes'),
        );
    }

    /**
     * @param array<string,mixed> $f The type's fields.
     * @throws InvalidArgumentException With a message fit to show an editor.
     */
    public static function build(string $type, array $f): string
    {
        $s = static function (string $key) use ($f): string {
            return isset($f[$key]) && is_scalar($f[$key]) ? trim((string) $f[$key]) : '';
        };

        switch ($type) {
            case 'page':
            case 'url':
                return self::url($s('url'));

            case 'text':
                if ($s('text') === '') {
                    throw new InvalidArgumentException(__('Enter the text for the code.', 'honeill-qr-codes'));
                }
                return $s('text');

            case 'wifi':
                if ($s('ssid') === '') {
                    throw new InvalidArgumentException(__('Enter the Wi-Fi network name.', 'honeill-qr-codes'));
                }
                $security = in_array($s('security'), array('WPA', 'WEP', 'nopass'), true) ? $s('security') : 'WPA';
                $out = 'WIFI:T:' . $security . ';S:' . self::wifi_escape($s('ssid')) . ';';
                if ($security !== 'nopass') {
                    if ($s('password') === '') {
                        throw new InvalidArgumentException(__('Enter the Wi-Fi password, or choose "No password".', 'honeill-qr-codes'));
                    }
                    $out .= 'P:' . self::wifi_escape($s('password')) . ';';
                }
                if (!empty($f['hidden'])) {
                    $out .= 'H:true;';
                }
                return $out . ';';

            case 'vcard':
                if ($s('name') === '' && $s('org') === '') {
                    throw new InvalidArgumentException(__('Enter a name or an organisation for the contact card.', 'honeill-qr-codes'));
                }
                $lines = array('BEGIN:VCARD', 'VERSION:3.0');
                $parts = preg_split('/\s+/', $s('name'), 2);
                $first = (string) ($parts[0] ?? '');
                $last = (string) ($parts[1] ?? '');
                $lines[] = 'N:' . self::vcard_escape($last) . ';' . self::vcard_escape($first) . ';;;';
                $lines[] = 'FN:' . self::vcard_escape($s('name') !== '' ? $s('name') : $s('org'));
                $map = array('org' => 'ORG', 'title' => 'TITLE', 'phone' => 'TEL;TYPE=CELL', 'email' => 'EMAIL', 'url' => 'URL', 'address' => 'ADR;TYPE=WORK', 'note' => 'NOTE');
                foreach ($map as $key => $prop) {
                    if ($s($key) === '') {
                        continue;
                    }
                    $value = $key === 'address' ? ';;' . self::vcard_escape($s($key)) . ';;;;' : self::vcard_escape($key === 'phone' ? self::without_zero($s($key)) : $s($key));
                    $lines[] = $prop . ':' . $value;
                }
                $lines[] = 'END:VCARD';
                return implode("\r\n", $lines);

            case 'email':
                if (!filter_var($s('to'), FILTER_VALIDATE_EMAIL)) {
                    throw new InvalidArgumentException(__('Enter a valid email address.', 'honeill-qr-codes'));
                }
                $query = array_filter(array('subject' => $s('subject'), 'body' => $s('body')), 'strlen');
                return 'mailto:' . $s('to') . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');

            case 'phone':
                return 'tel:' . self::number($s('number'));

            case 'sms':
                return 'SMSTO:' . self::number($s('number')) . ':' . $s('message');

            case 'map':
                $lat = $s('lat');
                $lng = $s('lng');
                if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
                    throw new InvalidArgumentException(__('Enter a latitude between -90 and 90 and a longitude between -180 and 180.', 'honeill-qr-codes'));
                }
                $at = self::coord((float) $lat) . ',' . self::coord((float) $lng);
                // Not every iPhone camera opens geo: links, so the default is a web link both phones open in a maps app.
                if ($s('app') === 'geo') {
                    return 'geo:' . $at;
                }
                if ($s('app') === 'apple') {
                    return 'https://maps.apple.com/?' . http_build_query(array('ll' => $at, 'q' => $s('label') !== '' ? $s('label') : $at), '', '&', PHP_QUERY_RFC3986);
                }
                return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($at);

            case 'event':
                if ($s('title') === '') {
                    throw new InvalidArgumentException(__('Enter a title for the event.', 'honeill-qr-codes'));
                }
                $start = self::local_time($s('start'));
                $end = $s('end') !== '' ? self::local_time($s('end')) : false;
                if ($start === false) {
                    throw new InvalidArgumentException(__('Enter when the event starts.', 'honeill-qr-codes'));
                }
                if ($end === false || $end <= $start) {
                    $end = $start + 3600;
                }
                $lines = array('BEGIN:VEVENT', 'SUMMARY:' . self::ical_escape($s('title')), 'DTSTART:' . gmdate('Ymd\THis\Z', $start), 'DTEND:' . gmdate('Ymd\THis\Z', $end));
                if ($s('location') !== '') {
                    $lines[] = 'LOCATION:' . self::ical_escape($s('location'));
                }
                if ($s('description') !== '') {
                    $lines[] = 'DESCRIPTION:' . self::ical_escape($s('description'));
                }
                $lines[] = 'END:VEVENT';
                return implode("\r\n", $lines);
        }

        throw new InvalidArgumentException(__('Unknown content type.', 'honeill-qr-codes'));
    }

    /**
     * What to correct although a code can be made of it: a number that would be dialled wrongly, an event that ends
     * before it starts. Asked while a code is being made; one that exists, and may be printed, keeps working.
     */
    public static function mistake(string $type, array $f): string
    {
        $s = static function (string $key) use ($f): string {
            return isset($f[$key]) && is_scalar($f[$key]) ? trim((string) $f[$key]) : '';
        };
        if (in_array($type, array('phone', 'sms'), true) && !self::is_one_number($s('number'))) {
            return __('Enter one phone number, in digits: no letters, extension or second number.', 'honeill-qr-codes');
        }
        if ($type === 'event' && $s('end') !== '' && self::local_time($s('end')) <= self::local_time($s('start'))) {
            return __('The event has to end after it starts. Check the two dates.', 'honeill-qr-codes');
        }
        return '';
    }

    /** http(s) only: a QR code must never point at javascript:, data: or a local file. */
    public static function url(string $url): string
    {
        $parts = wp_parse_url($url);
        if ($url === '' || !is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), array('http', 'https'), true) || empty($parts['host']) || preg_match('/\s/', $url)) {
            throw new InvalidArgumentException(__('Enter a full web address starting with https:// or http://.', 'honeill-qr-codes'));
        }
        return $url;
    }

    /**
     * Adds UTM parameters to a URL. Parameters already in the URL win; empty values are skipped.
     *
     * @param array<string,string> $utm
     */
    public static function with_utm(string $url, array $utm): string
    {
        $fragment = '';
        if (($hash = strpos($url, '#')) !== false) {
            $fragment = substr($url, $hash);
            $url = substr($url, 0, $hash);
        }
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $existing);
        $add = array();
        foreach (array('utm_source', 'utm_medium', 'utm_campaign', 'utm_content') as $key) {
            if (isset($utm[$key]) && $utm[$key] !== '' && !array_key_exists($key, $existing)) {
                $add[$key] = $utm[$key];
            }
        }
        if (!$add) {
            return $url . $fragment;
        }
        return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($add, '', '&', PHP_QUERY_RFC3986) . $fragment;
    }

    /** The visible caption: what the code contains, never a Wi-Fi password unless asked. */
    public static function caption(string $type, array $f, bool $show_password = false): string
    {
        $s = static function (string $key) use ($f): string {
            return isset($f[$key]) && is_scalar($f[$key]) ? trim((string) $f[$key]) : '';
        };
        switch ($type) {
            case 'page':
            case 'url':
                return $s('url');
            case 'text':
                return $s('text');
            case 'wifi':
                /* translators: %s: Wi-Fi network name. */
                $out = sprintf(__('Wi-Fi: %s', 'honeill-qr-codes'), $s('ssid'));
                if ($show_password && $s('password') !== '') {
                    /* translators: %s: Wi-Fi password. */
                    $out .= ' · ' . sprintf(__('Password: %s', 'honeill-qr-codes'), $s('password'));
                }
                return $out;
            case 'vcard':
                return implode(' · ', array_filter(array($s('name'), $s('org'), $s('phone'), $s('email'))));
            case 'email':
                return $s('to');
            case 'phone':
            case 'sms':
                return $s('number');
            case 'map':
                return $s('label') !== '' ? $s('label') : $s('lat') . ', ' . $s('lng');
            case 'event':
                return implode(' · ', array_filter(array($s('title'), str_replace('T', ' ', $s('start')), $s('location'))));
        }
        return '';
    }

    /** A date and time as typed, in the site's time zone (unless it names its own), as a Unix timestamp. */
    private static function local_time(string $value)
    {
        if ($value === '') {
            return false;
        }
        try {
            $zone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
            return (new DateTimeImmutable($value, $zone))->getTimestamp();
        } catch (Exception $e) {
            return false;
        }
    }

    private static function wifi_escape(string $value): string
    {
        return (string) preg_replace('/([\\\\;,:"])/', '\\\\$1', $value);
    }

    private static function vcard_escape(string $value): string
    {
        return str_replace(array('\\', ',', ';', "\r\n", "\n"), array('\\\\', '\\,', '\\;', '\\n', '\\n'), $value);
    }

    private static function ical_escape(string $value): string
    {
        return self::vcard_escape($value);
    }

    /** "+44 (0)20 …": the 0 in brackets is only for calls without the country code. */
    private static function without_zero(string $value): string
    {
        return (string) preg_replace('/^(\D*(?:\+|00)[^()]*)\(0\) */', '$1', $value);
    }

    /** Digits, and of one number: "030/901820" is an area code and a number, "0191 498 0000/1" is two numbers. */
    private static function is_one_number(string $value): bool
    {
        $bare = (string) preg_replace('/[^\d+\/]/', '', self::without_zero($value));
        return !preg_match('/[\p{L}*#,;＋]/u', $value)
            && strlen((string) preg_replace('/\D/', '', $bare)) <= 17 // the longest there is: 00 and fifteen digits
            && (strpos($bare, '/') === false || preg_match('#^(\+\d{2,8}|0\d{1,5}|00\d{3,9})/[1-9]\d{3,}$#', $bare));
    }

    private static function number(string $value): string
    {
        $number = (string) preg_replace('/[^\d+]/', '', self::without_zero($value));
        if (strlen(ltrim($number, '+')) < 3) {
            throw new InvalidArgumentException(__('Enter a phone number.', 'honeill-qr-codes'));
        }
        return $number;
    }

    private static function coord(float $value): string
    {
        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    }
}
