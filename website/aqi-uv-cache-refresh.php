<?php
// aqi-uv-cache-refresh.php - keeps the UV forecast saved, so no visitor ever waits on another website.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.7.0   29-Dec-2026
// Revision history
//   0.7.0  29-Dec-2026  asks for the UV forecast once a day, each website at its own time; it was once an hour
//   0.4.4  28-Dec-2026  only the UV forecast; the air quality comes from the WeeWX computer now
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
//   UV forecast: Copyright KNMI/ESA; https://www.temis.nl/ - saved as cache/uv-forecast.txt
// The air quality used to be here too, so the name stayed. It comes from the WeeWX computer now (aurora_air.py).
// A timed job opens this address every 5 minutes, but it asks TEMIS only once a day, because their forecast changes once a day. After a failed try it asks
// again an hour later, and the last good copy stays. A new website asks right away. Nobody can make it ask more often: this address is open to everybody.
// One copy runs at a time. A download is checked before it is saved, and saved by renaming, so a page never reads half a file.
// Log: cache/aqi-uv-refresh.log
require __DIR__ . '/aurora/setup.php';
$S = au_settings(true);
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');

@set_time_limit(40);
@chdir(__DIR__);

if ($S === null) { http_response_code(503); echo "The website is not set up yet, or aurora-settings.php has a mistake.\n"; exit; }

$cacheDir = __DIR__ . '/cache/';
$logFile  = $cacheDir . 'aqi-uv-refresh.log';
$lockFile = $cacheDir . 'aqi-uv-refresh.lock';

function auv_log($msg)
{
    global $logFile;
    $line = date('Y-m-d H:i:s') . ' | pid=' . getmypid() . ' | ' . $msg . "\n";
    if (is_file($logFile) && @filesize($logFile) > 204800) {      // keep the log small
        $keep = substr((string)@file_get_contents($logFile), -102400);   // newest half, starting at a whole line
        $nl   = strpos($keep, "\n");
        @file_put_contents($logFile, $nl === false ? '' : substr($keep, $nl + 1), LOCK_EX);
    }
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    echo $line;
}

// download one URL with short time limits; returns array(http code, body incl. headers if asked, curl error, seconds)
function auv_fetch($url, $withHeaders, $userAgent, $accept)
{
    $t = microtime(true);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
    if ($accept !== '') { curl_setopt($ch, CURLOPT_HTTPHEADER, array('Accept: ' . $accept)); }
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, $withHeaders);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    return array($code, is_string($body) ? $body : '', $err, round(microtime(true) - $t, 2));
}

// save text to a file by writing a temp file then renaming it
function auv_save($file, $text)
{
    $tmp = $file . '.tmp' . getmypid();
    if (@file_put_contents($tmp, $text, LOCK_EX) === false || !@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    @touch($file);
    return true;
}

if (!is_dir($cacheDir) || !is_writable($cacheDir)) {
    auv_log('REFRESH FAILED: cache folder missing or not writable (' . $cacheDir . ')');
    exit;
}

$lock = @fopen($lockFile, 'c');
if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
    auv_log('REFRESH SKIPPED: another refresh is still running');
    exit;
}

// ============================== UV forecast ==============================
$lat = round($S['latitude'], 2);
$lon = round($S['longitude'], 2);
$uvUrl   = "https://www.temis.nl/uvradiation/nrt/uvindex.php?lon=$lon&lat=$lat"; 
$uvCache = $cacheDir . 'uv-forecast.txt';
$uvAge   = is_file($uvCache) ? (time() - (int)@filemtime($uvCache)) : -1;
$uvTry   = $cacheDir . 'uv-forecast-try.txt';      // its time: the last try. In it: which place that was for
$uvPlace = $cacheDir . 'uv-forecast-place.txt';    // which place the saved forecast is for
$here    = md5("$lat,$lon");

// the new forecast comes out once a day, about 05:00 UTC. Every website asks for it at a moment of its own between 07:00 and 10:00 UTC (2 to 5 am
// Eastern in winter), always the same one, so that they don't all ask at once
$slot  = 7 * 3600 + crc32($S['address'] . $here) % (3 * 3600);
$since = intdiv(time() - $slot, 86400) * 86400 + $slot;                                       // the newest of those moments that has passed

if (is_file($uvCache) && !is_file($uvPlace)) { auv_save($uvPlace, $here); }                   // saved by a version before 0.7.0
$moved = is_file($uvPlace) && trim((string)@file_get_contents($uvPlace)) !== $here;           // the owner typed in another place
$due   = $uvAge < 0 || $moved || (int)@filemtime($uvCache) < $since;
$soon  = is_file($uvTry) && time() - (int)@filemtime($uvTry) < 3600 && trim((string)@file_get_contents($uvTry)) === $here;      // a try that failed less than an hour ago

if ($due && !$soon) {
    if ($lat == 0 && $lon == 0) {
        auv_log("UV FAILED: no latitude and longitude in aurora-settings.php");
    } elseif (!auv_save($uvTry, $here)) {                                                     // without this note it could ask every few minutes
        auv_log("UV FAILED: the cache folder can't be written to");
    } else {
        list($code, $body, $err, $took) = auv_fetch($uvUrl, true, $S['agent'], 'text/html,text/plain');   // keep the headers: the page code expects them
        // good = HTTP 200 and the forecast table the page code looks for
        $good = $code === 200 && strlen($body) >= 50
                && preg_match('|HTTP/\S+\s+200|', substr($body, 0, 300))
                && preg_match('|<dl><dd>\s*<table|i', $body) === 1;
        if ($good && auv_save($uvCache, $body)) {
            auv_save($uvPlace, $here);
            auv_log("UV OK: " . strlen($body) . " bytes, took {$took}s (previous cache age {$uvAge}s). Next one after " . gmdate('H:i', $slot) . ' UTC');
        } else {
            auv_log("UV FAILED: http=$code err='$err' size=" . strlen($body) . " took={$took}s - previous cache kept (age {$uvAge}s). Next try in an hour");
        }
    }
}

if (!isset($code)) { echo "Nothing due (UV forecast {$uvAge}s old). It is asked for once a day, after " . gmdate('H:i', $slot) . " UTC.\n"; }
