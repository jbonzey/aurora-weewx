<?php
// aurora-history.php - what the station's own past says: years on file, averages, records, and the "New station record" alerts. Used by aurora-data.php
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.5.0   28-Dec-2026
// Revision history
//   0.5.0  28-Dec-2026  first version
// The rules, the same for every station:
//   - Records and record alerts come from the station's own readings only: every monthly report on file, also the older ones the owner added.
//   - With 10 years or more of its own readings, averages are the station's own, and its records and the record alerts show.
//   - With less, averages are NOAA's 1991-2020 normals of the closest official station, under NOAA's name, and nothing is called a record.
//   - Rain of the month and the year is only compared when the station has measured since the start of that month or year.
//   - Normal high and low are always NOAA's.
declare(strict_types=1);
const AH_YEARS = 10;

// everything the reports know, up to yesterday. Days are [day, high, mean, low, rain, wind, gust, ...]
function ah_past(): array
{
    static $P = null;
    if ($P !== null) { return $P; }
    $days = ['temp' => 0, 'rain' => 0, 'gust' => 0]; $best = []; $wet1 = null;       // $wet1 = the first day with a rain reading
    $today = date('Y-m-d');
    // $best[kind][where] = [value, date]. where: 'all', '12' = that month, '12-28' = that date. The first day that reached a number keeps the record
    $try = function (string $kind, string $where, float $v, string $d, bool $low) use (&$best): void {
        $b = $best[$kind][$where] ?? null;
        if ($b === null || ($low ? $v < $b[0] : $v > $b[0])) { $best[$kind][$where] = [$v, $d]; }
    };
    $seen = []; $rain = []; $mean = [];
    $alm = aw_almanac();
    foreach ($alm['months'] ?? [] as $ym => $L) {
        $mm = substr((string)$ym, 5, 2); $yy = substr((string)$ym, 0, 4); $wet = []; $avg = [];
        foreach ($L as $d) {
            $on = $ym . '-' . sprintf('%02d', $d[0]);
            if ($on >= $today) { continue; }
            $md = substr($on, 5);
            if ($d[1] !== null && $d[3] !== null) {
                $days['temp']++; $seen['temp'][$mm][$yy] = $seen['temp'][$md][$yy] = 1;
                foreach (['all', $mm, $md] as $w) { $try('hi', $w, $d[1], $on, false); $try('lo', $w, $d[3], $on, true); }
            }
            if ($d[2] !== null) { $avg[] = $d[2]; }
            if ($d[4] !== null) { $days['rain']++; if ($wet1 === null || $on < $wet1) { $wet1 = $on; } $seen['rain'][$mm][$yy] = 1; $wet[$d[0]] = $d[4]; foreach (['all', $mm] as $w) { $try('rain', $w, $d[4], $on, false); } }
            if ($d[6] !== null) { $days['gust']++; $seen['gust'][$mm][$yy] = 1; foreach (['all', $mm] as $w) { $try('gust', $w, $d[6], $on, false); } }
        }
        // for the averages only months that are over, with at most 3 days missing
        if ($ym < date('Y-m')) {
            $full = (int)date('t', (int)strtotime($ym . '-01 12:00')) - 3;
            if (count($wet) >= $full) { $rain[(int)$mm][$ym] = [$alm['rain'][$ym] ?? array_sum($wet), $wet]; }
            if (count($avg) >= $full) { $mean[(int)$mm][] = array_sum($avg) / count($avg); }
        }
    }
    return $P = ['years' => array_map(fn(int $n): int => intdiv($n, 365), $days), 'best' => $best, 'seen' => array_map(fn(array $k): array => array_map('count', $k), $seen), 'rain' => $rain, 'mean' => $mean, 'wet1' => $wet1];
}
function ah_own(string $kind): bool { return ah_past()['years'][$kind] >= AH_YEARS; }

// has the rain been measured since this day ('2026-01-01')? If not, the total of that month or year is not the whole of it and can't be compared
function ah_rain_since(string $day): bool { $f = ah_past()['wet1']; return $f !== null && $f <= $day; }

// NOAA's normals, a file the WeeWX computer looks up once (aurora_normals.py). null = not there (yet), or no official station near
function ah_normals(): ?array
{
    static $N = false;
    if ($N !== false) { return $N; }
    $f = __DIR__ . '/normals.json';
    $n = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    $ok = is_array($n) && is_array($n['days'] ?? null) && count($n['days']) === 366 && is_array($n['rain'] ?? null) && count($n['rain']) === 12 && is_string($n['name'] ?? null);
    return $N = $ok ? $n : null;
}

// average temperature of a month (1 to 12), average rain of a month, and average rain from January 1 to a day
function ah_temp(int $m): ?float
{
    if (ah_own('temp')) { $a = ah_past()['mean'][$m] ?? []; return $a ? array_sum($a) / count($a) : null; }
    $n = ah_normals(); if ($n === null) { return null; }
    $v = []; foreach ($n['days'] as $k => $d) { if ((int)substr((string)$k, 0, 2) === $m) { $v[] = ($d[0] + $d[1]) / 2; } }
    return array_sum($v) / count($v);
}
function ah_rain(int $m): ?float
{
    if (ah_own('rain')) { $a = array_column(ah_past()['rain'][$m] ?? [], 0); return $a ? array_sum($a) / count($a) : null; }
    $n = ah_normals(); return $n === null ? null : (float)$n['rain'][$m - 1];
}
function ah_rain_by(int $mon, int $day): ?float
{
    $sum = 0.0;
    for ($i = 1; $i < $mon; $i++) { $a = ah_rain($i); if ($a === null) { return null; } $sum += $a; }      // never a sum with a month missing
    if (ah_own('rain')) {
        $L = ah_past()['rain'][$mon] ?? []; if (!$L) { return null; }
        $t = 0.0; foreach ($L as [, $wet]) { foreach ($wet as $d => $r) { if ($d <= $day) { $t += $r; } } }
        return round($sum + $t / count($L), 2);
    }
    $n = ah_normals(); if ($n === null) { return null; }
    $some = $all = 0.0;
    foreach ($n['days'] as $k => $d) { if ((int)substr((string)$k, 0, 2) === $mon) { $all += $d[2]; if ((int)substr((string)$k, 3) <= $day) { $some += $d[2]; } } }
    return round($sum + ($all > 0 ? $n['rain'][$mon - 1] * $some / $all : 0), 2);                           // that part of the month's normal rain
}

// The plugin's records only know the WeeWX history. Where an older report has a higher high or a lower low, that one goes in its place.
function ah_older(): void
{
    $B = ah_past()['best']; $mon = (int)(aw_n('date_month') ?? date('n')); $day = (int)(aw_n('date_day') ?? date('j'));
    $put = function (string $tag, ?array $b, bool $low, ?string $dt = null, ?string $yr = null): void {
        $had = aw_n($tag);
        if ($b === null || ($had !== null && ($low ? $b[0] >= $had : $b[0] <= $had))) { return; }
        $GLOBALS[$tag] = (string)$b[0]; [$y, $m, $d] = explode('-', $b[1]);
        if ($dt !== null) { $GLOBALS[$dt . 'day'] = $d; $GLOBALS[$dt . 'month'] = $m; $GLOBALS[$dt . 'year'] = $y; }
        if ($yr !== null) { $GLOBALS[$yr] = $y; }
    };
    $put('recordhightemp', $B['hi']['all'] ?? null, false, 'recordhightemp'); $put('recordlowtemp', $B['lo']['all'] ?? null, true, 'recordlowtemp');
    $put('recordwindgust', $B['gust']['all'] ?? null, false, 'recordhighgust'); $put('recorddailyrain', $B['rain']['all'] ?? null, false, 'recorddailyrain');
    $k = sprintf('%02d-%02d', $mon, $day);
    $put('maxtemp4today', $B['hi'][$k] ?? null, false, null, 'maxtemp4todayyr'); $put('mintemp4today', $B['lo'][$k] ?? null, true, null, 'mintemp4todayyr');
    for ($i = 1; $i <= 12; $i++) {
        $m = strtolower(date('M', mktime(12, 0, 0, $i, 1, 2024)));
        $put('recordhightemp' . $m, $B['hi'][sprintf('%02d', $i)] ?? null, false); $put('recordlowtemp' . $m, $B['lo'][sprintf('%02d', $i)] ?? null, true);
    }
}

// The record alerts of today, ready to show. John Bonzey's rules, December 28, 2026:
//   small    a temperature record for this date; the top gust or the wettest day of this month (date records of those two would come up all the time)
//   big      a temperature record for this month or of all time; the top gust or the wettest day of all time
// They stay until midnight. A tie is not a record. The WeeWX computer has to say that other readings of today agree ('sure', see aurora_extra.py).
// Each: k = the tile it hangs under (t, n, g), big, title, name, was = the lines of the badge; v, at, bar, old = the big bar; line, sub = the phone's two lines
function ah_alerts(): array
{
    $y = aw_n('date_year'); $day = date('Y-m-d');
    if ($y === null || sprintf('%04d-%02d-%02d', $y, aw_n('date_month') ?? 0, aw_n('date_day') ?? 0) !== $day) { return ['day' => $day, 'list' => []]; }
    $P = ah_past(); $sure = au_extra()['sure']; $out = [];
    if ($sure === null || $sure['day'] !== $day) { return ['day' => $day, 'list' => []]; }
    $mm = date('m'); $md = date('m-d'); $Mon = date('F'); $date = date('F j');
    foreach ([['hi', 'temp', 'maxtemp', 'maxtempt', 't'], ['lo', 'temp', 'mintemp', 'mintempt', 't'], ['rain', 'rain', 'dayrn', null, 'n'], ['gust', 'gust', 'maxgst', 'maxgstt', 'g']] as [$kind, $years, $tag, $time, $tile]) {
        $now = aw_n($tag); $low = $kind === 'lo'; $dec = ['rain' => 2, 'gust' => 0][$kind] ?? 1; $u = ['rain' => ' in', 'gust' => ' mph'][$kind] ?? '°';
        if ($now === null || !ah_own($years) || ($sure[$kind] ?? null) === null || ($kind === 'gust' && $now > $GLOBALS['SITE']['max_gust'])) { continue; }
        $f = fn(float $v): string => aw_f($v, $dec, $u);
        $beat = function (string $w) use ($P, $kind, $years, $now, $sure, $low, $dec): ?array {
            $b = $P['best'][$kind][$w] ?? null;                              // the old record, and enough years behind it (this date, this month)
            if ($b === null || ($w !== 'all' && ($P['seen'][$years][$w] ?? 0) < AH_YEARS - 2)) { return null; }
            $o = round($b[0], $dec); $ok = fn(float $v): bool => $low ? round($v, $dec) < $o : round($v, $dec) > $o;
            return $ok($now) && $ok($sure[$kind]) ? $b : null;
        };
        $scope = null; $b = null;
        foreach ($tile === 't' ? ['all', $mm, $md] : ['all', $mm] as $w) { if ($b = $beat((string)$w)) { $scope = $w === 'all' ? 'all' : ($w === $mm ? 'month' : 'date'); break; } }
        if ($scope === null) { continue; }
        $big = $scope === 'all' || ($scope === 'month' && $tile === 't');
        $when = date('F j, Y', (int)strtotime($b[1] . ' 12:00')); $year = substr($b[1], 0, 4);
        $at = $time === null ? null : aw_time($time); $in = $scope === 'month' ? $Mon : null;
        $what = ['hi' => $in ? "highest $in temperature" : 'highest temperature ever', 'lo' => $in ? "lowest $in temperature" : 'lowest temperature ever',
            'rain' => $in ? "wettest $in day" : 'wettest day ever', 'gust' => $in ? "$in gust" : 'highest wind gust ever'][$kind];
        if ($scope === 'date') {
            $title = 'New station ' . ($low ? 'low' : 'high');
            $r = ['title' => $title, 'name' => 'for ' . $date, 'was' => 'Was ' . $f($b[0]) . ' in ' . $year, 'line' => $title . ' for ' . $date];
        } else {
            $short = $big ? ($scope === 'all' ? ['hi' => 'Highest ever', 'lo' => 'Lowest ever', 'rain' => 'Wettest day ever', 'gust' => 'Highest ever'][$kind] : ($low ? 'Lowest in ' : 'Highest in ') . $Mon) : ucfirst($what);
            $r = ['title' => 'New station record', 'name' => $short, 'was' => $big ? '' : 'Was ' . ($kind === 'gust' ? aw_f($b[0], 0) . ' in ' . $year : $f($b[0]) . ' on ' . $when), 'line' => 'New station record: ' . $what];
        }
        $out[] = $r + ['k' => $tile, 'kind' => $kind, 'big' => $big, 'v' => $f($now), 'at' => $kind === 'rain' ? 'So far today' : ($at === null ? 'Today' : 'Today at ' . $at), 'old' => $f($b[0]) . ' on ' . $when,
            'sub' => $f($now) . ($kind === 'rain' ? ' so far' : ($at === null ? '' : ' at ' . $at)) . '. Was ' . $f($b[0]) . ($scope === 'date' || ($kind === 'gust' && !$big) ? ' in ' . $year : ' on ' . $when)];
    }
    return ['day' => $day, 'list' => $out];
}
