<?php
// aurora-snow.php - the snowfall behind every page: the official numbers, what the owner typed in, winters, and the line on the Station page.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.7.0   29-Dec-2026
// Revision history
//   0.7.0  29-Dec-2026  an ordinary winter is the average of the last 20, and NOAA's normal only where there are fewer than 10
//   0.6.0  28-Dec-2026  first version
// Two small files, both in this folder:
//   snow.json         from the WeeWX computer (aurora_snow.py): the days with snow at the official station, the days without a number, today's report
//   snow-typed.json   written here by snow-input.php: the days the owner typed in. No update and no upload ever touches it
// A typed number wins. Snow never goes into the weather history or the monthly reports.
// A winter is July to June, as the National Weather Service counts it. Winter 2026 is the one that starts in 2026.
declare(strict_types=1);
const AS_MAX = 80.0;                                                        // inches in a day. More than ever fell in one day in the USA

function as_file(string $f): ?array
{
    $d = is_file(__DIR__ . '/' . $f) ? json_decode((string)@file_get_contents(__DIR__ . '/' . $f), true) : null;
    return is_array($d) ? $d : null;
}
function as_day(int $back = 0): string { return date('Y-m-d', mktime(12, 0, 0, (int)date('n'), (int)date('j') - $back)); }
function as_winter(string $d): int { return (int)substr($d, 0, 4) - ((int)substr($d, 5, 2) < 7 ? 1 : 0); }

// yesterday (Sunday), 2 days ago (Saturday), 18 days ago (December 10). Nobody knows offhand what date it is today
function as_ago(string $d): string
{
    $t = (int)strtotime($d . ' 12:00'); $n = (int)round((strtotime(as_day() . ' 12:00') - $t) / 86400);
    return $n === 0 ? 'today' : (($n === 1 ? 'yesterday' : $n . ' days ago') . ' (' . date($n < 7 ? 'l' : 'F j', $t) . ')');
}

// the days the owner typed in: ['2026-12-28' => 3.5]
function as_typed(): array
{
    $o = [];
    foreach (as_file('snow-typed.json')['days'] ?? [] as $d => $v) {
        $v = is_array($v) ? ($v[0] ?? null) : null;
        if (is_string($d) && preg_match('/^\d{4}-\d\d-\d\d$/', $d) && is_numeric($v) && $v >= 0 && $v <= AS_MAX && $d <= as_day()) { $o[$d] = (float)$v; }
    }
    ksort($o);
    return $o;
}

// everything about the snow, or null when this website has none (yet)
function as_all(array $s): ?array
{
    static $A = false;
    if ($A !== false) { return $A; }
    if (!$s['snow']) { return $A = null; }
    $T = as_typed(); $f = as_file('snow.json');
    if ($s['snow'] === 'hand') {
        $f = ['name' => 'this station', 'morning' => false, 'from' => $T ? (string)array_key_first($T) : as_day(), 'to' => as_day(1), 'normals' => null, 'snow' => [], 'none' => [], 'report' => null, 'today' => 'nothing'];
    } elseif ($f === null || ($f['mode'] ?? '') !== 'auto' || !is_string($f['from'] ?? null) || !is_string($f['to'] ?? null) || !is_array($f['snow'] ?? null)) { return $A = null; }
    $D = [];                                                                // every day: inches, or null = no number
    $none = array_flip(array_filter($f['none'] ?? [], 'is_string'));
    for ($t = (int)strtotime($f['from'] . ' 12:00'); ($d = date('Y-m-d', $t)) <= $f['to']; $t = (int)strtotime('+1 day', $t)) {
        $D[$d] = $s['snow'] === 'hand' || isset($none[$d]) ? null : (float)($f['snow'][$d] ?? 0);
    }
    $own = $D;
    foreach ($T as $d => $v) { $D[$d] = $v; }
    ksort($D);
    $n = is_array($f['normals'] ?? null) && count($f['normals']) === 12 ? array_map('floatval', $f['normals']) : null;
    $r = is_array($f['report'] ?? null) && is_numeric($f['report']['in'] ?? null) && is_string($f['report']['date'] ?? null) ? $f['report'] : null;
    return $A = ['mode' => $s['snow'], 'name' => (string)($f['name'] ?? ''), 'morning' => ($f['morning'] ?? false) === true, 'from' => $f['from'], 'to' => $f['to'], 'today' => (string)($f['today'] ?? 'closest'),
        'normals' => $n, 'days' => $D, 'official' => $own, 'typed' => $T, 'report' => $r];
}

// [2006 => ['sum' => 49.1, 'miss' => 0, 'whole' => true]]. miss = days from November to March without a number. whole = it is over, all of it is on file, and hardly a day is missing
function as_winters(array $a): array
{
    $W = []; $now = as_winter(as_day()); $first = (string)array_key_first($a['days']);
    foreach ($a['days'] as $d => $v) {
        $w = as_winter((string)$d); $W[$w] ??= ['sum' => 0.0, 'miss' => 0, 'whole' => $w < $now && $w . '-11-01' >= $first];
        if ($v !== null) { $W[$w]['sum'] += $v; } elseif (in_array(substr((string)$d, 5, 2), ['11', '12', '01', '02', '03'], true) && $d < as_day()) { $W[$w]['miss']++; }
    }
    foreach ($W as &$x) { $x['sum'] = round($x['sum'], 1); $x['whole'] = $x['whole'] && $x['miss'] <= 5; }
    return $W;
}
// the average of the last 20 winters that are whole: [inches, how many], or null
function as_average(array $a): ?array
{
    $L = array_slice(array_column(array_filter(as_winters($a), fn(array $w): bool => $w['whole']), 'sum'), -20);
    return $L ? [round(array_sum($L) / count($L), 1), count($L)] : null;
}
// what an ordinary winter brings here, the same yardstick on every page: the average of the last 20 winters. A snow station with fewer than 10 whole
// winters on file: NOAA's normal, 1991 to 2020. [inches, is it NOAA's?, how many winters], or null when there is neither
function as_usual(array $a): ?array
{
    $v = as_average($a);
    if ($v && $a['mode'] === 'auto' && $v[1] >= 10) { return [$v[0], false, $v[1]]; }
    return $a['normals'] ? [round(array_sum($a['normals']), 1), true, 0] : null;
}
// the same for one month, 1 to 12, out of the same winters: inches, or null
function as_usual_month(array $a, int $m): ?float
{
    $u = as_usual($a);
    if ($u === null) { return null; }
    if ($u[1]) { return $a['normals'][$m - 1]; }
    $W = array_slice(array_keys(array_filter(as_winters($a), fn(array $w): bool => $w['whole'])), -20); $t = 0.0;
    foreach ($a['days'] as $d => $v) { if ($v !== null && (int)substr((string)$d, 5, 2) === $m && in_array(as_winter((string)$d), $W, true)) { $t += $v; } }
    return round($t / count($W), 1);
}

// this month and this winter so far, and the days with snow in them
function as_totals(array $a): array
{
    $o = ['month' => 0.0, 'winter' => 0.0, 'mdays' => 0, 'wdays' => 0]; $m = date('Y-m'); $w = as_winter(as_day());
    foreach (array_reverse($a['days'], true) as $d => $v) {
        if (as_winter((string)$d) < $w) { break; }
        if ($v === null) { continue; }
        $o['winter'] += $v; $o['wdays'] += $v >= 0.1 ? 1 : 0;
        if (str_starts_with((string)$d, $m)) { $o['month'] += $v; $o['mdays'] += $v >= 0.1 ? 1 : 0; }
    }
    return $o;
}

// the line on the Station page: [good, wait or bad, words]. null = no snow here
function as_state(array $s): ?array
{
    if (!$s['snow']) { return null; }
    $a = as_all($s);
    if ($s['snow'] === 'hand') { $d = $a && $a['typed'] ? (string)array_key_last($a['typed']) : null; return ['good', $d === null ? 'You type it in' : 'Typed in, last ' . as_ago($d)]; }
    if ($a === null) { return ['wait', 'Waiting for the first numbers']; }
    $last = null;
    foreach (array_reverse($a['official'], true) as $d => $v) { if ($v !== null) { $last = (string)$d; break; } }
    if ($last === null) { return ['bad', $a['name'] . ', no numbers']; }
    if ($last >= as_day(1)) { return ['good', $a['name'] . ', last number ' . as_ago($last)]; }
    // a volunteer station may take a week, and may take the summer off
    $late = $last < as_day($a['morning'] ? 8 : 3) && !($a['morning'] && (int)date('n') >= 5 && (int)date('n') <= 11);
    return [$late ? 'bad' : 'wait', $a['name'] . ($late ? ', no new number. Last one ' : ', waiting for the next number. Last one ') . as_ago($last)];
}
// a small red dot on the Station button, on every page
function as_dot(array $s): string { return (as_state($s)[0] ?? '') === 'bad' ? '<i class="sdot" role="img" aria-label="Something needs a look"></i>' : ''; }

// for the scripts: aurora-data.php?p=snow
function as_send(array $s): array
{
    $a = as_all($s);
    if ($a === null) { return ['ok' => false]; }
    $W = as_winters($a); $v = as_average($a);
    return ['ok' => true, 'mode' => $a['mode'], 'name' => $a['name'], 'morning' => $a['morning'], 'from' => (string)array_key_first($a['days']) ?: as_day(), 'to' => (string)array_key_last($a['days']) ?: as_day(),
        'snow' => (object)array_filter($a['days'], fn(?float $x): bool => $x !== null && ($x > 0 || $a['mode'] === 'hand')), 'none' => array_keys(array_filter($a['days'], 'is_null')), 'typed' => array_keys($a['typed']),
        'whole' => array_keys(array_filter($W, fn(array $w): bool => $w['whole'])), 'miss' => (object)array_filter(array_map(fn(array $w): int => $w['miss'], $W)), 'usual' => as_usual($a), 'average' => $v];
}
