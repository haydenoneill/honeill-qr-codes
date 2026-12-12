<?php
/**
 * WP-CLI: wp honeill-qr generate | stats | diagnostics
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Make QR codes, see scan counts and read the plugin's log.
 */
class Honeill_Qr_Codes_CLI
{
    /**
     * Makes a QR code.
     *
     * ## OPTIONS
     *
     * <data>
     * : What the code contains: a web address, or text.
     *
     * [--type=<type>]
     * : url or text.
     * ---
     * default: url
     * ---
     *
     * [--format=<format>]
     * : svg or png.
     * ---
     * default: svg
     * ---
     *
     * [--size=<cm>]
     * : PNG size in centimetres, at 300 dpi.
     * ---
     * default: 5
     * ---
     *
     * [--output=<file>]
     * : Write to this file instead of printing.
     *
     * ## EXAMPLES
     *
     *     wp honeill-qr generate https://example.com --format=png --size=10 --output=menu.png
     *
     * @param array<int,string>    $args
     * @param array<string,string> $assoc
     */
    public function generate($args, $assoc)
    {
        $type = $assoc['type'] ?? 'url';
        if (!in_array($type, array('url', 'text'), true)) {
            WP_CLI::error('Only --type=url or --type=text can be made from the command line. Save other kinds under Tools → Honeill QR Codes.');
        }
        $fields = $type === 'url' ? array('url' => $args[0]) : array('text' => $args[0]);
        try {
            $payload = honeill_qr_codes_payload($type === 'url' ? 'url' : 'text', $fields);
            $check = Honeill_Qr_Codes_Renderer::check($payload, array());
            foreach ($check['warnings'] as $w) {
                WP_CLI::warning($w);
            }
            if ($check['errors']) {
                WP_CLI::error(implode(' ', $check['errors']));
            }
            $out = ($assoc['format'] ?? 'svg') === 'png'
                ? Honeill_Qr_Codes_Renderer::png($payload, array(), Honeill_Qr_Codes_Renderer::print_px((float) ($assoc['size'] ?? 5)))
                : Honeill_Qr_Codes_Renderer::svg($payload, array(), honeill_qr_codes_default_label($type, $fields));
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }
        if (!empty($assoc['output'])) {
            if (file_put_contents($assoc['output'], $out) === false) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a file the CLI user asked for
                WP_CLI::error('Couldn\'t write ' . $assoc['output']);
            }
            WP_CLI::success('Saved ' . $assoc['output']);
            return;
        }
        WP_CLI::line($out);
    }

    /**
     * Shows scan counts for every tracked code, or daily counts for one.
     *
     * ## OPTIONS
     *
     * [<code>]
     * : A code's ID or short link name.
     *
     * [--days=<days>]
     * : Days to show for one code.
     * ---
     * default: 30
     * ---
     *
     * [--format=<format>]
     * : table, csv or json.
     * ---
     * default: table
     * ---
     *
     * @param array<int,string>    $args
     * @param array<string,string> $assoc
     */
    public function stats($args, $assoc)
    {
        $format = $assoc['format'] ?? 'table';
        if (!empty($args[0])) {
            $id = ctype_digit($args[0]) ? (int) $args[0] : honeill_qr_codes_find_slug($args[0]);
            if (!$id || !honeill_qr_codes_code($id)) {
                WP_CLI::error('No QR code with that ID or short link name.');
            }
            $rows = array();
            foreach (honeill_qr_codes_daily($id, max(1, (int) ($assoc['days'] ?? 30))) as $day => $scans) {
                $rows[] = array('day' => $day, 'scans' => $scans);
            }
            WP_CLI\Utils\format_items($format, $rows, array('day', 'scans'));
            return;
        }
        $rows = array();
        foreach (honeill_qr_codes_scan_totals() as $id => $t) {
            $code = honeill_qr_codes_code($id);
            $rows[] = array('id' => $id, 'name' => $code ? $code['title'] : '', 'short_link' => $code ? $code['slug'] : '', 'last_30_days' => $t['last_30'], 'total' => $t['total']);
        }
        WP_CLI\Utils\format_items($format, $rows, array('id', 'name', 'short_link', 'last_30_days', 'total'));
    }

    /**
     * Shows the plugin's recent log entries, or clears them.
     *
     * ## OPTIONS
     *
     * [<action>]
     * : "clear" empties the log.
     *
     * @param array<int,string> $args
     */
    public function diagnostics($args)
    {
        if (($args[0] ?? '') === 'clear') {
            Honeill_Qr_Codes_Logger::clear();
            WP_CLI::success('Log cleared.');
            return;
        }
        WP_CLI::line(Honeill_Qr_Codes_Logger::export());
    }
}

WP_CLI::add_command('honeill-qr', 'Honeill_Qr_Codes_CLI');
