<?php
// aqi-uv-cache-refresh.php - keeps the air quality reading and the UV forecast saved, so no visitor ever waits on another website.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.4.0   27-Dec-2026
// Revision history
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
//   air quality: the feed named in aurora-settings.php (feeds.enviroflash.info), saved as cache/aqi-realtime-cache.xml
//   UV forecast: www.temis.nl, saved as cache/uv-forecast.txt
// A timed job opens this address every 5 minutes. Each run downloads only what is due: air quality about every 14 minutes, UV about
// every 55. A failed download is tried again on the next run and the last good copy stays. ?force=1 downloads both right now.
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

$force = !empty($_GET['force']);

// true when the text holds a real reading, for example "Moderate - 56 AQI - Particle Pollution"
function auv_has_reading($text)
{
    return preg_match('/\b\d+\s+AQI\b/', $text) === 1;
}

// ============================== AQI ==============================
$aqiUrl   = $S['aqi_feed'];                    // blank = no air quality on this website
$aqiCache = $cacheDir . 'aqi-realtime-cache.xml';
$aqiDue   = 840;      // download when the saved copy is at least this many seconds old
$aqiGood  = $cacheDir . 'aqi-last-reading.txt';   // its file time = when a real reading was last downloaded
$aqiKeep  = 10800;    // keep the last real reading at most this many seconds (3 hours)
$aqiAge   = is_file($aqiCache) ? (time() - (int)@filemtime($aqiCache)) : -1;

if ($aqiUrl !== '' && ($force || $aqiAge < 0 || $aqiAge >= $aqiDue)) {
    list($code, $body, $err, $took) = auv_fetch($aqiUrl, false, $S['agent'], '');
    // good = HTTP 200 and a real feed with at least one <item>
    $good = false;
    if ($code === 200 && $body !== '') {
        $prev = libxml_use_internal_errors(true);
        $doc  = new DOMDocument();
        $good = $doc->loadXML($body, LIBXML_NONET) && $doc->getElementsByTagName('item')->length >= 1;
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
    }
    // how old is the last real reading? (-1 = the saved copy has none, so nothing worth keeping)
    $readAge = -1;
    if ($aqiAge >= 0 && auv_has_reading((string)@file_get_contents($aqiCache))) {
        $readAge = is_file($aqiGood) ? (time() - (int)@filemtime($aqiGood)) : $aqiAge;
    }
    if ($good && !auv_has_reading($body) && $readAge >= 0 && $readAge < $aqiKeep) {
        if (!is_file($aqiGood)) { @touch($aqiGood, time() - $readAge); }
        @touch($aqiCache);                                 // next try at the normal time, about 15 minutes from now
        auv_log("AQI NO READING: " . strlen($body) . " bytes, took {$took}s - last good reading kept ({$readAge}s old)");
    } elseif ($good && auv_save($aqiCache, $body)) {
        if (auv_has_reading($body)) { @touch($aqiGood); }
        @unlink($cacheDir . 'aqi-realtime-retry.txt');     // clear the old page-side "failed" marker
        auv_log((auv_has_reading($body) ? "AQI OK: " : "AQI SAVED WITHOUT A READING: ") . strlen($body) . " bytes, took {$took}s (previous cache age {$aqiAge}s)");
    } else {
        auv_log("AQI FAILED: http=$code err='$err' size=" . strlen($body) . " took={$took}s - previous cache kept (age {$aqiAge}s)");
    }
}

// ============================== UV forecast ==============================
$lat = round($S['latitude'], 2);
$lon = round($S['longitude'], 2);
$uvUrl   = "https://www.temis.nl/uvradiation/nrt/uvindex.php?lon=$lon&lat=$lat"; 
$uvCache = $cacheDir . 'uv-forecast.txt';
$uvDue   = 3300;      // about 55 minutes
$uvAge   = is_file($uvCache) ? (time() - (int)@filemtime($uvCache)) : -1;

if ($force || $uvAge < 0 || $uvAge >= $uvDue) {
    if ($lat == 0 && $lon == 0) {
        auv_log("UV FAILED: no latitude and longitude in aurora-settings.php");
    } else {
        list($code, $body, $err, $took) = auv_fetch($uvUrl, true, $S['agent'], 'text/html,text/plain');   // keep the headers: the page code expects them
        // good = HTTP 200 and the forecast table the page code looks for
        $good = $code === 200 && strlen($body) >= 50
                && preg_match('|HTTP/\S+\s+200|', substr($body, 0, 300))
                && preg_match('|<dl><dd>\s*<table|i', $body) === 1;
        if ($good && auv_save($uvCache, $body)) {
            @unlink($cacheDir . 'uv-forecast-retry.txt');
            auv_log("UV OK: " . strlen($body) . " bytes, took {$took}s (previous cache age {$uvAge}s)");
        } else {
            auv_log("UV FAILED: http=$code err='$err' size=" . strlen($body) . " took={$took}s - previous cache kept (age {$uvAge}s)");
        }
    }
}

if (!isset($code)) { echo "Nothing due yet (AQI cache {$aqiAge}s old, UV cache {$uvAge}s old). Add ?force=1 to refresh both now.\n"; }
