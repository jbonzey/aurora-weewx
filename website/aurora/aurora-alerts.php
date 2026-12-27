<?php
// aurora-alerts.php - the newest watches and warnings for the two front pages.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.4.0   27-Dec-2026
// Revision history
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
// The WeeWX computer asks the National Weather Service every 10 minutes and sends the list in headline.json. That is the main list.
// A front page asks this script right after it is shown, and every 2 minutes while it is open:
//   newest saved list 2 minutes old or less: that list is handed over and nobody is asked
//   older: the Weather Service is asked once, the answer is saved in alerts.json, and the next visitors get that
// One visitor at a time may ask, and after a failed try nobody asks for 30 seconds. If there is no answer, the newest saved list is handed over.
// Files are written under another name and then renamed, so nobody ever reads half a file.
//   ?swap=1   the WeeWX computer has uploaded headline.json.new: check it and swap it in, in one step
error_reporting(E_ALL);
@ini_set('display_errors', '0');
ignore_user_abort(true);
require __DIR__ . '/setup.php';
const AL_FRESH = 120;
$S = au_settings(true);
if ($S === null) { al_say(['ok' => false]); }

function al_say(array $a): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Robots-Tag: noindex');
    echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function al_read(string $f): ?array
{
    clearstatcache();
    $d = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
    return is_array($d) ? $d : null;
}
function al_save(string $f, string $txt): bool
{
    $tmp = $f . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $txt) === strlen($txt) && @rename($tmp, $f)) { return true; }
    @unlink($tmp);
    return false;
}
// the newest saved list: ours, or the one from the WeeWX computer
function al_newest(): ?array
{
    $best = null;
    foreach ([['alerts.json', 'checked'], ['headline.json', 'alerts_checked']] as [$f, $k]) {
        $d = al_read(__DIR__ . '/' . $f);
        $t = $d === null || !is_array($d['alerts'] ?? null) ? false : strtotime((string)($d[$k] ?? ''));
        if ($t !== false && $t <= time() + 60 && ($best === null || $t > $best['t'])) { $best = ['t' => $t, 'alerts' => $d['alerts']]; }
    }
    return $best;
}
function al_answer(?array $n): never
{
    if ($n === null) { al_say(['ok' => false]); }
    al_say(['ok' => true, 'checked' => date('c', $n['t']), 'alerts' => $n['alerts']]);
}
function al_ask(): ?array
{
    global $S;
    $c = curl_init(getenv('AW_ALERTS') ?: 'https://api.weather.gov/alerts/active?point=' . round($S['latitude'], 4) . ',' . round($S['longitude'], 4));
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 7, CURLOPT_FOLLOWLOCATION => true, CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => $S['agent'], CURLOPT_HTTPHEADER => ['Accept: application/geo+json']]);
    $d = json_decode((string)curl_exec($c), true);
    if (curl_getinfo($c, CURLINFO_RESPONSE_CODE) !== 200 || !is_array($d) || !is_array($d['features'] ?? null)) { return null; }
    $out = [];
    foreach ($d['features'] as $f) {
        $p = $f['properties'] ?? null;
        if (!is_array($p) || empty($p['event']) || ($p['status'] ?? '') !== 'Actual' || ($p['messageType'] ?? '') === 'Cancel') { continue; }
        $out[] = ['event' => (string)$p['event'], 'text' => (string)(($p['headline'] ?? '') ?: $p['event']), 'ends' => ($p['ends'] ?? null) ?: ($p['expires'] ?? null)];
    }
    $rank = function (array $a): int { foreach (['Warning', 'Watch', 'Advisory'] as $i => $w) { if (str_contains($a['event'], $w)) { return $i; } } return 3; };
    usort($out, fn(array $a, array $b): int => $rank($a) <=> $rank($b));
    return $out;
}

if (isset($_GET['swap'])) {
    $new = __DIR__ . '/headline.json.new'; $d = al_read($new);
    $good = $d !== null && !empty($d['headline']) && is_array($d['cards'] ?? null) && count($d['cards']) === 5;
    al_say(['swapped' => $good && @rename($new, __DIR__ . '/headline.json')]);
}

$n = al_newest();
if ($n !== null && time() - $n['t'] <= AL_FRESH) { al_answer($n); }
$lock = @fopen(__DIR__ . '/alerts.lock', 'c+');
if (!$lock) { al_answer($n); }
$mine = false;
for ($i = 0; $i < 32 && !($mine = flock($lock, LOCK_EX | LOCK_NB)); $i++) { usleep(250000); }   // somebody else is asking: wait for that answer
$n = al_newest();
if (!$mine || ($n !== null && time() - $n['t'] <= AL_FRESH)) { al_answer($n); }
if (time() - (int)stream_get_contents($lock, 20, 0) < 30) { al_answer($n); }                      // the last try was a moment ago
ftruncate($lock, 0); rewind($lock); fwrite($lock, (string)time()); fflush($lock);
$a = al_ask();
if ($a !== null) {
    $n = ['t' => time(), 'alerts' => $a];
    al_save(__DIR__ . '/alerts.json', (string)json_encode(['checked' => date('c', $n['t']), 'alerts' => $a], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
}
flock($lock, LOCK_UN);
al_answer($n);
