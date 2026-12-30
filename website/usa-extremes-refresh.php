<?php
// usa-extremes-refresh.php - the warmest, coldest and wettest place in the USA, for the front page.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.7.6   30-Dec-2026
// Revision history
//   0.7.6  30-Dec-2026  leaves out a broken thermometer that got through: far from every place around it, or standing still all day
//   0.6.0  28-Dec-2026  the old numbers stay up, with their own day, until the new ones have passed their checks
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
// A timed job opens this address once an hour. The pages only read what it leaves in the cache folder, so a slow NOAA
// server can not hold up a visitor. NOAA's file changes once a day, around 13:00 UTC. ?show=1 prints the checks.
require __DIR__ . '/aurora/setup.php';
$S = au_settings(true);
if ($S === null) { http_response_code(503); echo "The website is not set up yet, or aurora-settings.php has a mistake.\n"; exit; }
define('USA_AGENT', $S['agent']);
$cacheFileDir = __DIR__ . '/cache/';
$cacheFile2 = $cacheFileDir . 'usaextremesCache4.txt';

// ---- Which date's data file to fetch -----------------------------------
$utcYMD1 = gmdate('Y-m-d', strtotime('-1 day')); // yesterday (primary)
$utcYMD2 = gmdate('Y-m-d', strtotime('-2 day')); // day before (fallback)

header('Content-Type: text/plain');
ignore_user_abort(true);   // finish even if the timed job stops waiting
@set_time_limit(120);
ob_start();
echo "usa-extremes-refresh.php run at " . gmdate('Y-m-d H:i:s') . " UTC\n";

$url = gen_url($utcYMD1);
echo "Fetching: $url\n";
list($data, $rc) = curl_get_contents($url);

if ($data === false || $rc != '200') {
    echo "Primary fetch failed (RC=$rc). Trying fallback date $utcYMD2...\n";
    $url = gen_url($utcYMD2);
    echo "Fetching: $url\n";
    list($data, $rc) = curl_get_contents($url);
}

if ($data !== false && $rc == '200') {
    $bytes = file_put_contents($cacheFile2, $data);
    echo "SUCCESS: wrote $bytes bytes to $cacheFile2\n";
    echo "STATUS: SUCCESS\n";
    // The checks can take half a minute and the timed job waits only 10 seconds, so it gets its answer first.
    // ?show=1 waits for the checks and prints them (go-live.sh). The last ones are always in cache/usa-check.txt
    if (empty($_GET['show'])) { usa_answer(); }
    ob_start();
    usa_pick($data, $cacheFileDir . 'usa-extremes.json');
    $said = (string)ob_get_clean();
    @file_put_contents($cacheFileDir . 'usa-check.txt', gmdate('Y-m-d H:i:s') . " UTC\n" . $said, LOCK_EX);
    echo $said;
} else {
    echo "FAILED: could not fetch fresh data (RC=$rc). Existing cache file left untouched, so the site keeps showing the last good data.\n";

    // One failed run is normal (a NOAA hiccup). The next run tries again.
    echo "STATUS: FAILED\n";
}

# ---------------------------------------------------------------------
# Send the answer now and go on working
function usa_answer(): void {
    if (!headers_sent()) { header('Connection: close'); header('Content-Length: ' . ob_get_length()); }
    while (ob_get_level() > 0) { ob_end_flush(); }
    flush();
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
    elseif (function_exists('litespeed_finish_request')) { litespeed_finish_request(); }
}

# ---------------------------------------------------------------------
# No visitor is ever waiting on this script, so it's fine to be a little
# more patient here.
function curl_get_contents($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_HEADER, 1);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_USERAGENT, USA_AGENT);
    $data = curl_exec($ch);
    $cinfo = curl_getinfo($ch);
    $RC = $cinfo['http_code'];
    echo "  RC=$RC total_time=" . round($cinfo['total_time'], 3) . "s\n";
    if ($data === false || $RC != '200') {
        echo "  curl error: " . curl_error($ch) . "\n";
    }
    return array($data, $RC);
}

# ---------------------------------------------------------------------
# Warmest, coldest and wettest place in the USA (the lower 48 and Puerto Rico), picked from NOAA's list. Nothing is shown that has not passed a check (broken sensors have
# put -37 in Virginia and 100 in San Juan in this list).
# Each is taken from the top of its own order, going to the next place in line when one fails:
#   warmest, coldest   first of all it may not be 40 degrees colder or 25 degrees warmer than the places around it, and the
#                      thermometer has to have moved at least 3 degrees that day (-38 all day long in Virginia, December 2026)
#   warmest, coldest   the place's own daily record (Regional Climate Centers, ACIS) has to agree within
#                      4 degrees. No daily record: two readings that the Weather Service itself accepted
#                      have to be within 4 degrees of it. It leaves bad readings empty, but some real extremes
#                      too, so two of the airport's own reports within an hour of each other also do, if there are
#                      two accepted readings within 3 hours of them and 15 degrees of it (a broken sensor has none)
#   most rain          the daily record has to be in, and the day, the day before and the day after have
#                      to add up to about as much. Then the place's hourly reports for NOAA's own day
#                      (about 1 am to 1 am Eastern) have to add up to close to the same
# Saved in cache/usa-extremes.json for aurora-data.php. What was looked up is remembered there ("seen"),
# so the later runs of the day hardly ask anything. When the new list comes out, each old number stays until the new one
# has passed. Each has its own day, the 4th thing in it, and the website leaves one out that is more than 2 days old.
function usa_pick(string $data, string $file): void {
    try {
        $stop = microtime(true) + 25;                                       // no more questions to the Weather Service after this
        $all = []; $date = '';
        foreach (explode("\n", $data) as $l) {
            $v = explode(',', $l);
            if (count($v) < 17 || strtoupper($v[4]) !== 'UNITED_STATES' || in_array($v[3], ['AK', 'HI'], true) || $v[0] === '99KLRJ') { continue; }
            if (!preg_match('/^\d{8}$/', $v[5]) || !is_numeric($v[13]) || $v[13] <= 0) { continue; }
            $name = str_replace('/ ', '/', ucwords(str_replace(['_', '/'], [' ', '/ '], strtolower(trim($v[2])))));
            if ($name === '' || $name[0] === '-') { continue; }
            $date = $v[5];
            $ok = is_numeric($v[9]) && is_numeric($v[10]) && $v[9] > -90 && $v[10] > -90 && $v[9] < 70 && $v[9] > $v[10] && $v[9] - $v[10] <= 40;
            $all[] = ['id' => preg_match('/^[A-Z][A-Z0-9]{3}$/', $v[1]) ? $v[1] : '', 'at' => is_numeric($v[6]) && is_numeric($v[7]) ? [(float)$v[6], (float)$v[7]] : null, 'where' => $name . ($v[3] === '' || $v[3][0] === '-' ? '' : ', ' . $v[3]),
                'hi' => $ok ? 1.8 * $v[9] + 32 : null, 'lo' => $ok ? 1.8 * $v[10] + 32 : null, 'rain' => is_numeric($v[12]) && $v[12] > 0 ? round($v[12] / 25.4, 2) : null];
        }
        if (!$all) { echo "USA CHECK: no places in the USA in this list, nothing changed\n"; return; }
        $line = function (string $k, int $n) use ($all): array {
            $a = array_values(array_filter($all, fn($x) => $x[$k] !== null && $x['id'] !== ''));   // no station code = nothing to check it with
            usort($a, fn($x, $y) => $k === 'lo' ? $x[$k] <=> $y[$k] : $y[$k] <=> $x[$k]);
            return array_slice($a, 0, $n);
        };
        $near = [];                                                         // the ones that can be compared with others
        foreach ($all as $x) { if ($x['lo'] !== null && $x['at'] !== null) { $near[] = $x; } }
        $line = ['hi' => $line('hi', 30), 'lo' => $line('lo', 30), 'rain' => $line('rain', 60)];
        $ids = array_values(array_unique(array_column(array_merge(...array_values($line)), 'id')));
        $day = (int)strtotime(substr($date, 0, 4) . '-' . substr($date, 4, 2) . '-' . substr($date, 6, 2) . ' 12:00 UTC');
        $ask = json_encode(['sids' => implode(',', $ids), 'sdate' => gmdate('Y-m-d', $day - 86400), 'edate' => gmdate('Y-m-d', $day + 86400), 'elems' => 'maxt,mint,pcpn', 'meta' => 'sids']);
        $r = null;
        for ($i = 0; $i < 2 && !is_array($r); $i++) {
            $c = curl_init('https://data.rcc-acis.org/MultiStnData');
            curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['params' => $ask]), CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8, CURLOPT_USERAGENT => USA_AGENT]);
            $r = json_decode((string)curl_exec($c), true);
        }
        $up = is_array($r) && !empty($r['data']);
        if (!$up) { echo "USA CHECK: the daily records could not be reached this time\n"; }
        $own = ['hi' => [], 'lo' => [], 'rain' => []];                      // what each place's own record allows
        foreach ($up ? $r['data'] : [] as $s) {
            foreach (['hi', 'lo', 'rain'] as $e => $k) {
                $n = []; $in = false;
                foreach ($s['data'] ?? [] as $i => $d) {                   // "T" is a trace, "M" is missing, an "A" at the end covers several days
                    $x = (string)($d[$e] ?? 'M');
                    if ($x === 'T') { $x = '0'; }
                    if (preg_match('/^-?(\d+\.?\d*|\.\d+)/', $x, $m)) { $n[] = (float)$m[0]; if ($i === 1) { $in = true; } }
                }
                if (!$in) { continue; }                                    // the day itself has to be in, or it can not be judged yet
                $lim = $k === 'hi' ? max($n) + 4 : ($k === 'lo' ? min($n) - 4 : array_sum($n) * 1.15 + 0.10);
                foreach ($s['meta']['sids'] ?? [] as $i) { $own[$k][explode(' ', $i)[0]] = $lim; }
            }
        }
        $old = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        if (!is_array($old) || ($old['v'] ?? 0) !== 3) { $old = []; }       // v 3 = made with these rules
        if (($old['date'] ?? '') > $date) { echo "USA CHECK: this list is older than what is on the website, nothing changed\n"; return; }
        foreach (['hi', 'lo', 'rain'] as $k) { if (isset($old[$k])) { $old[$k][3] ??= $old['date']; } }      // before 0.6.0 there was one date for all
        if (($old['date'] ?? '') !== $date) { unset($old['seen']); }
        $seen = is_array($old['seen'] ?? null) ? $old['seen'] : [];
        $out = ['date' => $date, 'v' => 3]; $broken = [];
        foreach (['hi' => ['warmest', 0, ' F'], 'lo' => ['coldest', 0, ' F'], 'rain' => ['most rain', 2, ' in']] as $k => [$word, $dec, $u]) {
            $pick = null; $cut = $k === 'rain' && !$up; $asked = 0; $mute = 0;
            foreach ($cut ? [] : $line[$k] as $t) {
                $lim = $own[$k][$t['id']] ?? null; $say = number_format($t[$k], $dec) . "$u at {$t['where']}";
                if ($k !== 'rain' && ($no = usa_broken($t, $k, $near)) !== '') { $broken[$k][$t['where']] = true; echo "USA CHECK: skipped $word $say, $no\n"; continue; }
                if ($lim !== null && ($k === 'lo' ? $t[$k] < $lim : $t[$k] > $lim)) { echo "USA CHECK: skipped $word $say, its own daily record says otherwise\n"; continue; }
                if ($k !== 'rain' && $lim !== null) { $pick = [round($t[$k], $dec) + 0, $t['where'], 'checked, daily record']; break; }
                if ($k === 'rain' && $lim === null) { continue; }
                $key = $k . ' ' . $t['id'] . ' ' . round($t[$k], 2);        // what the Weather Service has: true, or why not
                if (!isset($seen[$key])) {
                    if (microtime(true) > $stop || ++$asked > 10) { $cut = true; break; }
                    $a = usa_ask($t['id'], $day, $stop) ?? usa_ask($t['id'], $day, $stop);
                    $a = $a === null ? null : ($k === 'rain' ? usa_rain($a, $t[$k], $day) : usa_temp($a, $t[$k], $t['id'], $day, $stop));
                    if ($a === null) {                                      // the next run asks again; two = the Weather Service is down
                        $cut = true; echo "USA CHECK: no answer about $word $say\n";
                        if (++$mute >= 2) { break; } else { continue; }
                    }
                    $seen[$key] = $a;
                }
                if ($seen[$key] === true) { $pick = [round($t[$k], $dec) + 0, $t['where'], $k === 'rain' ? 'checked, daily record and hourly reports' : 'checked, readings and reports']; break; }
                echo "USA CHECK: skipped $word $say, {$seen[$key]}\n";
            }
            if ($pick !== null) { $pick[3] = $date; }
            if (isset($old[$k], $broken[$k][$old[$k][1]])) { unset($old[$k]); }      // the number that is up now came from a broken one
            if (($cut || $pick === null) && isset($old[$k])) { $pick = $old[$k]; echo 'USA CHECK: kept from before (' . $old[$k][3] . '), '; } else { echo 'USA CHECK: '; }
            if ($pick === null) { echo "$word: nothing passed" . ($cut ? ' yet, the next run goes on' : '') . ", the website shows --\n"; continue; }
            $out[$k] = $pick;
            echo "$word " . number_format((float)$pick[0], $dec) . "$u at $pick[1] ($pick[2])\n";
        }
        $out['seen'] = $seen;
        file_put_contents($file . '.new', json_encode($out), LOCK_EX);
        rename($file . '.new', $file);
    } catch (\Throwable $e) { echo "USA CHECK: failed, line " . $e->getLine() . "\n"; }
}

# Why a place's thermometer can not be right, or '' when it can. It is compared with the ten closest places within 200 miles; the
# second coldest (or warmest) of them counts, because one of those can be broken too. Fewer than three around it: not compared
function usa_broken(array $t, string $k, array $near): string {
    if ($t['hi'] - $t['lo'] < 3) { return 'its thermometer stood still all day'; }
    if ($t['at'] === null) { return ''; }
    $d = [];
    foreach ($near as $x) {
        if ($x['where'] === $t['where'] || ($x['id'] !== '' && $x['id'] === $t['id'])) { continue; }
        $m = 69.1 * hypot($x['at'][0] - $t['at'][0], ($x['at'][1] - $t['at'][1]) * cos(deg2rad($t['at'][0])));
        if ($m <= 200) { $d[] = [$m, $x[$k]]; }
    }
    if (count($d) < 3) { return ''; }
    usort($d, fn($a, $b) => $a[0] <=> $b[0]);
    $v = array_column(array_slice($d, 0, 10), 1); sort($v); if ($k === 'hi') { $v = array_reverse($v); }
    $off = $k === 'lo' ? $v[1] - $t['lo'] : $t['hi'] - $v[1];
    return $off > ($k === 'lo' ? 40 : 25) ? 'the places around it are ' . round($off) . ' degrees ' . ($k === 'lo' ? 'warmer' : 'colder') : '';
}

# One place's own readings from the Weather Service, around NOAA's day. null = no answer
function usa_ask(string $id, int $day, float $stop): ?array {
    $u = 'https://api.weather.gov/stations/' . $id . '/observations?limit=500&start=' . gmdate('Y-m-d\TH:i:s\Z', $day - 10 * 3600) . '&end=' . gmdate('Y-m-d\TH:i:s\Z', min(time(), $day + 22 * 3600));
    $c = curl_init($u);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_ENCODING => '', CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => (int)max(2, min(8, ceil($stop - microtime(true)))),
        CURLOPT_USERAGENT => USA_AGENT, CURLOPT_HTTPHEADER => ['Accept: application/geo+json']]);
    $r = json_decode((string)curl_exec($c), true); $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    if ($code === 404) { return []; }                                       // the Weather Service does not know this place
    if ($code !== 200 || !is_array($r) || !is_array($r['features'] ?? null)) { return null; }
    $o = [];
    foreach ($r['features'] as $f) { $p = $f['properties'] ?? []; $t = strtotime((string)($p['timestamp'] ?? '')); if ($t) { $o[$t] = $p; } }
    ksort($o);
    return $o;
}
# true if two accepted readings are within 4 degrees of it, or two of the airport's own reports that fit in with
# accepted readings. null = the reports could not be read this time
function usa_temp(array $obs, float $f, string $id, int $day, float $stop): bool|string|null {
    $good = []; $raw = [];
    foreach ($obs as $t => $p) {
        $v = $p['temperature']['value'] ?? null; if (is_numeric($v)) { $good[$t] = 1.8 * $v + 32; }
        $v = usa_raw((string)($p['rawMessage'] ?? '')); if ($v !== null) { $raw[$t] = $v; }
    }
    if (!$good) { return 'the Weather Service has no good readings from it'; }
    $near = count(array_filter($good, fn($v) => abs($v - $f) <= 4));
    if ($near >= 2) { return true; }
    $fits = function (array $raw) use ($good, $f): bool {
        $hit = array_keys(array_filter($raw, fn($v) => abs($v - $f) <= 4)); sort($hit);
        for ($i = 1; $i < count($hit); $i++) {
            if ($hit[$i] - $hit[$i - 1] > 4200) { continue; }               // hourly reports can be a few minutes more than an hour apart
            $n = 0;
            foreach ($good as $t => $v) { if ($t >= $hit[$i - 1] - 10800 && $t <= $hit[$i] + 10800 && abs($v - $f) <= 15) { $n++; } }
            if ($n >= 2) { return true; }
        }
        return false;
    };
    if ($fits($raw)) { return true; }
    // the Weather Service leaves out many of the reports themselves, the Aviation Weather Center has them all
    $from = $day - 10 * 3600; $to = $day + 22 * 3600;
    $c = curl_init('https://aviationweather.gov/api/data/metar' . '?format=raw&ids=' . $id . '&hours=' . (int)ceil((time() - $from) / 3600));
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_ENCODING => '', CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => (int)max(2, min(8, ceil($stop - microtime(true)))), CURLOPT_USERAGENT => USA_AGENT]);
    $r = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    if (!is_string($r) || ($code !== 200 && $code !== 204)) { return null; }
    foreach (explode("\n", $r) as $l) {
        if (!preg_match('/\b' . $id . ' (\d\d)(\d\d)(\d\d)Z /', $l, $m) || ($v = usa_raw($l)) === null) { continue; }
        for ($d = $from; $d <= $to + 86400; $d += 86400) {                  // a report has only the day of the month
            if (gmdate('d', $d) !== $m[1]) { continue; }
            $t = (int)strtotime(gmdate('Y-m-d', $d) . " $m[2]:$m[3]:00 UTC");
            if ($t >= $from && $t <= $to) { $raw[$t] = $v; }
        }
    }
    if ($fits($raw)) { return true; }
    $n = count(array_filter($raw, fn($v) => abs($v - $f) <= 4));
    return "$near of its " . count($good) . " good readings and $n of its " . count($raw) . ' own reports are near that';
}
# the temperature in an airport's own report, in F
function usa_raw(string $m): ?float {
    if (preg_match('/ T([01])(\d{3})[01]\d{3}\b/', $m, $x)) { return 1.8 * ($x[1] ? -1 : 1) * $x[2] / 10 + 32; }
    if (preg_match('/ (M?)(\d\d)\/(M?\d\d)?(?= |$)/', explode(' RMK', $m)[0], $x)) { return 1.8 * ($x[1] ? -1 : 1) * $x[2] + 32; }
    return null;
}
# true if the hourly reports add up to about as much. Amounts count up during the hour and start again after the
# regular report near the end of it, so the most in each such hour counts. NOAA's day runs from 06 to 06 UTC;
# an hour or two either way is allowed
function usa_rain(array $obs, float $in, int $day): bool|string {
    $end = [];                                                              // the minute of the regular report
    foreach ($obs as $t => $p) { $m = (int)gmdate('i', $t); if ($m >= 45) { $end[$m] = ($end[$m] ?? 0) + 1; } }
    arsort($end); $end = $end ? array_key_first($end) : 59;
    $h = [];
    foreach ($obs as $t => $p) {
        $b = (int)ceil(($t - $end * 60) / 3600); $v = $p['precipitationLastHour']['value'] ?? null; $x = is_numeric($v) ? $v / 25.4 : 0;
        if (preg_match('/ P(\d{4})\b/', (string)($p['rawMessage'] ?? ''), $m)) { $x = max($x, $m[1] / 100); }
        $h[$b] = max($h[$b] ?? 0, $x);
    }
    $best = null; $full = 0;
    for ($s = 4; $s <= 8; $s++) {
        $from = intdiv($day - 43200, 3600) + $s; $sum = 0; $n = 0;          // the hours that end after $s UTC
        for ($b = $from; $b < $from + 24; $b++) { if (isset($h[$b])) { $n++; $sum += $h[$b]; } }
        $full = max($full, $n);
        if ($n >= 21 && ($best === null || abs($sum - $in) < abs($best - $in))) { $best = $sum; }
    }
    if ($best === null) { return "only $full hours of reports are in"; }
    return abs($best - $in) <= max(0.10, 0.15 * $in) ? true : 'its hourly reports add up to ' . number_format($best, 2) . ' in';
}

# ---------------------------------------------------------------------
function gen_url($date) {
    $urlTemplate = "https://ftp.cpc.ncep.noaa.gov/cadb_v2/daily/%s/%s/daily_summary_%s%s%s_v2.csv";
    list($YY, $MM, $DD) = explode('-', $date);
    return sprintf($urlTemplate, $YY, $MM, $YY, $MM, $DD);
}
