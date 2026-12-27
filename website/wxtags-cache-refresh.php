<?php
// wxtags-cache-refresh.php - keeps a safe copy of WEEWXtags.php in the cache folder.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.4.0   27-Dec-2026
// Revision history
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
// A timed job on the owner's computer opens this address every minute or two. The pages read only the copy, so they never
// catch WEEWXtags.php half uploaded. If the file is missing or not whole, the last good copy stays and the next run tries again.
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

// Prints the result, releases the lock and stops.
function wxrefresh_end(string $text, $lockHandle): never {
    echo $text . "\n";
    if ($lockHandle) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
    exit;
}

// Prevent overlapping runs if one execution is ever slow.
$lockFile = __DIR__ . '/cache/wxtags-cache-refresh.lock';
$lockHandle = fopen($lockFile, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    wxrefresh_end('Another refresh is already running - skipping this cycle.', null);
}

$sourceFile = __DIR__ . '/WEEWXtags.php';
$cacheFile  = __DIR__ . '/cache/wxtags-cache.php';
$tmpFile    = __DIR__ . '/cache/wxtags-cache.php.tmp';

if (!file_exists($sourceFile) || filesize($sourceFile) === 0) {
    wxrefresh_end('Source WEEWXtags.php missing or empty this cycle - leaving existing cache untouched.', $lockHandle);
}

$contents = @file_get_contents($sourceFile);
if ($contents === false || strlen($contents) === 0) {
    wxrefresh_end('Could not read source WEEWXtags.php this cycle - leaving existing cache untouched.', $lockHandle);
}
if (!str_starts_with($contents, '<?php') || !str_contains(substr($contents, -400), 'end of WEEWXtags.php')) {
    wxrefresh_end('WEEWXtags.php is not whole yet (still uploading) - leaving the last good copy untouched.', $lockHandle);
}

// Write to a temp file first, then atomically rename into place, so a page
// never catches the copy half written either.
$written = @file_put_contents($tmpFile, $contents, LOCK_EX);
if ($written === false) {
    wxrefresh_end('Failed to write temp cache file.', $lockHandle);
}

$renamed = @rename($tmpFile, $cacheFile);
if (!$renamed) {
    @unlink($tmpFile);
    wxrefresh_end('Failed to rename temp cache file into place.', $lockHandle);
}

wxrefresh_end('Cache refreshed successfully (' . strlen($contents) . ' bytes).', $lockHandle);
