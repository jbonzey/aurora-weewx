<?php
// usa-extremes-refresh.php - the warmest, coldest and wettest place in the USA, for the front page.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.9.0   01-Jan-2027
// Revision history
//   0.9.0  01-Jan-2027  waits 15 minutes after a look at NOAA that brought nothing, whoever opens this page
//   0.8.7  31-Dec-2026  NOAA's list is fetched once a day, not every hour
//   0.8.1  30-Dec-2026  the checks are always finished, also on a web host that stops a page once it has answered
//   0.7.7  30-Dec-2026  the places around it decide; tried on 131 days of 2026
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
const USA_OUT = 10;   // hour in UTC. NOAA's list of yesterday comes out later than this, so before this nobody has to ask
const USA_WAIT = 900;   // seconds to leave NOAA alone after a look that brought nothing
const USA_STATES = ['AL', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'DC', 'FL', 'GA', 'ID', 'IL', 'IN', 'IA', 'KS', 'KY', 'LA', 'ME', 'MD', 'MA', 'MI', 'MN', 'MS', 'MO', 'MT', 'NE', 'NV', 'NH', 'NJ', 'NM',
    'NY', 'NC', 'ND', 'OH', 'OK', 'OR', 'PA', 'RI', 'SC', 'SD', 'TN', 'TX', 'UT', 'VT', 'VA', 'WA', 'WV', 'WI', 'WY', 'PR', 'VI'];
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

// NOAA's list of a day comes out once and does not change after that (seen for all of December 2026), so it is fetched once and kept (0.8.7). After that only the checks go on, with the saved list: every hour
// while something is still open, and every 3 hours when all three places are settled, because daily records can still come in later.
$busy = @fopen($cacheFileDir . 'usa-busy.txt', 'c');                        // two at the same time would ask everything twice
if ($busy && !flock($busy, LOCK_EX | LOCK_NB)) { echo "Another run is still busy.\nSTATUS: SUCCESS\n"; exit; }
$jsonFile = $cacheFileDir . 'usa-extremes.json';
$have = usa_list_day($cacheFile2);                                          // the day of the list that is saved here, or ''
$want = str_replace('-', '', $utcYMD1); $before = str_replace('-', '', $utcYMD2);
$rc = ''; $data = false; $asked = false;
$tryFile = $cacheFileDir . 'usa-try.txt';                                   // its time: the last look that brought nothing. In it: what NOAA answered
$late = is_file($tryFile) ? time() - (int)filemtime($tryFile) : USA_WAIT;
if ($have !== $want && ($have !== $before || (int)gmdate('G') >= USA_OUT)) {
    if ($late >= 0 && $late < USA_WAIT) {                                   // as if it was asked just now, with the same answer
        $asked = true; $rc = trim((string)file_get_contents($tryFile));
        echo "Looked " . intdiv($late, 60) . " minutes ago (RC=$rc). NOAA is asked again 15 minutes after that.\n";
    } else {
        foreach ($have === $before ? [$utcYMD1] : [$utcYMD1, $utcYMD2] as $ymd) {
            $url = gen_url($ymd); $asked = true;
            echo "Fetching: $url\n";
            list($data, $rc) = curl_get_contents($url);
            if ($data !== false && $rc == '200') { break; }
            echo "Not there (RC=$rc).\n";
            $data = false;
        }
        if ($data === false) { @file_put_contents($tryFile, $rc, LOCK_EX); } else { @unlink($tryFile); }
    }
    if ($data !== false) {
        $bytes = file_put_contents($cacheFile2 . '.new', $data, LOCK_EX);   // in one step, so half a list is never kept
        if ($bytes === strlen($data)) { rename($cacheFile2 . '.new', $cacheFile2); }
        echo "SUCCESS: wrote $bytes bytes to $cacheFile2\n";
    }
}
$old = is_file($jsonFile) ? json_decode((string)file_get_contents($jsonFile), true) : null;
$fresh = $data !== false;
$due = $fresh || !is_array($old) || ($old['next'] ?? 0) <= time() || ($old['next'] ?? 0) > time() + 4 * 3600;
if (!$fresh && $due && $have !== '') { $data = (string)file_get_contents($cacheFile2); }

if ($data !== false && $data !== '') {
    echo $fresh ? '' : "The list of $have is saved here, so it is not fetched again.\n";
    echo "STATUS: SUCCESS\n";
    // The checks can take half a minute and the timed job waits only 10 seconds, so it gets its answer first.
    // ?show=1 waits for the checks and prints them. The last ones are always in cache/usa-check.txt
    // The station's own WeeWX waits too: some web hosts stop a page as soon as it has answered, and then the checks were never finished (0.8.1)
    if (empty($_GET['show']) && !str_contains((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'weewx-aurora-website')) { usa_answer(); }
    ob_start();
    $was = is_file($jsonFile) ? (int)filemtime($jsonFile) : 0;
    usa_pick($data, $jsonFile);
    if ($was && $asked && !$fresh && $rc != '404') { @touch($jsonFile, $was); }   // NOAA itself could not be reached: keep the old date, so sudo aurora status tells
    $said = (string)ob_get_clean();
    @file_put_contents($cacheFileDir . 'usa-check.txt', gmdate('Y-m-d H:i:s') . " UTC\n" . $said, LOCK_EX);
    echo $said;
} elseif (!$due) {
    // Nothing to do. The date of the file says that this page still runs; when NOAA can not be reached at all it stays old, and sudo aurora status tells
    if (!$asked || $rc == '404') { @touch($jsonFile); }
    echo "Everything is settled. The next look at the daily records is at " . gmdate('H:i', (int)$old['next']) . " UTC.\n";
    if (!empty($_GET['show'])) { echo "The last checks:\n" . @file_get_contents($cacheFileDir . 'usa-check.txt'); }
    echo "STATUS: SUCCESS\n";
} else {
    echo "FAILED: could not fetch fresh data (RC=$rc). Existing cache file left untouched, so the site keeps showing the last good data.\n";
    // One failed run is normal (a NOAA hiccup). The next run tries again.
    echo "STATUS: FAILED\n";
}

# ---------------------------------------------------------------------
# The day of a saved list, as 20261230. '' = there is none, or it can not be read
function usa_list_day(string $file): string {
    $h = @fopen($file, 'r');
    if (!$h) { return ''; }
    $day = '';
    for ($i = 0; $i < 50 && $day === '' && ($l = fgets($h)) !== false; $i++) {
        $v = explode(',', $l);
        if (count($v) >= 17 && preg_match('/^\d{8}$/', $v[5])) { $day = $v[5]; }
    }
    fclose($h);
    return $day;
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
# Warmest, coldest and wettest place in the USA (the lower 48, Puerto Rico and the Virgin Islands), picked from NOAA's list. Nothing is shown that has not passed a check (broken sensors have
# put -37 in Virginia and 100 in San Juan in this list).
# Each is taken from the top of its own order, going to the next place in line when one fails:
#   warmest, coldest   1. the thermometer has to have moved at least 3 degrees that day
#                      2. the place's own daily record (Regional Climate Centers, ACIS) may not say otherwise
#                      3. two places near it have to be about as cold (18 degrees) or as warm (10 degrees). Some valleys really are colder, up to
#                         40 degrees: then its own daily record can save it, or point 4. If neither does, the next place in line
#                      4. when the Weather Service accepted 20 or more of its readings that day, one has to be within 8 degrees. It leaves
#                         many readings empty, real extremes too, so fewer than that say nothing. No answer does not stop anything
#                      Tried on 131 days of 2026, against the daily records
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
            if (count($v) < 17 || strtoupper($v[4]) !== 'UNITED_STATES' || !in_array($v[3], USA_STATES, true) || $v[0] === '99KLRJ' || stripos($v[2], '_OIL_') !== false) { continue; }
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
        $out = ['date' => $date, 'v' => 3]; $broken = []; $open = !$up;
        foreach (['hi' => ['warmest', 0, ' F'], 'lo' => ['coldest', 0, ' F'], 'rain' => ['most rain', 2, ' in']] as $k => [$word, $dec, $u]) {
            $pick = null; $cut = $k === 'rain' && !$up; $asked = 0; $mute = 0;
            foreach ($cut ? [] : $line[$k] as $t) {
                $lim = $own[$k][$t['id']] ?? null; $say = number_format($t[$k], $dec) . "$u at {$t['where']}";
                if ($k !== 'rain' && $t['hi'] - $t['lo'] < 3) { $broken[$k][$t['where']] = true; echo "USA CHECK: skipped $word $say, its thermometer stood still all day\n"; continue; }
                if ($lim !== null && ($k === 'lo' ? $t[$k] < $lim : $t[$k] > $lim)) { echo "USA CHECK: skipped $word $say, its own daily record says otherwise\n"; continue; }
                if ($k !== 'rain') {
                    $off = usa_alone($t, $k, $near); $key = 'b ' . $k . ' ' . $t['id'] . ' ' . round($t[$k], 2);
                    $by = $off !== null && $off <= ($k === 'lo' ? 18 : 10) ? 'two places near it' : ($off !== null && $off > 40 ? '' : ($lim !== null || isset($seen[$key . ' own']) ? 'its own daily record' : '?'));
                    if ($by === 'its own daily record') { $seen[$key . ' own'] = true; }                     // it stays saved when the records do not answer later that day
                    $a = $by === '' ? null : ($seen[$key] ?? null);
                    if ($by !== '' && $a === null && $asked < 8 && microtime(true) < $stop) { $asked++; $a = usa_ask($t['id'], $day, $stop); if ($a !== null) { $a = $seen[$key] = usa_temp($a, $t[$k], $k); } }
                    if (is_string($a)) { $broken[$k][$t['where']] = true; echo "USA CHECK: skipped $word $say, $a\n"; continue; }
                    if ($by === '' || ($by === '?' && $a !== true)) {
                        $broken[$k][$t['where']] = true; echo "USA CHECK: skipped $word $say, " . ($off === null ? 'no two places near it' : 'the places near it are ' . round($off) . ' degrees ' . ($k === 'lo' ? 'warmer' : 'colder')) . "\n"; continue;
                    }
                    if ($by === '?') { $by = 'many good readings'; } elseif ($a === true) { $by .= ' and many good readings'; }
                    $pick = [round($t[$k], $dec) + 0, $t['where'], 'checked, ' . $by]; break;
                }
                if ($k === 'rain' && $lim === null) { continue; }
                $key = $k . ' ' . $t['id'] . ' ' . round($t[$k], 2);        // what the Weather Service has: true, or why not
                if (!isset($seen[$key])) {
                    if (microtime(true) > $stop || ++$asked > 10) { $cut = true; break; }
                    $a = usa_ask($t['id'], $day, $stop) ?? usa_ask($t['id'], $day, $stop);
                    $a = $a === null ? null : usa_rain($a, $t[$k], $day);
                    if ($a === null) {                                      // the next run asks again; two = the Weather Service is down
                        $cut = true; echo "USA CHECK: no answer about $word $say\n";
                        if (++$mute >= 2) { break; } else { continue; }
                    }
                    $seen[$key] = $a;
                }
                if ($seen[$key] === true) { $pick = [round($t[$k], $dec) + 0, $t['where'], 'checked, daily record and hourly reports']; break; }
                echo "USA CHECK: skipped $word $say, {$seen[$key]}\n";
            }
            if ($pick !== null) { $pick[3] = $date; }
            if ($cut || $pick === null) { $open = true; }
            if (isset($old[$k], $broken[$k][$old[$k][1]])) { unset($old[$k]); }      // the number that is up now came from a broken one
            if (($cut || $pick === null) && isset($old[$k])) { $pick = $old[$k]; echo 'USA CHECK: kept from before (' . $old[$k][3] . '), '; } else { echo 'USA CHECK: '; }
            if ($pick === null) { echo "$word: nothing passed" . ($cut ? ' yet, the next run goes on' : '') . ", the website shows --\n"; continue; }
            $out[$k] = $pick;
            echo "$word " . number_format((float)$pick[0], $dec) . "$u at $pick[1] ($pick[2])\n";
        }
        $out['seen'] = $seen;
        $out['next'] = time() + ($open ? 0 : 3 * 3600 - 600);              // this page is opened once an hour
        file_put_contents($file . '.new', json_encode($out), LOCK_EX);
        rename($file . '.new', $file);
    } catch (\Throwable $e) { echo "USA CHECK: failed, line " . $e->getLine() . "\n"; }
}

# How many degrees colder (or warmer) a place is than the second coldest (or warmest) one near it: within 75 miles, or 150 when there
# are not two so close. The second one, because one of them can be broken too. null = there are not two
function usa_alone(array $t, string $k, array $near): ?float {
    if ($t['at'] === null) { return null; }
    foreach ([75, 150] as $far) {
        $v = [];
        foreach ($near as $x) {
            if ($x['where'] === $t['where'] || ($x['id'] !== '' && $x['id'] === $t['id'])) { continue; }
            if (69.1 * hypot($x['at'][0] - $t['at'][0], ($x['at'][1] - $t['at'][1]) * cos(deg2rad($t['at'][0]))) <= $far) { $v[] = $k === 'lo' ? $x[$k] - $t[$k] : $t[$k] - $x[$k]; }
        }
        if (count($v) > 1) { sort($v); return $v[1]; }
    }
    return null;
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
# true if one of 20 or more readings that the Weather Service accepted comes within 8 degrees, false when there are too few to say anything
function usa_temp(array $obs, float $f, string $k): bool|string {
    $v = [];
    foreach ($obs as $p) { $x = $p['temperature']['value'] ?? null; if (is_numeric($x)) { $v[] = 1.8 * $x + 32; } }
    if (count($v) < 20) { return false; }
    $x = $k === 'lo' ? min($v) : max($v);
    return ($k === 'lo' ? $x - $f : $f - $x) <= 8 ? true : 'the ' . ($k === 'lo' ? 'lowest' : 'highest') . ' of its ' . count($v) . ' good readings was ' . round($x);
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
