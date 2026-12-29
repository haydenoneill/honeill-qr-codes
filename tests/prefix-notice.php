<?php
/**
 * The second half of "composer prefix": a line in every library file that the prefix changed, as section 4(b) of the
 * Apache licence asks. Strauss doesn't write one.
 */

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('vendor-prefixed/chillerlan', FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $path = $file->getPathname();
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $code = file_get_contents($path);
    if ($code === file_get_contents(str_replace('vendor-prefixed/', 'vendor/', $path))) {
        continue;
    }
    $noted = preg_replace('/^<\?php\R/', "$0// Changed for HONeill QR Codes: Strauss put the library under the plugin's own prefix. Nothing else differs from the original.\n", $code, 1, $done);
    if (!$done) {
        fwrite(STDERR, "$path doesn't start with <?php on a line of its own, so it got no notice\n");
        exit(1);
    }
    file_put_contents($path, $noted);
}
