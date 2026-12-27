<?php
/**
 * Draws QR codes. The bundled library only builds the module matrix; the SVG and PNG are drawn here,
 * so shapes, eyes, colours and the logo work the same in both and need no library output classes.
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are plain text, escaped where they're shown (esc_html, or JSON in REST)

use Honeill\QrCodes\Vendor\chillerlan\QRCode\QRCode;
use Honeill\QrCodes\Vendor\chillerlan\QRCode\QROptions;
use Honeill\QrCodes\Vendor\chillerlan\QRCode\Common\EccLevel;
use Honeill\QrCodes\Vendor\chillerlan\QRCode\Data\QRMatrix;

final class Honeill_QR_Renderer
{
    public const DEFAULTS = array(
        'fg' => '#000000',
        'bg' => '#ffffff',
        'gradient' => '',
        'shape' => 'square',
        'eye' => 'square',
        'quiet' => 4,
        'logo' => 0,
        'logo_size' => 20,
        'ecc' => 'M',
    );

    /** Print sizes offered as PNG downloads: label => centimetres, at 300 dpi. */
    public const PRINT_SIZES = array('2 cm' => 2, '5 cm' => 5, '10 cm' => 10);

    /** @param array<string,mixed> $style */
    public static function normalise(array $style): array
    {
        $s = array_merge(self::DEFAULTS, array_intersect_key($style, self::DEFAULTS));
        $s['fg'] = self::colour($s['fg'], self::DEFAULTS['fg']);
        $s['bg'] = self::colour($s['bg'], self::DEFAULTS['bg']);
        $s['gradient'] = $s['gradient'] === '' ? '' : self::colour($s['gradient'], '');
        $s['shape'] = in_array($s['shape'], array('square', 'rounded', 'dots'), true) ? $s['shape'] : 'square';
        $s['eye'] = in_array($s['eye'], array('square', 'rounded'), true) ? $s['eye'] : 'square';
        $s['quiet'] = max(2, min(6, (int) $s['quiet']));
        $s['logo'] = max(0, (int) $s['logo']);
        $s['logo_size'] = max(10, min(25, (int) $s['logo_size']));
        $s['ecc'] = in_array($s['ecc'], array('L', 'M', 'Q', 'H'), true) ? $s['ecc'] : 'M';
        if ($s['logo']) {
            $s['ecc'] = 'H'; // the logo hides modules; only the highest error correction can rebuild them
        }
        return $s;
    }

    /**
     * @throws InvalidArgumentException When the content is too long for a QR code.
     */
    public static function matrix(string $payload, array $style): QRMatrix
    {
        $style = self::normalise($style);
        $options = new QROptions(array(
            'eccLevel' => constant(EccLevel::class . '::' . $style['ecc']),
            'addQuietzone' => false,
        ));
        $qr = new QRCode($options);
        try {
            $qr->addByteSegment($payload);
            $matrix = $qr->getQRMatrix();
        } catch (Throwable $e) {
            throw new InvalidArgumentException(__('There is too much content for one QR code. Shorten it, or use a short link instead.', 'honeill-qr-codes'));
        }
        if ($style['logo']) {
            $matrix->setLogoSpace(self::logo_modules($matrix->getSize(), $style['logo_size']));
        }
        return $matrix;
    }

    /** Logo width in modules: the chosen percentage, with the same parity as the code so it sits centred. */
    public static function logo_modules(int $size, int $percent): int
    {
        $w = (int) round($size * $percent / 100);
        if ($w % 2 !== $size % 2) {
            $w++;
        }
        return max(3, $w);
    }

    /**
     * @param string $label    Accessible name; empty marks the SVG as decorative.
     * @param string $logo_uri A data: URI for the logo, or ''.
     */
    public static function svg(string $payload, array $style, string $label = '', string $logo_uri = ''): string
    {
        $style = self::normalise($style);
        $matrix = self::matrix($payload, $style);
        $size = $matrix->getSize();
        $q = $style['quiet'];
        $n = $size + 2 * $q;
        $fill = $style['fg'];
        $defs = '';
        if ($style['gradient'] !== '') {
            $id = 'honeill-qr-g' . substr(md5($payload . wp_json_encode($style)), 0, 8);
            $defs = '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $style['fg'] . '"/><stop offset="1" stop-color="' . $style['gradient'] . '"/></linearGradient></defs>';
            $fill = 'url(#' . $id . ')';
        }

        $d = '';
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if (!$matrix->check($x, $y) || self::in_eye($x, $y, $size)) {
                    continue;
                }
                $px = $x + $q;
                $py = $y + $q;
                if ($style['shape'] === 'square') {
                    $run = 1;
                    while ($x + $run < $size && $matrix->check($x + $run, $y) && !self::in_eye($x + $run, $y, $size)) {
                        $run++;
                    }
                    $d .= "M{$px} {$py}h{$run}v1h-{$run}z";
                    $x += $run - 1;
                } elseif ($style['shape'] === 'dots') {
                    $d .= 'M' . ($px + 0.05) . ' ' . ($py + 0.5) . 'a.45 .45 0 1 0 .9 0a.45 .45 0 1 0 -.9 0z';
                } else {
                    $d .= self::rounded_rect($px, $py, 1, 1, 0.3);
                }
            }
        }
        foreach (self::eye_origins($size) as $origin) {
            $ex = $origin[0] + $q;
            $ey = $origin[1] + $q;
            $r = $style['eye'] === 'rounded';
            $d .= self::rounded_rect($ex, $ey, 7, 7, $r ? 2 : 0) . self::rounded_rect($ex + 1, $ey + 1, 5, 5, $r ? 1.5 : 0, true) . self::rounded_rect($ex + 2, $ey + 2, 3, 3, $r ? 1 : 0);
        }

        $a11y = $label !== '' ? ' role="img" aria-label="' . esc_attr($label) . '"' : ' aria-hidden="true" focusable="false"';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . $n . '" shape-rendering="' . ($style['shape'] === 'square' && !$style['logo'] ? 'crispEdges' : 'geometricPrecision') . '" class="honeill-qr-svg"' . $a11y . '>';
        $svg .= $defs . '<rect width="' . $n . '" height="' . $n . '" fill="' . $style['bg'] . '"/>';
        $svg .= '<path fill="' . $fill . '" fill-rule="evenodd" d="' . $d . '"/>';
        if ($style['logo'] && $logo_uri !== '') {
            $box = self::logo_modules($size, $style['logo_size']);
            $pad = 0.5;
            $at = ($n - $box) / 2 + $pad;
            $w = $box - 2 * $pad;
            $svg .= '<image href="' . esc_attr($logo_uri) . '" x="' . $at . '" y="' . $at . '" width="' . $w . '" height="' . $w . '" preserveAspectRatio="xMidYMid meet"/>';
        }
        return $svg . '</svg>';
    }

    /**
     * A PNG of the code, drawn with GD.
     *
     * @param int    $px         Width and height in pixels.
     * @param string $logo_bytes The logo as image bytes, or ''.
     */
    public static function png(string $payload, array $style, int $px, string $logo_bytes = ''): string
    {
        if (!function_exists('imagecreatetruecolor')) {
            throw new RuntimeException(__('PNG downloads need the PHP GD extension, which this server does not have. SVG downloads still work.', 'honeill-qr-codes'));
        }
        $style = self::normalise($style);
        $matrix = self::matrix($payload, $style);
        $size = $matrix->getSize();
        $q = $style['quiet'];
        $n = $size + 2 * $q;
        $px = max($n, min(4000, $px));
        $s = $px / $n;

        $img = imagecreatetruecolor($px, $px);
        $bg = self::gd_colour($img, $style['bg']);
        $fg = self::gd_colour($img, $style['fg']);
        imagefilledrectangle($img, 0, 0, $px - 1, $px - 1, $bg);

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if (!$matrix->check($x, $y) || self::in_eye($x, $y, $size)) {
                    continue;
                }
                $x1 = (int) round(($x + $q) * $s);
                $y1 = (int) round(($y + $q) * $s);
                $x2 = (int) round(($x + $q + 1) * $s) - 1;
                $y2 = (int) round(($y + $q + 1) * $s) - 1;
                if ($style['shape'] === 'dots') {
                    $dia = (int) max(1, round($s * 0.9));
                    imagefilledellipse($img, (int) round(($x1 + $x2) / 2), (int) round(($y1 + $y2) / 2), $dia, $dia, $fg);
                } elseif ($style['shape'] === 'rounded') {
                    self::gd_rounded($img, $x1, $y1, $x2, $y2, (int) round($s * 0.3), $fg);
                } else {
                    imagefilledrectangle($img, $x1, $y1, $x2, $y2, $fg);
                }
            }
        }
        foreach (self::eye_origins($size) as $origin) {
            $r = $style['eye'] === 'rounded';
            $box = static function (int $offset, int $w) use ($origin, $q, $s): array {
                return array((int) round(($origin[0] + $q + $offset) * $s), (int) round(($origin[1] + $q + $offset) * $s), (int) round(($origin[0] + $q + $offset + $w) * $s) - 1, (int) round(($origin[1] + $q + $offset + $w) * $s) - 1);
            };
            list($a, $b, $c, $d) = $box(0, 7);
            self::gd_rounded($img, $a, $b, $c, $d, $r ? (int) round($s * 2) : 0, $fg);
            list($a, $b, $c, $d) = $box(1, 5);
            self::gd_rounded($img, $a, $b, $c, $d, $r ? (int) round($s * 1.5) : 0, $bg);
            list($a, $b, $c, $d) = $box(2, 3);
            self::gd_rounded($img, $a, $b, $c, $d, $r ? (int) round($s) : 0, $fg);
        }

        if ($style['gradient'] !== '') {
            self::gd_gradient($img, $style['fg'], $style['gradient'], $fg);
        }

        if ($style['logo'] && $logo_bytes !== '') {
            $logo = @imagecreatefromstring($logo_bytes); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unreadable logo is reported by the check, not as a PHP warning
            if ($logo) {
                $boxw = self::logo_modules($size, $style['logo_size']) - 1;
                $w = (int) round($boxw * $s);
                $lw = imagesx($logo);
                $lh = imagesy($logo);
                $scale = min($w / max(1, $lw), $w / max(1, $lh));
                $dw = (int) round($lw * $scale);
                $dh = (int) round($lh * $scale);
                imagealphablending($img, true);
                imagecopyresampled($img, $logo, (int) round(($px - $dw) / 2), (int) round(($px - $dh) / 2), 0, 0, $dw, $dh, $lw, $lh);
            }
        }

        ob_start();
        imagepng($img, null, 6);
        return (string) ob_get_clean();
    }

    /** Pixel width for a printed size at 300 dpi. */
    public static function print_px(float $cm): int
    {
        return (int) round($cm / 2.54 * 300);
    }

    /** Why the code is hard to scan at the largest download size that is too small for it, or ''. */
    public static function print_warning(string $payload, array $style): string
    {
        $style = self::normalise($style);
        $modules = self::matrix($payload, $style)->getSize() + 2 * $style['quiet'];
        $small = array_filter(self::PRINT_SIZES, static function ($cm) use ($modules) {
            return self::dots_too_small($modules, $cm);
        });
        return $small ? self::too_small((float) max($small)) : '';
    }

    /** Below half a millimetre a dot, a phone struggles. */
    private static function dots_too_small(int $modules, float $cm): bool
    {
        return $cm * 10 / $modules < 0.5;
    }

    private static function too_small(float $cm): string
    {
        /* translators: %s: size in centimetres. */
        return sprintf(__('At %s cm the dots are very small for this much content. Print it bigger, or put less in the code: a link gets shorter when its scans are counted.', 'honeill-qr-codes'), number_format_i18n($cm, 1));
    }

    /**
     * Checks the code will scan. Errors mean it won't (or might not); warnings mean it may struggle.
     *
     * @param float $print_cm The size it will be printed at, if known (for the module-size warning).
     * @return array{errors: string[], warnings: string[]}
     */
    public static function check(string $payload, array $style, string $logo_bytes = '', float $print_cm = 0): array
    {
        $style = self::normalise($style);
        $errors = array();
        $warnings = array();

        try {
            $matrix = self::matrix($payload, $style);
        } catch (InvalidArgumentException $e) {
            return array('errors' => array($e->getMessage()), 'warnings' => array());
        }

        $ratio = self::contrast($style['fg'], $style['bg']);
        if ($style['gradient'] !== '') {
            $ratio = min($ratio, self::contrast($style['gradient'], $style['bg']));
        }
        if (self::luminance($style['fg']) > self::luminance($style['bg'])) {
            $warnings[] = __('The code is lighter than its background. Some scanners can\'t read inverted codes; dark on light is safest.', 'honeill-qr-codes');
        }
        if ($ratio < 3) {
            /* translators: %s: contrast ratio such as 2.1. */
            $errors[] = sprintf(__('The colours are too close (contrast %s:1). Use a darker code or a lighter background; at least 4:1 is recommended.', 'honeill-qr-codes'), number_format_i18n($ratio, 1));
        } elseif ($ratio < 4) {
            /* translators: %s: contrast ratio such as 3.4. */
            $warnings[] = sprintf(__('The colours are quite close (contrast %s:1). It may not scan in poor light; at least 4:1 is recommended.', 'honeill-qr-codes'), number_format_i18n($ratio, 1));
        }
        if ($style['logo'] && $style['logo_size'] > 20) {
            $warnings[] = __('The logo covers a lot of the code. If it won\'t scan, make the logo smaller.', 'honeill-qr-codes');
        }
        if ($print_cm > 0 && self::dots_too_small($matrix->getSize() + 2 * $style['quiet'], $print_cm)) {
            $warnings[] = self::too_small($print_cm);
        }

        if (function_exists('imagecreatetruecolor')) {
            // The test reader only reads dark-on-light, so an inverted code is checked with its colours swapped.
            $test = self::luminance($style['fg']) > self::luminance($style['bg']) ? array_merge($style, array('fg' => $style['bg'], 'bg' => $style['fg'], 'gradient' => '')) : $style;
            $problem = '';
            // At any one size it misses about one good code in a hundred, so what it can't read it sees again, smaller.
            foreach (array(8, 3, 2) as $dot) {
                try {
                    $png = self::png($payload, $test, ($matrix->getSize() + 2 * $style['quiet']) * $dot, $logo_bytes);
                    $problem = (string) (new QRCode())->readFromBlob($png) === $payload ? '' : __('A test scan read something different from what the code should contain. Try fewer style changes or a smaller logo.', 'honeill-qr-codes');
                } catch (Throwable $e) {
                    $problem = __('A test scan couldn\'t read the code. Try more contrast, a smaller logo, or square dots.', 'honeill-qr-codes');
                }
                if ($problem === '') {
                    break;
                }
            }
            if ($problem !== '') {
                $errors[] = $problem;
            }
        }

        return array('errors' => $errors, 'warnings' => $warnings);
    }

    /** WCAG contrast ratio between two #rrggbb colours. */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    public static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $l = array();
        foreach (array(0, 2, 4) as $i) {
            $c = hexdec(substr($hex, $i, 2)) / 255;
            $l[] = $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }
        return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
    }

    private static function colour($value, string $fallback): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';
        if (preg_match('/^#([0-9a-f]{3})$/', $value, $m)) {
            $value = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
        }
        return preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : $fallback;
    }

    private static function in_eye(int $x, int $y, int $size): bool
    {
        return ($x < 7 && $y < 7) || ($x >= $size - 7 && $y < 7) || ($x < 7 && $y >= $size - 7);
    }

    /** @return array<int,array{0:int,1:int}> */
    private static function eye_origins(int $size): array
    {
        return array(array(0, 0), array($size - 7, 0), array(0, $size - 7));
    }

    /** A (rounded) rectangle as path data; $reverse draws it anticlockwise so even-odd fill cuts a hole. */
    private static function rounded_rect(float $x, float $y, float $w, float $h, float $r, bool $reverse = false): string
    {
        if ($r <= 0) {
            return $reverse ? "M{$x} {$y}v{$h}h{$w}v-{$h}z" : "M{$x} {$y}h{$w}v{$h}h-{$w}z";
        }
        $iw = $w - 2 * $r;
        $ih = $h - 2 * $r;
        $sx = $x + $r;
        if ($reverse) {
            return "M{$sx} {$y}a{$r} {$r} 0 0 0 -{$r} {$r}v{$ih}a{$r} {$r} 0 0 0 {$r} {$r}h{$iw}a{$r} {$r} 0 0 0 {$r} -{$r}v-{$ih}a{$r} {$r} 0 0 0 -{$r} -{$r}z";
        }
        return "M{$sx} {$y}h{$iw}a{$r} {$r} 0 0 1 {$r} {$r}v{$ih}a{$r} {$r} 0 0 1 -{$r} {$r}h-{$iw}a{$r} {$r} 0 0 1 -{$r} -{$r}v-{$ih}a{$r} {$r} 0 0 1 {$r} -{$r}z";
    }

    /** @param resource|\GdImage $img */
    private static function gd_colour($img, string $hex): int
    {
        $hex = ltrim($hex, '#');
        return (int) imagecolorallocate($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    /** @param resource|\GdImage $img */
    private static function gd_rounded($img, int $x1, int $y1, int $x2, int $y2, int $r, int $colour): void
    {
        $r = min($r, (int) floor(($x2 - $x1) / 2), (int) floor(($y2 - $y1) / 2));
        if ($r <= 0) {
            imagefilledrectangle($img, $x1, $y1, $x2, $y2, $colour);
            return;
        }
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $colour);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $colour);
        foreach (array(array($x1 + $r, $y1 + $r), array($x2 - $r, $y1 + $r), array($x1 + $r, $y2 - $r), array($x2 - $r, $y2 - $r)) as $c) {
            imagefilledellipse($img, $c[0], $c[1], 2 * $r, 2 * $r, $colour);
        }
    }

    /**
     * Recolours every pixel drawn in $from_index with a top-left to bottom-right gradient.
     * ponytail: per-pixel PHP loop, ~1 s at 4000 px; fine for downloads, cached by the caller.
     *
     * @param resource|\GdImage $img
     */
    private static function gd_gradient($img, string $from, string $to, int $from_index): void
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $a = array_map('hexdec', str_split(ltrim($from, '#'), 2));
        $b = array_map('hexdec', str_split(ltrim($to, '#'), 2));
        $span = max(1, $w + $h - 2);
        $cache = array();
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if (imagecolorat($img, $x, $y) !== $from_index) {
                    continue;
                }
                $t = (int) round(($x + $y) / $span * 255);
                if (!isset($cache[$t])) {
                    $f = $t / 255;
                    $cache[$t] = imagecolorallocate($img, (int) round($a[0] + ($b[0] - $a[0]) * $f), (int) round($a[1] + ($b[1] - $a[1]) * $f), (int) round($a[2] + ($b[2] - $a[2]) * $f));
                }
                imagesetpixel($img, $x, $y, $cache[$t]);
            }
        }
    }
}
