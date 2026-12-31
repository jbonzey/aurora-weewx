<?php
// aurora-snow.php - the snowfall behind every page: the official numbers, what the owner typed in, winters, and the line on the Station page.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.8.3   31-Dec-2026
// Revision history
//   0.8.3  31-Dec-2026  the state of the snow on the ground for the Station page; a week without numbers in winter counts as a problem there
//   0.8.2  30-Dec-2026  the deepest snow on the ground of each winter, only where the owner's own settings ask for it
//   0.8.0  30-Dec-2026  a volunteer's number with its time, a backup station, the snow on the ground; what the owner types in is only for today unless he keeps it
//   0.7.0  29-Dec-2026  an ordinary winter is the average of the last 20, and NOAA's normal only where there are fewer than 10
//   0.6.0  28-Dec-2026  first version
// Two small files, both in this folder:
//   snow.json         from the WeeWX computer (aurora_snow.py): the days with snow at the snow station, the days without a number, the backup's numbers for
//                     those days, what a spotter measured today, and the snow on the ground
//   snow-typed.json   written here by snow-input.php: the days the owner typed in. No update and no upload ever touches it
// With a snow station, a typed number is like a spotter's: only for today, until the station's own number is in. When the owner ticks "Keep my number" it
// stays, and so does every number of an owner who measures himself. Snow never goes into the weather history or the monthly reports.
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

// one day the owner typed in: [inches, when, keep it?, the last day of the storm when this one is only locked at 0], or null. Before 0.8.0 there were
// only the first two, and those stayed
function as_entry(mixed $v): ?array
{
    if (!is_array($v) || !is_numeric($v[0] ?? null) || $v[0] < 0 || $v[0] > AS_MAX) { return null; }
    return [(float)$v[0], (int)($v[1] ?? 0), (bool)($v[2] ?? true), is_string($v[3] ?? null) ? $v[3] : ''];
}
// every day the owner typed in, up to today: ['2026-12-28' => as_entry]
function as_entries(): array
{
    $o = [];
    foreach (as_file('snow-typed.json')['days'] ?? [] as $d => $v) { $v = as_entry($v); if ($v && is_string($d) && preg_match('/^\d{4}-\d\d-\d\d$/', $d) && $d <= as_day()) { $o[$d] = $v; } }
    ksort($o);
    return $o;
}
// the days that stay: ['2026-12-28' => 3.5]
function as_typed(): array { return array_map(fn(array $v): float => $v[0], array_filter(as_entries(), fn(array $v): bool => $v[2])); }
// the owner as his own spotter: his number of today, or of yesterday while the station's is not in. The same form as a spotter's report
function as_mine(): ?array
{
    $D = as_entries();
    foreach ([0, 1] as $b) { $v = $D[as_day($b)] ?? null; if ($v && !$v[2]) { return ['date' => as_day($b), 't' => $v[1], 'in' => $v[0], 'town' => '', 'mine' => true]; } }
    return null;
}

// everything about the snow, or null when this website has none (yet)
function as_all(array $s): ?array
{
    static $A = false;
    if ($A !== false) { return $A; }
    if (!$s['snow']) { return $A = null; }
    $T = as_typed(); $f = as_file('snow.json'); $g = is_array($f['ground'] ?? null) ? $f['ground'] : null;
    if ($s['snow'] === 'hand') {
        $f = ['name' => 'this station', 'morning' => false, 'from' => $T ? (string)array_key_first($T) : as_day(), 'to' => as_day(1), 'normals' => null, 'snow' => [], 'none' => [], 'report' => null, 'today' => 'nothing'];
    } elseif ($f === null || ($f['mode'] ?? '') !== 'auto' || !is_string($f['from'] ?? null) || !is_string($f['to'] ?? null) || !is_array($f['snow'] ?? null)) { return $A = null; }
    $D = [];                                                                // every day: inches, or null = no number
    $none = array_flip(array_filter($f['none'] ?? [], 'is_string'));
    for ($t = (int)strtotime($f['from'] . ' 12:00'); ($d = date('Y-m-d', $t)) <= $f['to']; $t = (int)strtotime('+1 day', $t)) {
        $D[$d] = $s['snow'] === 'hand' || isset($none[$d]) ? null : (float)($f['snow'][$d] ?? 0);
    }
    $own = $D; $B = is_array($f['backup'] ?? null) ? $f['backup'] : []; $back = [];
    foreach (is_array($B['days'] ?? null) ? $B['days'] : [] as $d => $v) { if (is_string($d) && is_numeric($v) && !isset($D[$d]) && $d >= $f['from']) { $D[$d] = $back[$d] = (float)$v; } }
    foreach ($T as $d => $v) { $D[$d] = $v; }
    ksort($D);
    $n = is_array($f['normals'] ?? null) && count($f['normals']) === 12 ? array_map('floatval', $f['normals']) : null;
    $r = is_array($f['report'] ?? null) && is_numeric($f['report']['in'] ?? null) && is_string($f['report']['date'] ?? null) ? $f['report'] : null;
    $m = $s['snow'] === 'auto' ? as_mine() : null;                          // of the spotter's number and the owner's own, the newest one
    if ($m && (!$r || $m['date'] > $r['date'] || $m['date'] === $r['date'] && $m['t'] >= (int)($r['t'] ?? 0))) { $r = $m; }
    $at = [];                                                               // when a volunteer measured, for today and yesterday: minutes after midnight
    foreach ([as_day(), as_day(1)] as $d) { $v = isset($back[$d]) ? ($B['at'][$d] ?? null) : ($f['at'][$d] ?? null); if (is_numeric($v) && !isset($T[$d])) { $at[$d] = (int)$v; } }
    $g = $g && is_numeric($g['in'] ?? null) && is_numeric($g['at'] ?? null) && in_array($g['date'] ?? '', [as_day(), as_day(1)], true) ? $g : null;
    return $A = ['mode' => $s['snow'], 'name' => (string)($f['name'] ?? ''), 'morning' => ($f['morning'] ?? false) === true, 'from' => $f['from'], 'to' => $f['to'], 'today' => (string)($f['today'] ?? 'closest'),
        'normals' => $n, 'days' => $D, 'official' => $own, 'typed' => $T, 'report' => $r,
        'before' => is_numeric($f['before'] ?? null) ? (float)$f['before'] : null, 'coco' => ($f['coco'] ?? false) === true, 'at' => $at, 'back' => $back, 'backup' => (string)($B['name'] ?? ''), 'backcoco' => ($B['coco'] ?? false) === true, 'ground' => $g, 'silent' => is_array($f['silent'] ?? null) && is_string($f['silent'][0] ?? null) ? $f['silent'] : null];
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

// 550 -> 9:10 am
function as_clock(int $m): string { return date('g:i a', mktime(0, $m, 0, 1, 1, 2026)); }
// "yesterday morning"
function as_half(int $m): string { return $m < 720 ? 'morning' : ($m < 1080 ? 'afternoon' : 'evening'); }

// the line on the Station page: [good or wait, words]. null = no snow here. Everybody sees it, so it only says how things are. What to do about a
// station that went quiet is on the owner's own page, snow-input.php
function as_state(array $s): ?array
{
    if (!$s['snow']) { return null; }
    $a = as_all($s);
    if ($s['snow'] === 'hand') { $d = $a && $a['typed'] ? (string)array_key_last($a['typed']) : null; return ['good', $d === null ? 'Measured here' : 'Measured here, last ' . as_ago($d)]; }
    if ($a === null) { return ['wait', 'Waiting for the first numbers']; }
    if ($a['silent']) { $d = date('F j', (int)strtotime($a['silent'][0] . ' 12:00')); return [as_cold() ? 'bad' : 'wait', ($a['silent'][1] ?? false) ? $a['name'] . ' is reporting, but without snow numbers since ' . $d : 'No report from ' . $a['name'] . ' since ' . $d]; }
    $last = null;
    foreach (array_reverse($a['official'], true) as $d => $v) { if ($v !== null) { $last = (string)$d; break; } }
    if ($last === null) { return ['wait', $a['name'] . ', no numbers yet']; }
    return [$last >= as_day(1) ? 'good' : 'wait', $a['name'] . ($last >= as_day(1) ? ', last number ' : ', waiting for the next number. Last one ') . as_ago($last)];
}

// November to March: a week without a number is worth a word at the top of the Station page. Else people may just not write down the days without snow
function as_cold(): bool { return in_array(date('n'), ['11', '12', '1', '2', '3'], true) && in_array(date('n', time() - 604800), ['11', '12', '1', '2', '3'], true); }

// the line about the snow on the ground on the Station page: [good, wait or bad, words]. null = not on this website
function as_ground_state(array $s): ?array
{
    if (!$s['snow'] || !$s['snow_depth']) { return null; }
    $f = as_file('snow-depth.json');
    if (!is_array($f) || !is_array($f['who'] ?? null) || !is_string($f['who'][0] ?? null)) { return ['wait', 'Waiting for NOAA. It fills in by itself']; }
    $last = (string)($f['last'] ?? ''); $asked = (string)($f['asked'] ?? '');
    if (!preg_match('/^\d{4}-\d\d-\d\d$/', $last) || !preg_match('/^\d{4}-\d\d-\d\d$/', $asked)) { return ['wait', $f['who'][0] . ', no numbers yet']; }
    $say = fn(string $d): string => date('F j', (int)strtotime($d . ' 12:00'));
    if (!as_cold()) { return ['good', $f['who'][0] . ', last number ' . as_ago($last)]; }
    if ($asked < as_day(7)) { return ['bad', 'No answer from NOAA since ' . $say($asked)]; }
    if ($last < as_day(7)) { return ['bad', 'No report from ' . $f['who'][0] . ' since ' . $say($last)]; }
    return $last >= as_day(1) ? ['good', $f['who'][0] . ', last number ' . as_ago($last)] : ['wait', $f['who'][0] . ', waiting for the next number. Last one ' . as_ago($last)];
}

// the deepest snow on the ground of each winter, from the WeeWX computer (snow-depth.json). null = off: the owner did not pick anybody in the setup.
// ['who' => [names], 'winters' => [2025 => [inches, day, which station, days without a number]]]
function as_depth(array $s): ?array
{
    $f = $s['snow_depth'] ? as_file('snow-depth.json') : null; $W = [];
    if (!is_array($f['who'] ?? null) || !is_array($f['winters'] ?? null)) { return null; }
    foreach ($f['winters'] as $y => $w) {
        if (is_array($w) && is_numeric($w[0] ?? null) && is_string($w[1] ?? null) && isset($f['who'][(int)($w[2] ?? 0)])) { $W[(int)$y] = [round((float)$w[0], 1), $w[1], (int)($w[2] ?? 0), (int)($w[3] ?? 0)]; }
    }
    return $W ? ['who' => array_map('strval', array_values($f['who'])), 'coco' => array_map('boolval', array_values((array)($f['coco'] ?? []))), 'winters' => $W] : null;
}

// for the scripts: aurora-data.php?p=snow
function as_send(array $s): array
{
    $a = as_all($s);
    if ($a === null) { return ['ok' => false]; }
    $W = as_winters($a); $v = as_average($a);
    return ['ok' => true, 'mode' => $a['mode'], 'name' => $a['name'], 'morning' => $a['morning'], 'from' => (string)array_key_first($a['days']) ?: as_day(), 'to' => (string)array_key_last($a['days']) ?: as_day(),
        'snow' => (object)array_filter($a['days'], fn(?float $x): bool => $x !== null && ($x > 0 || $a['mode'] === 'hand')), 'none' => array_keys(array_filter($a['days'], 'is_null')), 'typed' => array_keys($a['typed']), 'coco' => $a['coco'], 'backed' => array_keys($a['back']), 'backup' => $a['backup'], 'several' => as_several(),
        'whole' => array_keys(array_filter($W, fn(array $w): bool => $w['whole'])), 'miss' => (object)array_filter(array_map(fn(array $w): int => $w['miss'], $W)), 'usual' => as_usual($a), 'average' => $v, 'depth' => as_depth($s)];
}
// days with the snow of a storm of more than one day in one number. They count in every total, but not as the biggest day
function as_several(): array { return array_values(array_unique(array_filter(array_map(fn(array $v): string => $v[2] ? $v[3] : '', as_entries())))); }
