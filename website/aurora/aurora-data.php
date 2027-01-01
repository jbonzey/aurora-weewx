<?php
// aurora-data.php - hands the station's numbers to the pages as JSON.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.8.9   01-Jan-2027
// Revision history
//   0.8.9  01-Jan-2027  today's top gust shows in the monthly reports again, and counts for this month and this year
//   0.8.8  31-Dec-2026  older reports count for this month and this year too, and fill in the month WeeWX started; records that the reports don't have show on the main page after 10 years of WeeWX
//   0.8.6  31-Dec-2026  how each sensor is doing, for the Station page
//   0.8.1  30-Dec-2026  a buoy that has sent nothing for over a year is left out
//   0.8.0  30-Dec-2026  snow with the time it was measured, TBD while the official number is not in, the backup station, and the snow on the ground
//   0.7.0  29-Dec-2026  snow is compared with the average of the last 20 winters, on every page
//   0.6.2  29-Dec-2026  a snowfall report over 24 hours is no longer called today's snow
//   0.6.1  28-Dec-2026  heating since July 1; the newest version is never older than the one that runs; which sensors are left out, and for how long
//   0.6.0  28-Dec-2026  snowfall for every station, from aurora-snow.php; readings that have been silent for 7 days are left out; each USA extreme has its own day, and days are in words
//   0.5.0  28-Dec-2026  NOAA's normal high and low for everybody, averages and records after the 10-year rule, older reports count for the records, and the record alerts (aurora-history.php)
//   0.4.4  28-Dec-2026  air quality from the WeeWX computer, for any place, with its own picture box
//   0.4.2  27-Dec-2026  a temperature that is missing makes only itself "--", not all the tables
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
// Plain address: the front page's tables.  ?p=records, ?p=station, ?p=buoys and ?p=almanac: the numbers for the other pages.
// The numbers come from the safe cached copy of WEEWXtags.php (never the live file while it is being uploaded), which the
// WeeWX plugin makes, then from a few small saved files. Nothing here ever asks another website while a page is waiting, except the buoys.
// A number that is missing shows as "--". A row that only some stations have (see $maybe in aw_groups) is left out instead.
// Writes only aurora-almanac.json and aurora-buoys.json, beside itself.
error_reporting(E_ALL);
@ini_set('display_errors', '0');
@ini_set('log_errors', '0');
ob_start();                                   // anything a helper file prints is thrown away
$AWroot = dirname(__DIR__);                   // /aurora -> the main website folder
$AWsent = false;
$AWfail = [];
$AWnew  = [];
$AWpage = in_array($_GET['p'] ?? '', ['records', 'station', 'buoys', 'almanac', 'snow'], true) ? $_GET['p'] : '';
register_shutdown_function('aw_send');        // still answers if a helper file stops the script
chdir($AWroot);
require_once __DIR__ . '/setup.php';
require_once __DIR__ . '/aurora-history.php';
$SITE = au_settings(true);                    // null: not set up yet, or a mistake in the settings
if ($SITE === null) { $AWfail[] = 'aurora-settings.php is missing or has a mistake'; $AWpage = ''; aw_send(); exit; }

// aurora-normals.php is optional: an owner's own table, $dayNormals['mm-dd'] = [normal high, normal low]. Without it NOAA's normals are used (ah_normals)
foreach ($AWpage === 'buoys' || $AWpage === 'snow' ? [] : ($AWpage === 'almanac' || $AWpage === 'station' ? ['@tags'] : ['@tags', 'aurora-normals.php']) as $AWfile) {
    if ($AWfile === '@tags') {
        $AWfile = $AWroot . '/cache/wxtags-cache.php';
        if (!is_file($AWfile) || filesize($AWfile) === 0) { $AWfile = $AWroot . '/WEEWXtags.php'; }
    } else {
        $AWfile = $AWroot . '/' . $AWfile;
    }
    if (str_starts_with(basename($AWfile), 'WEEWXtags') || basename($AWfile) === 'wxtags-cache.php') { chdir(__DIR__); }
    $AWhad = array_keys(get_defined_vars());
    try {
        if (is_file($AWfile)) { include_once $AWfile; } elseif (basename($AWfile) !== 'aurora-normals.php') { $AWfail[] = basename($AWfile) . ' not found'; }
    } catch (\Throwable $AWe) {
        $AWfail[] = basename($AWfile) . ' failed';
    }
    chdir($AWroot);
    if (basename($AWfile) === 'wxtags-cache.php' || basename($AWfile) === 'WEEWXtags.php') { try { ah_older(); ah_whole_year(); } catch (\Throwable $AWe) { $AWfail[] = 'older reports'; } }
    $AWnew[basename($AWfile)] = array_values(array_diff(array_keys(get_defined_vars()), $AWhad, ['AWhad', 'AWe']));
}
aw_send();
exit;

// ---------------------------------------------------------------------------------------------------------------
function aw_g(string $name) { return $GLOBALS[$name] ?? null; }

// the number in a value such as "43.9&deg;F" or "+2.5"; null when there is none ("--", blank, missing)
function aw_n(string $name): ?float
{
    $v = aw_g($name);
    if (!is_scalar($v)) { return null; }
    return preg_match('/^\s*([+-]?\d+(?:\.\d+)?|[+-]?\.\d+)/', (string)$v, $m) ? (float)$m[1] : null;
}
function aw_f(?float $v, int $dec, string $unit = '', bool $sign = false): ?string
{
    if ($v === null) { return null; }
    $t = number_format($v, $dec, '.', '');
    if ((float)$t == 0.0) { $t = number_format(0, $dec, '.', ''); }        // no "-0.00"
    return (($sign && (float)$t > 0) ? '+' : '') . $t . $unit;
}
function aw_v(string $name, int $dec, string $unit = '', bool $sign = false): ?string { return aw_f(aw_n($name), $dec, $unit, $sign); }

// plain text from a tag that may hold HTML
function aw_t(string $name): ?string
{
    $v = aw_g($name);
    if (!is_scalar($v)) { return null; }
    $t = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<br', ' <br', (string)$v)), ENT_QUOTES, 'UTF-8')));
    return ($t === '' || $t === '--' || $t === '---' || $t === 'None') ? null : $t;
}
// "00:56" or "12:58am" -> "12:56 am"
function aw_time(string $name): ?string
{
    $t = aw_t($name);
    if ($t === null || !preg_match('/^(\d{1,2}):(\d{2})\s*([ap]m)?/i', $t, $m)) { return null; }
    $h = (int)$m[1];
    if ($h > 23 || (int)$m[2] > 59) { return null; }
    if (!empty($m[3])) { $h = $h % 12 + (strtolower($m[3]) === 'pm' ? 12 : 0); }
    return ($h % 12 ?: 12) . ':' . $m[2] . ($h < 12 ? ' am' : ' pm');
}
function aw_join(?string $a, ?string $b, string $sep = ' '): ?string { return $a === null ? null : ($b === null ? $a : $a . $sep . $b); }

// "22-Jul-2011" from the record...day / month / year tags (year left out when $year is false)
function aw_date(string $base, bool $year = true): ?string
{
    $d = aw_n($base . 'day'); $m = aw_n($base . 'month'); $y = aw_n($base . 'year');
    if (!$d || !$m || $m > 12 || ($year && !$y)) { return null; }
    return sprintf('%02d-%s', $d, date('M', mktime(12, 0, 0, (int)$m, 1, 2024))) . ($year ? '-' . (int)$y : '');
}
function aw_rec(string $name, string $base, int $dec, string $unit): ?string { return aw_join(aw_v($name, $dec, $unit), aw_date($base)); }

// the day with the highest or lowest average on record, from the monthly reports. The plugin has a number for this too, but it only
// starts counting on the day the plugin was installed. Years of older weather would be missed, and today would be called a record.
// Today does not count until it is over
function aw_avgday(bool $hot): ?string
{
    $best = null;
    foreach (aw_almanac()['months'] ?? [] as $ym => $days) {
        foreach ($days as $d) { if ($d[2] !== null && $ym . '-' . $d[0] !== date('Y-m-j') && ($best === null || ($hot ? $d[2] > $best[0] : $d[2] < $best[0]))) { $best = [$d[2], $ym . '-' . sprintf('%02d', $d[0])]; } }
    }
    return $best === null ? null : aw_f((float)$best[0], 1, '°') . ' ' . date('d-M-Y', (int)strtotime($best[1]));
}
// "20:24 UTC 07 January 2027" -> "07-Jan 3:24 pm" in local time
function aw_moon(string $name): ?string
{
    $t = aw_t($name);
    if ($t === null || !preg_match('/^(\d{1,2}:\d{2})\s*(?:UTC|GMT)\s+(.+)$/', $t, $m)) { return null; }
    $u = strtotime($m[2] . ' ' . $m[1] . ' UTC');
    return $u ? date('d-M g:i a', $u) : null;
}
// normal high and low for a day from the table in day-normals-inc.php, whichever way the table is laid out
function aw_normals(int $mon, int $day): array
{
    $t = aw_g('dayNormals');
    if (!is_array($t)) { return [null, null]; }
    $doy = (int)date('z', mktime(12, 0, 0, $mon, $day, 2024));
    $keys = [sprintf('%02d-%02d', $mon, $day), "$mon-$day", sprintf('%02d/%02d', $mon, $day), "$mon/$day", sprintf('%02d%02d', $mon, $day), date('M-d', mktime(12, 0, 0, $mon, $day, 2024)), date('M j', mktime(12, 0, 0, $mon, $day, 2024))];
    $row = null;
    foreach ($keys as $k) { if (isset($t[$k])) { $row = $t[$k]; break; } }
    if ($row === null) {
        foreach ([$mon, sprintf('%02d', $mon)] as $m) {
            foreach ([$day, sprintf('%02d', $day)] as $d) { if (isset($t[$m][$d]) && is_array($t[$m][$d])) { $row = $t[$m][$d]; break 2; } }
        }
    }
    if ($row === null && count($t) === 366 && isset($t[$doy])) { $row = $t[$doy]; }
    if (!is_array($row)) { return [null, null]; }
    $v = array_values(array_filter($row, 'is_numeric'));
    if (count($v) < 2) { return [null, null]; }
    $hi = (float)max($v[0], $v[1]); $lo = (float)min($v[0], $v[1]);
    return ($hi - $lo >= 2 && $hi - $lo <= 50 && $lo > -60 && $hi < 125) ? [$hi, $lo] : [null, null];   // must look like a high and a low
}
function aw_len(float $s): string { $s = (int)round($s); return sprintf('%dh %02dm %02ds', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60); }

// the owner's extra sensors: soil, leaf wetness, lightning, more thermometers, any brand. The owner picks and names them on the WeeWX
// computer, and our add-on sends only those (au_extra in setup.php). A sensor without a reading shows "--".
function aw_extra(): array
{
    return $GLOBALS['SITE']['sensors_on_front'] ? array_map(fn(array $s): array => [$s[0], aw_f($s[1], $s[2], $s[3])], au_extra()['sensors']) : [];
}
function aw_groups(): array
{
    global $SITE;
    $maybe = ['Normal high', 'Normal low', 'Air quality', 'Air density', 'Cloud level', 'Fire danger', 'UV', 'Wet bulb', 'Reception Quality', 'ISS Battery Status', 'Sensor battery', 'Elevation', 'Snow from'];
    $mon = (int)(aw_n('date_month') ?? date('n')); $day = (int)(aw_n('date_day') ?? date('j')); $yr = (int)(aw_n('date_year') ?? date('Y'));
    if ($mon < 1 || $mon > 12) { $mon = (int)date('n'); }
    $M3 = date('M', mktime(12, 0, 0, $mon, 1, 2024)); $Mon = date('F', mktime(12, 0, 0, $mon, 1, 2024));
    $today = $M3 . ' ' . $day;
    $deg = '°';
    [$nHi, $nLo] = aw_normals($mon, $day); $noaa = '';
    if ($nHi === null && ($nn = ah_normals())) { [$nHi, $nLo] = array_map('floatval', $nn['days'][sprintf('%02d-%02d', $mon, $day)]); $noaa = ' (NOAA)'; }

    $rMon = aw_n('monthrn'); $rYr = aw_n('yearrn');
    $rAvg = ah_rain($mon); $yAvg = ah_rain_since($yr . '-01-01') ? ah_rain_by($mon, $day) : null;       // a station that started in November is not compared with a whole year
    [$ra, $rn, $rv] = ah_own('rain') ? [' average', 'Average by now', ' vs average'] : [' normal (NOAA)', 'Normal by now (NOAA)', ' vs normal'];
    $dif = fn(?float $a, ?float $b): ?string => ($a === null || $b === null) ? null : aw_f($a - $b, 2, ' in', true);

    $last = null;                                                          // date of the last rain
    $t = aw_t('dateoflastrainalways');
    if ($t !== null && preg_match('!^(\d+)/(\d+)/(\d+)!', $t, $m)) {
        [$d1, $m1] = aw_g('datefmt') === 'd/m/y' ? [(int)$m[1], (int)$m[2]] : [(int)$m[2], (int)$m[1]];
        if ($m1 >= 1 && $m1 <= 12) { $last = sprintf('%02d-%s', $d1, date('M', mktime(12, 0, 0, $m1, 1, 2024))); }
    }
    $dir = aw_t('dirlabel'); $spd = aw_n('avgspd');
    $trend = aw_t('pressuretrendname3hour');

    $aq = au_extra()['air']['aqi'] ?? null; $aqi = null;                                 // names of the EPA's AQI ranges
    if ($aq !== null) {
        $w = $aq <= 50 ? 'Good' : ($aq <= 100 ? 'Moderate' : ($aq <= 150 ? 'Poor for some' : ($aq <= 200 ? 'Unhealthy' : ($aq <= 300 ? 'Very unhealthy' : 'Hazardous'))));
        $aqi = aw_f($aq, 0) . ' ' . $w;
    }
    $cb = aw_n('chandler'); $cbi = null;                                   
    if ($cb !== null) {
        $cbi = ($cb < 50 ? 'Low' : ($cb < 75 ? 'Moderate' : ($cb < 90 ? 'High' : ($cb <= 97.5 ? 'Very high' : 'Extreme')))) . ', ' . aw_f(max(0.0, $cb), 0) . ' of 100';
    }
    $sun = [];                                                             // length of yesterday, today and tomorrow
    foreach ([-1, 0, 1] as $i) {
        $s = date_sun_info(mktime(12, 0, 0, $mon, $day + $i, $yr), $SITE['latitude'], $SITE['longitude']);
        $sun[$i] = is_int($s['sunrise']) && is_int($s['sunset']) ? aw_len($s['sunset'] - $s['sunrise']) : null;
    }
    [$ph, $il, $age] = aw_phase(time());

    $uv = [];
    $uvs = aw_uv();
    foreach ([0, 1, 2] as $i) {
        $x = mktime(12, 0, 0, $mon, $day + $i, $yr);
        $uv[] = ['UV ' . date('M j', $x), aw_f($uvs[date('Ymd', $x)] ?? null, 1)];
    }
    $us = []; $ue = aw_usa(); $un = aw_usa_day();                                              // picked and checked every hour by usa-extremes-refresh.php
    foreach ([['Warmest', 'hi', 0, $deg], ['Coldest', 'lo', 0, $deg], ['Most rain', 'rain', 2, ' in']] as [$l, $k, $dec, $u]) {
        $x = $ue[$k] ?? null;
        $us[] = [$l, is_array($x) && is_numeric($x[0] ?? null) ? aw_f((float)$x[0], $dec, $u) : null];
        if (is_array($x) && !empty($x[1])) { $us[] = ['', preg_replace('/\bInt L\b/', "Int'l", (string)$x[1]), 'place']; }
        if (is_array($x) && $x['day'] < $un) { $us[] = ['', as_ago($x['day']), 'when']; }                 // older than the others
    }
    $x = au_extra(); $iss = $x['battery'] ?? aw_t('vpissstatus');

    // third part of a row = the live reading that keeps it up to date between refreshes
    $all = [
        ['Temperature', [['Now', aw_v('temperature', 1, $deg . 'F'), 't'], ['Last hour', aw_v('tempchangehour', 1, $deg, true)],
            ['High today', aw_join(aw_v('maxtemp', 1, $deg), aw_time('maxtempt'))], ['Low today', aw_join(aw_v('mintemp', 1, $deg), aw_time('mintempt'))],
            ['Yesterday high', aw_join(aw_v('maxtempyest', 1, $deg), aw_time('maxtempyestt'))], ['Yesterday low', aw_join(aw_v('mintempyest', 1, $deg), aw_time('mintempyestt'))],
            ['Normal high' . $noaa, aw_f($nHi, 1, $deg)], ['Normal low' . $noaa, aw_f($nLo, 1, $deg)],
            [$today . ' record high', aw_join(aw_v('maxtemp4today', 1, $deg), aw_v('maxtemp4todayyr', 0))], [$today . ' record low', aw_join(aw_v('mintemp4today', 1, $deg), aw_v('mintemp4todayyr', 0))],
            ['Year average', aw_v('yeartodateavtemp', 1, $deg)]]],
        ['Humidity', [['Now', aw_v('humidity', 0, '%'), 'r'], ['Last hour', aw_v('humchangelasthour', 0, '%', true)],
            ['High today', aw_join(aw_v('highhum', 0, '%'), aw_time('highhumt'))], ['Low today', aw_join(aw_v('lowhum', 0, '%'), aw_time('lowhumt'))],
            ['Record high', aw_rec('recordhighhum', 'recordhighhum', 0, '%')], ['Record low', aw_rec('recordlowhum', 'recordlowhum', 0, '%')]]],
        ['Dew point', [['Now', aw_v('dewpt', 1, $deg . 'F'), 'd'], ['Last hour', aw_v('dewchangelasthour', 1, $deg, true)],
            ['High today', aw_join(aw_v('maxdew', 1, $deg), aw_time('maxdewt'))], ['Low today', aw_join(aw_v('mindew', 1, $deg), aw_time('mindewt'))],
            ['Record high', aw_rec('recordhighdew', 'recordhighdew', 1, $deg)], ['Record low', aw_rec('recordlowdew', 'recordlowdew', 1, $deg)],
            ['Wet bulb', aw_v('wetbulb', 1, $deg . 'F')]]],
        ['Barometer', [['Now', aw_v('baro', 2, ' inHg'), 'p'], ['Last 3 hours', $trend],
            ['High today', aw_join(aw_v('highbaro', 2), aw_time('highbarot'))], ['Low today', aw_join(aw_v('lowbaro', 2), aw_time('lowbarot'))],
            ['Record high', aw_rec('recordhighbaro', 'recordhighbaro', 2, '')], ['Record low', aw_rec('recordlowbaro', 'recordlowbaro', 2, '')]]],
        ['Wind', [['Now', $spd === null ? null : ($spd < 0.5 ? 'Calm' : trim(($dir ?? '') . ' ' . aw_f($spd, 0, ' mph'))), 'w'], ['Gust now', aw_v('gstspd', 0, ' mph'), 'g'],
            ['1-hour average', aw_v('avwindlastimediate60', 0, ' mph')], ['Wind run today', aw_v('windruntoday', 1, ' miles')],
            ['Top gust today', aw_join(aw_v('maxgst', 0, ' mph'), aw_time('maxgstt'))],
            ['Gust this month', aw_join(aw_v('mrecordwindgust', 0, ' mph'), aw_n('mrecordhighgustday') ? sprintf('%02d-%s', aw_n('mrecordhighgustday'), $M3) : null)],
            ['Gust this year', aw_join(aw_v('yrecordwindgust', 0, ' mph'), aw_date('yrecordhighgust', false))],
            ['Record gust', aw_rec('recordwindgust', 'recordhighgust', 0, ' mph')]]],
        ['Rain', [['Today', aw_v('dayrn', 2, ' in'), 'n'], ['Yesterday', aw_v('yesterdayrain', 2, ' in')], ['Last 7 days', aw_v('raincurrentweek', 2, ' in')],
            ['Last rain', aw_join($last, aw_time('timeoflastrainalways'))], ['Days since rain', aw_v('dayswithnorain', 0)],
            [$Mon, aw_f($rMon, 2, ' in')], [$Mon . $ra, aw_f($rAvg, 2, ' in')], ['Month' . $rv, ah_rain_since(sprintf('%04d-%02d-01', $yr, $mon)) ? $dif($rMon, $rAvg) : null],
            ['Year so far', aw_f($rYr, 2, ' in')], [$rn, aw_f($yAvg, 2, ' in')], ['Year' . $rv, $dif($rYr, $yAvg)],
            ['Rain days, ' . $M3, aw_v('dayswithrain', 0)], ['Rain days, ' . $yr, aw_v('dayswithrainyear', 0)]]],
        ['Snow', aw_snow_rows($Mon, $M3)],
        ['Wind chill', [['Now', aw_v('windch', 1, $deg . 'F'), 'c'], ['Low today', aw_join(aw_v('minwindch', 1, $deg), aw_time('minwindcht'))],
            ['Yesterday low', aw_v('minchillyest', 1, $deg)], ['Record low', aw_rec('recordlowchill', 'recordlowchill', 1, $deg)]]],
        ['Heat index', [['Now', aw_v('heati', 1, $deg . 'F')], ['High today', aw_join(aw_v('maxheat', 1, $deg), aw_time('maxheatt'))],
            ['Yesterday high', aw_v('maxheatyest', 1, $deg)], ['Record high', aw_rec('recordhighheatindex', 'recordhighheatindex', 1, $deg)]]],
        ['Degree days', [['Heating today', aw_v('hddday', 1)], ['Heating, ' . $M3, aw_v('hddmonth', 1)], aw_heating(),
            ['Cooling today', aw_v('cddday', 1)], ['Cooling, ' . $M3, aw_v('cddmonth', 1)], ['Cooling, ' . $yr, aw_v('cddyear', 1)]]],
        ['Air', [['Air quality', $aqi], ['Air density', aw_v('airdensity', 3, ' kg/m³')], ['Cloud level', aw_f(aw_n('cloudheightmeters') === null ? null : round(aw_n('cloudheightmeters') * 0.328084) * 10, 0, ' ft ASL')], ['Fire danger', $cbi]]],
        ['Sun', array_merge([['Sunrise', aw_time('sunrise')], ['Solar noon', aw_time('solarnoon')], ['Sunset', aw_time('sunset')],
            ['Daylight today', $sun[0]], ['Yesterday', $sun[-1]], ['Tomorrow', $sun[1]]], $uv)],
        ['Moon', [['Phase', $ph], ['Lit', aw_f($il, 0, '%')], ['Age', $age], ['Moonrise', aw_moonday('moonrise')], ['Moonset', aw_moonday('moonset')],
            ['Full moon', aw_moon('fullmoon')], ['New moon', aw_moon('nextnewmoon')]]],
        ['Extra sensors', aw_extra()],
        ['Station records', [['Highest', aw_rec('recordhightemp', 'recordhightemp', 1, $deg)], ['Lowest', aw_rec('recordlowtemp', 'recordlowtemp', 1, $deg)],
            ['Warmest day', aw_avgday(true)], ['Coldest day', aw_avgday(false)]]],
        ['USA, past 24 hours', $us],
        ['Station', [['Reception Quality', aw_f($x['reception'] ?? aw_n('currentRxCheck'), 1, '%')], [aw_t('vpissstatus') !== null ? 'ISS Battery Status' : 'Sensor battery', $iss === null ? null : strtoupper($iss)],
            ['Elevation', is_numeric($SITE['elevation_ft']) ? number_format((float)$SITE['elevation_ft']) . ' ft' : null], ['Snow from', $SITE['snow'] ? ($SITE['snow_from'] ?: null) : null]]],
    ];
    // rows that only some stations have are left out when there is nothing to show, and so is a table with no rows left
    $out = [];
    foreach ($all as [$name, $rows]) {
        if (!ah_own($name === 'Wind' ? 'gust' : 'temp')) {                  // under 10 years nothing is called a record
            if ($name === 'Station records') { continue; }
            $rows = array_values(array_filter($rows, fn(array $r): bool => !preg_match('/\brecord\b/i', $r[0])));
        }
        if (in_array($name, ['Humidity', 'Dew point', 'Barometer', 'Wind chill', 'Heat index'], true) && !ah_own_here()) {      // the reports don't have these, so only WeeWX's own years count
            $rows = array_values(array_filter($rows, fn(array $r): bool => !preg_match('/\brecord\b/i', $r[0])));
        }
        if ($name === 'Snow' && !$SITE['snow']) { continue; }
        // a reading that has been silent for 7 days is left out, with everything that is worked out from it
        if (array_filter($x['silent'], fn(string $k): bool => in_array($name, ['baro' => ['Barometer'], 'hum' => ['Humidity', 'Dew point', 'Heat index'], 'wind' => ['Wind', 'Wind chill'], 'rain' => ['Rain']][$k] ?? [], true))) { continue; }
        if ($name === 'Wind' && in_array('gust', $x['silent'], true)) { $rows = array_values(array_filter($rows, fn(array $r): bool => stripos($r[0], 'gust') === false)); }
        if (str_starts_with($name, 'USA') && !$ue) { continue; }
        $rows = array_values(array_filter($rows, fn(array $r): bool => $r[1] !== null || (!in_array(preg_replace('/^UV .*/', 'UV', $r[0]), $maybe, true) && ($name !== 'Rain' || !preg_match('/ (average|normal)$| \(NOAA\)$|^Average by now$/', $r[0])))));
        if ($rows) { $out[] = [$name, $rows]; }
    }
    return $out;
}

// the UV forecast by day, 20261225 => 1.3, from the saved page of temis.nl (KNMI/ESA)
function aw_uv(): array
{
    global $AWroot;
    $f = $AWroot . '/cache/uv-forecast.txt'; $o = [];
    if (!is_file($f) || !preg_match('|<dl><dd>\s*<table(.*?)</table>|is', (string)file_get_contents($f), $m)) { return []; }
    preg_match_all('|<tr>(.*?)</tr>|is', str_ireplace('&nbsp;', ' ', $m[1]), $rows);
    foreach ($rows[1] as $r) {
        if (preg_match_all('|<td[^>]*>(.*?)</td>|is', $r, $c) < 2 || !is_numeric(trim($c[1][1]))) { continue; }
        $t = strtotime(trim(strip_tags($c[1][0])));
        if ($t) { $o[date('Ymd', $t)] = (float)trim($c[1][1]); }
    }
    return $o;
}

// warmest, coldest and wettest place in the USA. NOAA's list comes out once a day, about 7 in the morning, for the day before. Each place keeps its
// own day ('day' => '2026-12-27'), because the new ones pass their checks one by one. More than 2 days old is too old to show
function aw_usa(): array
{
    global $AWroot;
    static $u = null;
    if ($u !== null) { return $u; }
    $f = $AWroot . '/cache/usa-extremes.json'; $u = [];
    $w = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (!is_array($w)) { return $u; }
    $u = ['made' => true];
    foreach (['hi', 'lo', 'rain'] as $k) {
        $x = $w[$k] ?? null; if (!is_array($x) || !is_numeric($x[0] ?? null)) { continue; }
        $d = (string)($x[3] ?? $w['date'] ?? '');                          // a file from before 0.6.0 has one date for all
        if (!preg_match('/^(\d{4})(\d\d)(\d\d)$/', $d, $m) || ($x['day'] = "$m[1]-$m[2]-$m[3]") < as_day(2)) { continue; }
        $u[$k] = $x;
    }
    return $u;
}
function aw_usa_day(): string { $d = array_column(array_filter(aw_usa(), 'is_array'), 'day'); return $d ? max($d) : ''; }
// "yesterday (Sunday)", or "2 days ago (Saturday)" while the new list is not out yet
function aw_usa_name(): ?string { $d = aw_usa_day(); return $d === '' ? null : as_ago($d); }

// The moon: name, percent lit and age. Times of new, half and full moon after Meeus, Astronomical Algorithms, chapter 49
// (right to about a minute). A main phase counts for one 28th of the month, as on the old site.
function aw_moontime(float $k): float          // k: whole = new moon, .25 first quarter, .5 full, .75 last quarter. Unix time
{
    $T = $k / 1236.85; $T2 = $T * $T; $T3 = $T2 * $T; $T4 = $T3 * $T; $q = (int)round(($k - floor($k)) * 4) % 4;
    $J = 2451550.09766 + 29.530588861 * $k + 0.00015437 * $T2 - 0.00000015 * $T3 + 0.00000000073 * $T4;
    $E = 1 - 0.002516 * $T - 0.0000074 * $T2;
    $M = 2.5534 + 29.1053567 * $k - 0.0000014 * $T2 - 0.00000011 * $T3;
    $N = 201.5643 + 385.81693528 * $k + 0.0107582 * $T2 + 0.00001238 * $T3 - 0.000000058 * $T4;
    $F = 160.7108 + 390.67050284 * $k - 0.0016118 * $T2 - 0.00000227 * $T3 + 0.000000011 * $T4;
    $O = 124.7746 - 1.56375588 * $k + 0.0020672 * $T2 + 0.00000215 * $T3;
    // each line: amount, times M (sun), N (moon), F, O (node), power of E
    $new = [[-.4072,0,1,0,0,0],[.17241,1,0,0,0,1],[.01608,0,2,0,0,0],[.01039,0,0,2,0,0],[.00739,-1,1,0,0,1],[-.00514,1,1,0,0,1],[.00208,2,0,0,0,2],[-.00111,0,1,-2,0,0],[-.00057,0,1,2,0,0],[.00056,1,2,0,0,1],[-.00042,0,3,0,0,0],[.00042,1,0,2,0,1],[.00038,1,0,-2,0,1],[-.00024,-1,2,0,0,1],[-.00017,0,0,0,1,0]];
    $full = [[-.40614,0,1,0,0,0],[.17302,1,0,0,0,1],[.01614,0,2,0,0,0],[.01043,0,0,2,0,0],[.00734,-1,1,0,0,1],[-.00515,1,1,0,0,1],[.00209,2,0,0,0,2],[-.00111,0,1,-2,0,0],[-.00057,0,1,2,0,0],[.00056,1,2,0,0,1],[-.00042,0,3,0,0,0],[.00042,1,0,2,0,1],[.00038,1,0,-2,0,1],[-.00024,-1,2,0,0,1],[-.00017,0,0,0,1,0]];
    $half = [[-.62801,0,1,0,0,0],[.17172,1,0,0,0,1],[-.01183,1,1,0,0,1],[.00862,0,2,0,0,0],[.00804,0,0,2,0,0],[.00454,-1,1,0,0,1],[.00204,2,0,0,0,2],[-.0018,0,1,-2,0,0],[-.0007,0,1,2,0,0],[-.0004,0,3,0,0,0],[-.00034,-1,2,0,0,1],[.00032,1,0,2,0,1],[.00032,1,0,-2,0,1],[-.00028,2,1,0,0,2],[.00027,1,2,0,0,1],[-.00017,0,0,0,1,0]];
    foreach ($q === 0 ? $new : ($q === 2 ? $full : $half) as $c) { $J += $c[0] * $E ** $c[5] * sin(deg2rad($c[1] * $M + $c[2] * $N + $c[3] * $F + $c[4] * $O)); }
    if ($q % 2) {
        $W = .00306 - .00038 * $E * cos(deg2rad($M)) + .00026 * cos(deg2rad($N)) - .00002 * cos(deg2rad($N - $M)) + .00002 * cos(deg2rad($N + $M)) + .00002 * cos(deg2rad(2 * $F));
        $J += $q === 1 ? $W : -$W;
    }
    foreach ([[299.77, .107408, 325], [251.88, .016321, 165], [251.83, 26.651886, 164], [349.42, 36.412478, 126], [84.66, 18.206239, 110], [141.74, 53.303771, 62], [207.14, 2.453732, 60], [154.84, 7.30686, 56], [34.52, 27.261239, 47], [207.19, .121824, 42], [291.34, 1.844379, 40], [161.72, 24.198154, 37], [239.56, 25.513099, 35], [331.55, 3.592518, 23]] as $i => $c) {
        $J += $c[2] * 1e-6 * sin(deg2rad($c[0] + $c[1] * $k - ($i ? 0 : .009173 * $T2)));
    }
    return ($J - 2440587.5) * 86400 - 70;                                  // 70 seconds: the clocks and the sky are that far apart these years
}
function aw_phase(int $t): array
{
    $k = floor(($t / 86400 + 2440587.5 - 2451550.09766) / 29.530588861) + 1;
    while (aw_moontime($k) > $t) { $k--; }                                 // the last new moon
    $at = []; foreach ([0, .25, .5, .75, 1] as $i) { $at[] = aw_moontime($k + $i); }
    $q = 0; while ($q < 3 && $t > $at[$q + 1]) { $q++; }                   // which quarter it is in
    $lit = round(100 * (1 - cos(deg2rad(90 * ($q + ($t - $at[$q]) / ($at[$q + 1] - $at[$q]))))) / 2);
    $w = ($at[$q + 1] - $at[$q]) / 14;
    $name = $t <= $at[$q] + $w ? ['New Moon', 'First Quarter', 'Full Moon', 'Last Quarter'][$q]
        : ($t < $at[$q + 1] - $w ? ['Waxing Crescent', 'Waxing Gibbous', 'Waning Gibbous', 'Waning Crescent'][$q] : ['First Quarter', 'Full Moon', 'Last Quarter', 'New Moon'][$q]);
    $a = intdiv($t - (int)round($at[0]), 60);
    return [$name, (float)$lit, intdiv($a, 1440) . 'd ' . intdiv($a % 1440, 60) . 'h ' . ($a % 60) . 'm'];
}
// one word for how it feels, from temperature, wind chill and heat index in F (the same steps as before, which are in C)
function aw_feels(?float $t, ?float $chill, ?float $heat): string
{
    if ($t === null) { return 'Unknown'; }
    $c = fn(float $f): float => round(($f - 32) / 1.8, 1);
    [$t, $w, $h] = [$c($t), $c($chill ?? $t), $c($heat ?? $t)];
    if ($t > 32 && $h > 29) { return $h > 54 ? 'Extreme Heat Danger' : ($h > 45 ? 'Heat Danger' : ($h > 39 ? 'Extremely Hot' : 'Hot')); }
    if ($w < 16) { return $w < -18 ? 'Extreme Cold' : ($w < -9 ? 'Very Cold' : ($w < -1 ? 'Uncomfortably Cold' : ($w < 8 ? 'Cold' : 'Cool'))); }
    return $t > 32 ? 'Unknown' : ($t <= 26 ? 'Comfortable' : 'Warm');
}
// the Beaufort number and its name, from the average wind in mph
function aw_beaufort(): array
{
    $k = (aw_n('avgspd') ?? 0) * 0.8689762; $n = 0;
    foreach ([1, 4, 7, 11, 17, 22, 28, 34, 41, 48, 56, 64] as $lim) { if ($k >= $lim) { $n++; } }
    return [(string)$n, ['Calm', 'Light air', 'Light breeze', 'Gentle breeze', 'Moderate breeze', 'Fresh breeze', 'Strong breeze', 'Near gale', 'Gale', 'Strong gale', 'Storm', 'Violent storm', 'Hurricane'][$n]];
}

// a few more numbers that only the phone version shows, as cell.php does
function aw_phone(): array
{
    $t = aw_n('temperature'); $y = aw_n('temp24hoursago');
    return ['day' => $t === null || $y === null ? null : aw_f($t - $y, 1, '°', true), 'storm' => aw_f(au_extra()['storm'] ?? aw_n('vpstormrain'), 2, ' in'),
        'feels' => aw_feels(aw_n('temperature'), aw_n('windch'), aw_n('heati')), 'bft' => aw_beaufort()[1], 'bftn' => aw_beaufort()[0], 'software' => au_extra()['software'] ?? aw_t('wxinstalled')];
}

// Snow for the front pages (main page and phone). null = no snow around, so they show rain. It only reads; the rain records never come through here.
//   now    measured during the storm today, by a spotter or by the owner himself (aurora_snow.py and snow-input.php)
//   wait   somebody measured snow yesterday, and the number of the snow station for yesterday is not in yet: TBD
//   total  only numbers of the snow station. Goes away after one full day without new snow
// today, yest and total are for the three places on the page, and n1 and mn stand under the first two. null = nothing yet. line = the one short line when
// there is more rain than snow. say = the line under the three places. inches and total = the storm so far, always a number. sum = the same for the page,
// where it can be TBD.
// An airport's day is midnight to midnight. A volunteer measures once a day, mostly in the morning, so nobody knows whether his snow fell today or
// yesterday, and the pages only say when he measured it.
// Spotters mostly report the whole storm so far, so today = the report minus the days before it. A report of half of those days or less can only be the
// new snow, and is added to them.
// wet = rain on the days of this storm up to yesterday, from the station's own reports. The pages put the bigger of rain and snow first.
function aw_storm(array $a, int $now, array $rain = []): ?array
{
    $daily = $a['days']; $rep = $a['report']; $morning = $a['morning'];
    $day = fn(int $back): string => date('Y-m-d', mktime(12, 0, 0, (int)date('n', $now), (int)date('j', $now) - $back, (int)date('Y', $now)));
    $has = fn(int $b): bool => isset($daily[$day($b)]);
    $snow = fn(int $b): float => $has($b) ? round((float)$daily[$day($b)], 1) : 0.0;
    $run = function (int $b) use ($snow): array { $t = 0.0; $n = 0; while ($n < 14 && $snow($b + $n) >= 0.1) { $t += $snow($b + $n); $n++; } return [round($t, 1), $n]; };
    $amt = $rep !== null ? round((float)$rep['in'], 1) : 0.0; $rd = (string)($rep['date'] ?? '');
    $f = fn(?float $v): ?string => $v === null ? null : number_format($v, 1, '.', '');
    $new = function (int $b) use ($run, $amt, $has, $a): array {            // [new snow, whole storm, first day]
        [$old, $n] = $run($b + 1);
        if ($b === 0 && !$has(1) && $a['before'] !== null) { $old = $a['before']; $n = 1; }
        $all = $old > 0 && $amt <= $old / 2 ? $old + $amt : max($old, $amt);
        return [round($all - $old, 1), round($all, 1), $b + $n];
    };
    $mine = ($rep['mine'] ?? false) === true; $kept = isset($a['typed'][$day(0)]); $at = $a['at'][$day(0)] ?? null; $n1 = 'today'; $mn = 'yesterday'; $phase = 'total';
    $when = $rep !== null ? date('g:i a', (int)($rep['t'] ?? 0)) : '';
    $by = fn(int $b): string => isset($a['back'][$day($b)]) ? ', ' . $a['backup'] : '';
    // he only measures in the morning: what the owner typed in after that is newer
    $later = $mine && $rd === $day(0) && $has(0) && !$kept && $morning && (int)date('G', (int)$rep['t']) * 60 + (int)date('i', (int)$rep['t']) > (int)$at;
    if ($amt >= 0.1 && $rd === $day(0) && (!$has(0) || $later)) {
        $phase = 'now'; [$today, $all, $first] = $new(0);
        if ($later) { $today = $amt; $all = round($run(1)[0] + max($snow(0), $amt), 1); }
        $yest = $has(1) ? $f($snow(1)) : ($morning ? null : 'TBD'); $total = !$has(1) && !$morning && $a['before'] !== null ? 'TBD' : $f($all);
        $line = 'Snow today: ' . $f($today) . ' in as of ' . $when; $say = 'Today as of ' . $when . ', ' . ($mine ? 'measured here' : trim((string)($rep['town'] ?? ''))) . '.'; $today = $f($today);
        if ($morning) { $mn = 'as of yesterday'; }
    } elseif ($snow(0) >= 0.1) {
        [$all, $n] = $run(0); $first = $n - 1; $today = $f($snow(0)); $total = $f($all); $yest = $has(1) ? $f($snow(1)) : null;
        if ($kept || !$morning) { $line = "Snow today: $today in"; $say = $kept ? 'Measured here, today.' : 'Official, ' . $a['name'] . ', today.'; }
        else {
            $c = $at !== null ? as_clock($at) : 'this morning'; $n1 = "as of $c"; $mn = 'as of yesterday';
            $line = "Snow: $today in as of " . ($at !== null ? "$c today" : $c) . $by(0); $say = 'Measured at ' . ($at !== null ? $c : 'the usual time') . ' today, ' . (isset($a['back'][$day(0)]) ? $a['backup'] : $a['name']) . '.';
        }
    } elseif ($amt >= 0.1 && $rd === $day(1) && !$has(1) && !$morning) {
        $phase = 'wait'; [, $all, $first] = $new(1); $today = null; $yest = 'TBD'; $total = $run(2)[0] >= 0.1 ? $f($run(2)[0]) : 'TBD';
        $line = 'Snow yesterday: TBD'; $say = 'Waiting for the official number for yesterday, ' . $a['name'] . '.';
    } elseif ($snow(1) >= 0.1) {
        [$all, $n] = $run(1); $first = $n; $today = $has(0) ? '0.0' : null; $yest = $f($snow(1)); $total = $f($all); $k = isset($a['typed'][$day(1)]);
        if ($k || !$morning) { $line = "Snow yesterday: $yest in"; $say = $k ? 'Measured here, yesterday.' : 'Official, ' . $a['name'] . ', yesterday.'; }
        else {
            $h = as_half((int)($a['at'][$day(1)] ?? 420)); $n1 = $at !== null && $has(0) ? 'as of ' . as_clock($at) : 'today'; $mn = "yesterday $h";
            $line = "Snow: $yest in as of yesterday $h" . $by(1); $say = "Measured yesterday $h, " . (isset($a['back'][$day(1)]) ? $a['backup'] : $a['name']) . '.';
        }
    } else { return null; }
    $wet = 0.0; $r = fn(int $b): float => (float)($rain[$day($b)] ?? 0);
    for ($b = 1; $b <= $first; $b++) { $wet += $r($b); }
    for ($b = max(1, $first + 1); $b < $first + 15 && $r($b) >= 0.01; $b++) { $wet += $r($b); }
    return ['phase' => $phase, 'inches' => $f($all), 'today' => $today, 'yest' => $yest, 'total' => $f($all), 'sum' => $total, 'wet' => round($wet, 2), 'n1' => $n1, 'mn' => $mn, 'line' => $line, 'say' => $say];
}
// the Snow table of the front page and the phone
function aw_snow_rows(string $Mon, string $M3): array
{
    global $SITE;
    $a = as_all($SITE);
    if ($a === null) { return $SITE['snow'] ? [['This winter', 'Coming soon']] : []; }
    $in = fn(?float $v, string $none): string => $v === null ? $none : aw_f($v, 1, ' in');
    $T = as_totals($a); $avg = as_average($a); $u = as_usual($a); $m = as_usual_month($a, (int)date('n')); $w = $u && $u[1] ? ' normal' : ' average'; $r = $a['report'];
    $R = []; $d0 = as_day(); $d1 = as_day(1); $t = $a['typed'][$d0] ?? null; $v = $a['days'][$d1] ?? null;
    $when = fn(string $d): string => isset($a['at'][$d]) ? ' at ' . as_clock($a['at'][$d]) : '';
    $by = function (string $d) use (&$R, $a): void { if (isset($a['back'][$d])) { $R[] = ['', $a['backup'], 'place']; } };       // the backup stood in
    if ($t !== null) { $R[] = ['Today', $in($t, '')]; }
    elseif ($r !== null && $r['date'] === $d0 && (!isset($a['days'][$d0]) || ($r['mine'] ?? false))) { $st = aw_storm($a, time()); $R[] = ['Today so far', $in((float)($st !== null && $st['phase'] === 'now' ? $st['today'] : $r['in']), '')]; $R[] = ['', (($r['mine'] ?? false) ? 'Measured here' : trim((string)($r['town'] ?? ''))) . ', ' . date('g:i a', (int)$r['t']), 'place']; }
    elseif ($a['morning']) { $R[] = ['Today', isset($a['days'][$d0]) ? $in($a['days'][$d0], '') . $when($d0) : 'No report yet']; $by($d0); }
    elseif ($a['mode'] === 'hand' || $a['today'] !== 'nothing') { $R[] = ['Today', 'None reported']; }
    $R[] = ['Yesterday', $v === null && $r !== null && $r['date'] === $d1 && $r['in'] >= 0.1 || $v === null && $a['before'] !== null ? 'TBD' : $in($v, $a['mode'] === 'hand' ? 'No report' : 'No report yet')]; $by($d1);
    if ($g = $a['ground']) { $R[] = ['On the ground', $in((float)$g['in'], '') . ($g['date'] === $d0 ? ' at ' . as_clock((int)$g['at']) : ' yesterday')]; }
    $R[] = [$Mon, $in($T['month'], '')];
    if ($m !== null) { $R[] = [$Mon . $w . ($u[1] ? ' (NOAA)' : ''), $in($m, '')]; $R[] = ['Month vs' . $w, aw_f($T['month'] - $m, 1, ' in', true)]; }
    $R[] = ['This winter', $in($T['winter'], '')];
    if ($u && $u[1]) { $R[] = ['Normal winter (NOAA)', $in($u[0], '')]; }
    elseif ($avg && $avg[1] >= 3) { $R[] = ['Last ' . $avg[1] . ' winters', $in($avg[0], '') . ' average']; }
    $R[] = ['Snow days, ' . $M3, (string)$T['mdays']]; $R[] = ['Snow days, winter', (string)$T['wdays']];
    return $R;
}
function aw_rain_days(): array
{
    $o = [];
    foreach (aw_almanac()['months'] ?? [] as $k => $days) { foreach ($days as $d) { if (is_numeric($d[4] ?? null)) { $o[$k . '-' . sprintf('%02d', $d[0])] = (float)$d[4]; } } }
    return $o;
}
// the picture boxes beside the graphs. season: snow from October 15 to April 15, sun from April 16 to October 14. Without the snow part it is not winter all year.
// not winter: the air quality, or the sunburn forecast where no official air quality is near
function aw_boxes(): array
{
    global $SITE;
    $d = (int)aw_n('date_month') * 100 + (int)aw_n('date_day'); $a = as_all($SITE); $norm = $a === null ? null : as_usual($a);
    $snow = ($d >= 1015 || $d <= 415) && $norm !== null && $norm[0] > 0;      // a snowman needs to know what an ordinary winter is
    $uv = []; $all = aw_uv(); $noon = mktime(12, 0, 0, (int)aw_n('date_month'), (int)aw_n('date_day'), (int)aw_n('date_year'));
    for ($i = 0; $i < 5; $i++) { $t = strtotime("+$i day", $noon); $uv[] = [$i ? date('D', $t) : 'Today', $all[date('Ymd', $t)] ?? null]; }
    $cb = aw_n('chandler');                                                // same limits as "Fire danger" in the tables
    $air = au_extra()['air'];
    return ['season' => $snow ? 'snow' : ($air ? 'air' : 'sun'), 'air' => $air ? ['aqi' => $air['aqi'], 'v' => $air['v'], 'area' => $air['area'], 'at' => date('g a', $air['time'])] : null, 'snow' => $snow ? round(as_totals($a)['winter'], 1) : null, 'normal' => $snow ? $norm[0] : null, 'noaa' => $snow && $norm[1], 'winters' => $snow ? $norm[2] : null, 'uv' => $all ? $uv : null,
        'fire' => $cb === null ? null : ($cb < 50 ? 0 : ($cb < 75 ? 1 : ($cb < 90 ? 2 : ($cb <= 97.5 ? 3 : 4)))), 'dry' => aw_n('dayswithnorain'), 'hum' => aw_n('humidity'), 'gust' => aw_n('gstspd')];
}

function aw_storm_now(): ?array
{
    global $SITE;
    $a = as_all($SITE);
    if ($a === null) { return null; }
    try {
        return aw_storm($a, time()) === null ? null : aw_storm($a, time(), aw_rain_days());
    } catch (\Throwable $e) { return null; }
}

function aw_send(): void
{
    global $AWsent, $AWfail, $AWnew, $AWpage;
    if ($AWsent) { return; }
    $AWsent = true;
    while (ob_get_level() > 0) { ob_end_clean(); }
    $out = ['ok' => false];
    $have = aw_n('date_year') !== null && aw_n('time_hour') !== null;         // the tags are there. A silent sensor only makes its own number "--"
    if ($AWpage !== '' && ($have || $AWpage !== 'records')) {
        try { $out = aw_page($AWpage); } catch (\Throwable $e) { $out = ['ok' => false, 'why' => 'line ' . $e->getLine()]; }
        $out['files_failed'] = $AWfail;
    } elseif ($have && $AWpage === '') {
        try {
            $groups = aw_groups(); $missing = []; $n = 0;
            foreach ($groups as &$g) {
                foreach ($g[1] as &$r) {
                    if ($r[1] === null) { $missing[] = $g[0] . ': ' . $r[0]; $r[1] = '--'; } else { $n++; }
                }
                unset($r);
            }
            unset($g);
            $when = mktime((int)aw_n('time_hour'), (int)aw_n('time_minute'), 0, (int)aw_n('date_month'), (int)aw_n('date_day'), (int)aw_n('date_year'));
            $out = ['ok' => true, 'time' => $when, 'count' => $n, 'groups' => $groups, 'missing' => $missing, 'files' => $AWfail, 'usaday' => aw_usa_name(), 'phone' => aw_phone(), 'storm' => aw_storm_now(), 'boxes' => aw_boxes(), 'records' => ah_alerts()];
        } catch (\Throwable $e) {
            $out = ['ok' => false, 'files' => $AWfail, 'why' => 'line ' . $e->getLine()];
        }
    } else {
        $out['files'] = $AWfail;
    }
    if (!headers_sent()) {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex');
    }
    $txt = (string)json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($AWpage === 'almanac' && !headers_sent() && !ini_get('zlib.output_compression') && str_contains($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip')) {
        header('Content-Encoding: gzip'); header('Vary: Accept-Encoding');  // years of days: send it small
        $txt = (string)gzencode($txt, 6);
    }
    echo $txt;
}

// ---------------------------------------------------------------------------------------------------------------
// The other pages: aurora-data.php?p=records, ?p=station, ?p=buoys and ?p=almanac
function aw_page(string $p): array
{
    return match ($p) { 'records' => aw_records(), 'station' => aw_station(), 'buoys' => aw_buoys(), 'almanac' => array_diff_key(aw_today(aw_almanac()), ['fill' => 0, 'old' => 0]), 'snow' => as_send($GLOBALS['SITE']) };
}
function aw_cell(?string $v, ?string $when = null): ?array { return $v === null ? null : [$v, $when ?? '']; }

function aw_records(): array
{
    global $SITE;
    $d = '°'; $in = ' in'; $mph = ' mph';
    $mon = (int)(aw_n('date_month') ?? date('n')); if ($mon < 1 || $mon > 12) { $mon = (int)date('n'); }
    // one row: today, yesterday, this month, this year, all time.  $k = the name used in the mrecord / yrecord / record tags
    $row = function (string $label, string $kind, string $k, int $dec, string $u, string $t, string $tt, string $y, string $yt, ?string $dk = null): array {
        $dk ??= $k;
        return [$label, $kind, aw_cell(aw_v($t, $dec, $u), aw_time($tt)), aw_cell(aw_v($y, $dec, $u), aw_time($yt)),
            aw_cell(aw_v('mrecord' . $k, $dec, $u), aw_n('mrecord' . $dk . 'day') ? date('d-M', mktime(12, 0, 0, (int)(aw_n('date_month') ?? date('n')), (int)aw_n('mrecord' . $dk . 'day'), 2024)) : null),
            aw_cell(aw_v('yrecord' . $k, $dec, $u), aw_date('yrecord' . $dk, false)), aw_cell(aw_v('record' . $k, $dec, $u), aw_date('record' . $dk))];
    };
    $one = fn(string $label, array $v): array => array_merge([$label, ''], array_map(fn($x) => is_array($x) ? $x : aw_cell($x), $v));
    $rd = (int)aw_n('recordhighwindrunday'); $rm = (int)aw_n('recordhighwindrunmth'); $ry = (int)aw_n('recordhighwindrunyr');
    $run = $rd && $ry && $rm >= 1 && $rm <= 12 ? date('d-M-Y', mktime(12, 0, 0, $rm, $rd, $ry)) : null;
    $avw = aw_avgwind();
    $gd = str_contains((string)aw_g('monthtodateavgust') . aw_g('yeartodategstwind'), '.') ? 1 : 0;   // a decimal only when the station really sends one
    $groups = [
        ['Temperature', [$row('Highest', 'hi', 'hightemp', 1, $d, 'maxtemp', 'maxtempt', 'maxtempyest', 'maxtempyestt'), $row('Lowest', 'lo', 'lowtemp', 1, $d, 'mintemp', 'mintempt', 'mintempyest', 'mintempyestt'),
            $one('Average', [aw_v('avtempsincemidnight', 1, $d), aw_v('yesterdayavtemp', 1, $d), aw_v('monthtodateavtemp', 1, $d), aw_v('yeartodateavtemp', 1, $d), null]),
            $row('Coldest wind chill', 'lo', 'lowchill', 1, $d, 'minwindch', 'minwindcht', 'minchillyest', 'minchillyestt'), $row('Hottest heat index', 'hi', 'highheatindex', 1, $d, 'maxheat', 'maxheatt', 'maxheatyest', 'maxheatyestt')]],
        ['Rain', [$one('Total', [aw_v('dayrn', 2, $in), aw_v('yesterdayrain', 2, $in), aw_v('monthrn', 2, $in), aw_v('yearrn', 2, $in), null]),
            $one('Most in one day', [null, null, aw_cell(aw_v('mrecorddailyrain', 2, $in), aw_n('mrecorddailyrainday') ? date('d-M', mktime(12, 0, 0, $mon, (int)aw_n('mrecorddailyrainday'), 2024)) : null), aw_cell(aw_v('yrecorddailyrain', 2, $in), aw_date('yrecorddailyrain', false)), aw_cell(aw_v('recorddailyrain', 2, $in), aw_date('recorddailyrain'))]),
            $one('Days with rain', [null, null, aw_v('dayswithrain', 0), aw_v('dayswithrainyear', 0), null]),
            $one('Longest run of rainy days', [null, null, aw_v('mrecorddayswithrain', 0), aw_v('yrecorddayswithrain', 0), aw_cell(aw_v('recorddayswithrain', 0), aw_date('recorddayswithrain'))]),
            $one('Longest run of dry days', [null, null, aw_v('mrecorddaysnorain', 0), aw_v('yrecorddaysnorain', 0), aw_cell(aw_v('recorddaysnorain', 0), aw_date('recorddaysnorain'))])]],
        ['Wind', [$row('Top gust', 'hi', 'windgust', 0, $mph, 'maxgst', 'maxgstt', 'maxgustyest', 'maxgustyestt', 'highgust'),
            $one('Average wind', [null, null, $avw[0] === null ? aw_v('monthtodateavspeed', 0, $mph) : aw_f($avw[0], 1, $mph), $avw[1] === null ? aw_v('yeartodateavwind', 0, $mph) : aw_f($avw[1], 1, $mph), null]),
            $one('Average gust', [null, null, aw_v('monthtodateavgust', $gd, $mph), aw_v('yeartodategstwind', $gd, $mph), null]),
            $one('Strongest steady wind', [null, null, aw_cell(aw_v('mrecordwindspeed', 0, $mph), aw_n('mrecordhighavwindday') ? date('d-M', mktime(12, 0, 0, $mon, (int)aw_n('mrecordhighavwindday'), 2024)) : null), aw_cell(aw_v('yrecordwindspeed', 0, $mph), aw_date('yrecordhighavwind', false)), aw_cell(aw_v('recordwindspeed', 0, $mph), aw_date('recordhighavwind'))]),
            $one('Wind run', [aw_v('windruntoday', 1, ' mi'), aw_v('windrunyesterday', 1, ' mi'), aw_v('windruntodatethismonth', 1, ' mi'), aw_v('windruntodatethisyear', 1, ' mi'), null]),
            $one('Longest wind run in a day', [null, null, null, null, aw_cell(aw_v('recordhighwindrun', 1, ' mi'), $run)])]],
        ['Humidity and dew point', [$row('Highest humidity', 'hi', 'highhum', 0, '%', 'highhum', 'highhumt', 'maxhumyest', 'maxhumyestt'), $row('Lowest humidity', 'lo', 'lowhum', 0, '%', 'lowhum', 'lowhumt', 'minhumyest', 'minhumyestt'),
            $row('Highest dew point', 'hi', 'highdew', 1, $d, 'maxdew', 'maxdewt', 'maxdewyest', 'maxdewyestt'), $row('Lowest dew point', 'lo', 'lowdew', 1, $d, 'mindew', 'mindewt', 'mindewyest', 'mindewyestt')]],
        ['Barometer', [$row('Highest', 'hi', 'highbaro', 2, '', 'highbaro', 'highbarot', 'maxbaroyest', 'maxbaroyestt'), $row('Lowest', 'lo', 'lowbaro', 2, '', 'lowbaro', 'lowbarot', 'minbaroyest', 'minbaroyestt')]],
    ];
    $off = array_merge(...array_map(fn(string $k): array => ['baro' => ['Barometer'], 'hum' => ['Humidity and dew point'], 'wind' => ['Wind'], 'rain' => ['Rain']][$k] ?? [], au_extra()['silent']), ...[[]]);
    $groups = array_values(array_filter($groups, fn(array $g): bool => !in_array($g[0], $off, true)));
    $months = []; $sn = as_all($SITE)['normals'] ?? null;
    for ($i = 1; $i <= 12; $i++) {
        $m = strtolower(date('M', mktime(12, 0, 0, $i, 1, 2024)));
        $months[] = [aw_n('recordhightemp' . $m), aw_n('recordlowtemp' . $m), ah_temp($i), ah_rain($i), $sn[$i - 1] ?? null];
    }
    $ago = [];
    foreach ([0, 5, 10, 15, 20, 30, 45, 60, 75, 90, 105, 120] as $i) {
        $s = $i . 'minuteago';
        $ago[] = [$i, aw_n('temp' . $s), aw_n('hum' . $s), aw_n('dew' . $s), aw_n('wind' . $s), aw_n('gust' . $s), aw_t('dir' . $s), aw_n('baro' . $s), aw_n('rain' . $s)];
    }
    $sky = [];
    foreach ([['First quarter', 'firstquarter'], ['Full moon', 'fullmoon'], ['Last quarter', 'lastquarter'], ['New moon', 'nextnewmoon'], ['Spring begins', 'marchequinox'], ['Summer begins', 'junesolstice'], ['Fall begins', 'sepequinox'], ['Winter begins', 'decsolstice']] as [$l, $n]) {
        $t = aw_t($n);
        $u = $t !== null && preg_match('/^(\d{1,2}:\d{2})\s*(?:UTC|GMT)\s+(.+)$/', $t, $m) ? strtotime($m[2] . ' ' . $m[1] . ' UTC') : false;
        $s = ['marchequinox' => 0, 'junesolstice' => 1, 'sepequinox' => 2, 'decsolstice' => 3][$n] ?? null;
        if ($s !== null && $u && $u < time()) { $u = aw_season((int)gmdate('Y', $u) + 1, $s); }   // already over: show the next one
        $sky[] = [$l, $u ?: null];
    }
    $sky = array_merge(array_slice($sky, 0, 4), aw_order(array_slice($sky, 4)));   // seasons: the next one first
    $now = [];                                                             // the Sun and Moon tables from the front page
    foreach (aw_groups() as $g) { if ($g[0] === 'Sun' || $g[0] === 'Moon' || $g[0] === 'Degree days') { $now[] = $g; } }
    return ['ok' => true, 'groups' => $groups, 'months' => $months, 'ago' => $ago, 'sky' => $sky, 'now' => $now, 'sofar' => aw_sofar(), 'time' => time(),
        'since' => ah_since(), 'fill' => (object)(aw_almanac()['fill'] ?? []), 'old' => array_keys(aw_almanac()['old'] ?? []),
        'own' => ['temp' => ah_own('temp'), 'rain' => ah_own('rain'), 'years' => ah_past()['years']['temp'], 'noaa' => ah_normals()['name'] ?? null]];
}

// ---------------------------------------------------------------------------------------------------------------
// The Station page. Every row is only sent when this station has it. Something it has, but that is silent now, is sent as null and shows "--"
function aw_station(): array
{
    global $AWroot, $SITE;
    $row = fn(string $label, ?int $t, int $max): array => [$label, $t !== null && time() - $t <= $max,
        $t === null ? null : sprintf('%d:%02d:%02d', intdiv(max(0, time() - $t), 3600), intdiv(max(0, time() - $t) % 3600, 60), max(0, time() - $t) % 60),
        $t === null ? null : date('D, d-M-Y g:ia', $t)];
    $file = function (string $label, string $file, int $max) use ($AWroot, $row): array {
        clearstatcache();
        return $row($label, is_file($AWroot . '/' . $file) ? (int)filemtime($AWroot . '/' . $file) : null, $max);
    };
    $data = aw_n('date_year') === null ? null : (int)mktime((int)aw_n('time_hour'), (int)aw_n('time_minute'), 0, (int)aw_n('date_month'), (int)aw_n('date_day'), (int)aw_n('date_year'));
    $files = [$file('Aurora - ClientRaw', 'clientraw.txt', 120), $file('Aurora - ClientrawExtra', 'clientrawextra.txt', 615), $file('Aurora - ClientrawDaily', 'clientrawdaily.txt', 615),
        $file('WeeWXtags - FTP', 'WEEWXtags.php', 900), $row('WeeWXtags - Data', $data, 900), $file('WeeWX - NOAA report', 'NOAA/NOAA-' . date('Y-m') . '.txt', 90000)];
    if (date('j H') === '1 00') { $files[5][1] = true; }                   // a new month's report may not exist in the first hour
    // the webcam: only when there is one, and only when its picture is on this website (the age of a picture elsewhere is not known here)
    if ($SITE['webcam'] !== '' && !preg_match('#^(https?:)?//|\.\.#', $SITE['webcam'])) { $files[] = $file('Webcam - Sky Snapshot', ltrim(explode('?', $SITE['webcam'])[0], '/'), 315); }
    $files[] = $file('Aurora - Headline', 'aurora/headline.json', 1800);
    $mem = aw_n('freememory'); $dt = aw_n('disktotal'); $du = aw_n('diskused'); $df = aw_n('diskfree'); $x = au_extra();
    $top = [['Station last rebooted', aw_t('boottime')], ['Station free memory', $mem === null ? null : sprintf('%.2f GB', $mem / 1048576)],
        ['Station disk usage', $dt && $du !== null && $df !== null ? sprintf('%.1f GB used / %.1f GB free (%.0f%%)', $du / 1073741824, $df / 1073741824, $du / $dt * 100) : null],
        ['Station type', strcasecmp((string)$x['station'], 'Rtldavis') === 0 || $x['station'] === null ? null : $x['station'] . ($x['driver'] !== null ? ', driver ' . $x['driver'] : '')],      // RTLDavis has its own line
        ['WeeWX last started', aw_t('Startimedate')], ['WeeWX System up for', aw_t('windowsuptime')]];
    $ver = array_filter([['WeeWX version', $x['software'] ?? aw_t('wxinstalled'), aw_t('wxlatest') ?? $x['newest']['weewx'] ?? null], ['RTLDavis driver (Python)', aw_t('rtldinstalled') ?? (strcasecmp((string)$x['station'], 'Rtldavis') === 0 ? $x['driver'] : null), aw_t('rtldlatest') ?? $x['newest']['rtldavis'] ?? null], ['Aurora website version', au_version(), $x['latest']]], fn(array $v): bool => $v[1] !== null);
    $has = fn(array $v): bool => array_filter($v, fn($n): bool => $n !== null) !== [];
    $n4 = fn(string $b): array => ['24hr' => aw_n($b . '24h'), '72hr' => aw_n($b . '72h'), 'Week' => aw_n($b . 'week'), 'Month' => aw_n($b . 'month')];
    $low = ['24hr' => aw_n('rxCheckLow24'), '48hr' => aw_n('rxCheckLow48'), '72hr' => aw_n('rxCheckLow72'), 'Week' => aw_n('rxCheckLow168')];
    $rx = $x['reception'] ?? aw_n('currentRxCheck');
    $bat = ['24hr' => aw_n('isslow24h'), 'Week' => aw_n('isslowweek'), 'Month' => aw_n('isslowmonth'), '6 Months' => aw_n('isslow6m')];
    $iss = $x['battery'] ?? aw_t('vpissstatus'); $davis = aw_t('vpissstatus') !== null || $has($bat);
    // the newest release is looked up once a day, so right after an update it can be an older one than what runs here
    foreach ($ver as $i => $v) { if ($v[2] !== null && version_compare($v[2], $v[1], '<')) { $ver[$i][2] = $v[1]; } }
    return ['ok' => true, 'asof' => date('D, d-M-Y g:ia'), 'files' => $files, 'top' => array_values(array_filter($top, fn(array $r): bool => $r[1] !== null)),
        'versions' => array_values(array_map(fn(array $v): array => [$v[0], $v[1], $v[2], $v[2] !== null && version_compare(preg_replace('/(\.0)+$/', '', $v[2]), preg_replace('/(\.0)+$/', '', $v[1]), '>')], $ver)),
        'iss' => $iss === null ? null : strtoupper($iss), 'isslabel' => $davis ? 'ISS Battery Status' : ($iss !== null ? 'Sensor battery' : null), 'rx' => $rx,
        'low' => $has($low) || $rx !== null ? $low : null,
        'events' => array_values(array_filter([['Lost Transmitter Events', $n4('stall')], ['Receiver Re-sync Events', $n4('resync')], ['ISS Battery Low Condition', $bat]], fn(array $e): bool => $has($e[1]))),
        'qc' => array_values(array_filter([['Wind Spikes (QCJump)', $n4('windqc')], ['Temperature & Other Spikes (QCJump)', $n4('qcother')], ['Out of Limits (StdQC)', $n4('stdqc')]], fn(array $e): bool => $has($e[1]))),
        'snow' => as_state($SITE), 'ground' => as_ground_state($SITE), 'silent' => $x['watch'] ? [] : aw_silent(), 'watch' => $x['watch'], 'sensors' => aw_sensors(), 'news' => array_slice(au_extra()['news'], 0, 8)];
}

// the main readings that are left out because nothing came in for 7 days. Only those that did work once: a station without a barometer has no use for a reminder
function aw_silent(): array
{
    $x = au_extra(); $out = [];
    foreach ($x['silent'] as $k) {
        if (!isset($x['since'][$k]) || ($k === 'gust' && in_array('wind', $x['silent'], true))) { continue; }
        $d = max(7, (int)floor((time() - $x['since'][$k]) / 86400));
        $out[] = [['baro' => 'Barometer', 'hum' => 'Humidity', 'wind' => 'Wind', 'gust' => 'Wind gust', 'rain' => 'Rain'][$k], ['wait', "No readings for $d days, so it is not shown"]];
    }
    return $out;
}

// the extra sensors for the Station page: [name, % received in the last 24 hours, the reading]. Else the plugin's four, with their names from the settings
function aw_sensors(): array
{
    global $SITE;
    $o = array_map(fn(array $s): array => [$s[0], $s[4], aw_f($s[1], $s[2], $s[3])], au_extra()['sensors']);
    if ($o) { return $o; }                                                 // named in weewx.conf, [WeewxAurora] [[Sensors]]
    for ($i = 1; $i <= 4; $i++) {
        $p = aw_n('owpct' . $i); $v = aw_n('ownow' . $i);
        if ($p === null && $v === null) { continue; }                      // not picked by the owner
        $o[] = [(string)(array_values($SITE['sensor_names'])[$i - 1] ?? 'Sensor ' . $i), $p, aw_f($v, 1, '°F')];
    }
    return $o;
}

// newest buoy reports from the National Data Buoy Center, asked for at most every 10 minutes and kept in aurora-buoys.json
function aw_buoys(): array
{
    global $SITE;
    $list = array_filter($SITE['buoys'], fn($v, $k): bool => is_string($v) && preg_match('/^\w{5}$/', (string)$k) === 1, ARRAY_FILTER_USE_BOTH);
    if (!$list) { return ['ok' => false]; }
    $keep = __DIR__ . '/aurora-buoys.json';
    $old = is_file($keep) ? json_decode((string)file_get_contents($keep), true) : null;
    if (is_array($old) && ($old['list'] ?? '') === implode(' ', array_keys($list)) && isset($old['tried']) && time() - $old['tried'] < 600) { return $old; }
    $rows = []; $at = [];
    $c = curl_init(getenv('AW_BUOYS') ?: 'https://www.ndbc.noaa.gov/data/latest_obs/latest_obs.txt');
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 9, CURLOPT_FOLLOWLOCATION => true, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => $SITE['agent']]);
    $t = curl_exec($c);
    if (is_string($t) && curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200 && str_starts_with($t, '#STN')) {
        foreach (explode("\n", $t) as $l) {
            $a = preg_split('/\s+/', trim($l));
            if (count($a) < 22 || !isset($list[$a[0]])) { continue; }
            $at[$a[0]] = [(float)$a[1], (float)$a[2]];
            $rows[$a[0]] = aw_buoy([gmmktime((int)$a[6], (int)$a[7], 0, (int)$a[4], (int)$a[5], (int)$a[3]), $a[17], $a[18], $a[8], $a[9], $a[10], $a[11], $a[12], $a[15], $a[16]]);
        }
    }
    if (!$rows) {
        if (is_array($old) && !empty($old['buoys'])) { $old['tried'] = time(); @file_put_contents($keep, json_encode($old), LOCK_EX); return $old; }
        return ['ok' => false];
    }
    $rows = aw_buoy_gaps($rows); $was = [];                                // where a buoy is, kept for when it sends nothing
    foreach (is_array($old) ? $old['buoys'] ?? [] : [] as $q) { $was[$q[0]] = $q[3] ?? null; }
    $out = [];
    $quiet = aw_buoy_quiet(array_map('strval', array_keys(array_diff_key($list, $rows))), is_array($old) && is_array($old['quiet'] ?? null) ? $old['quiet'] : []);
    foreach ($list as $id => $name) {
        if (!isset($rows[$id]) && ($quiet['b' . $id][1] ?? false)) { continue; }           // nothing for over a year: left out, until it sends something again
        $out[] = [(string)$id, $name, $rows[$id] ?? null, $at[$id] ?? $was[$id] ?? $SITE['buoy_map']['at'][$id] ?? null];
    }
    $out = ['ok' => true, 'tried' => time(), 'time' => time(), 'list' => implode(' ', array_keys($list)), 'buoys' => $out, 'quiet' => $quiet];
    @file_put_contents($keep, json_encode($out), LOCK_EX);
    return $out;
}

// Which of the silent buoys have sent nothing for over a year: ['b44039' => [when we looked, true]]. The Data Buoy Center lists the years each one has data for.
// Buoys on the Great Lakes are taken out of the water every winter, so a few silent months say nothing. The years of last year are complete in spring,
// so until April one year more is allowed. Each silent buoy is looked up once a week, two at a time. No answer, or no years at all: it stays, in gray
function aw_buoy_quiet(array $silent, array $had): array
{
    $keep = []; $n = 0; $y = (int)gmdate('Y') - ((int)gmdate('n') < 4 ? 2 : 1);
    foreach ($silent as $id) {
        $h = $had['b' . $id] ?? null; $h = is_array($h) && count($h) === 2 ? $h : null;
        if ($h !== null && time() - (int)$h[0] < 604800) { $keep['b' . $id] = $h; continue; }
        if ($h !== null) { $keep['b' . $id] = $h; }
        if (++$n > 2) { continue; }
        $c = curl_init((getenv('AW_BUOY_PAST') ?: 'https://www.ndbc.noaa.gov/station_history.php?station=') . strtolower($id));
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => true, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => $GLOBALS['SITE']['agent']]);
        $t = curl_exec($c);
        if (!is_string($t) || curl_getinfo($c, CURLINFO_RESPONSE_CODE) !== 200 || stripos($t, $id) === false) { continue; }
        preg_match_all('/' . preg_quote($id, '/') . 'h(\d{4})\.txt/i', $t, $m);
        $now = preg_match('~dir=data/stdmet/~', $t) === 1;                   // months of this year
        $keep['b' . $id] = [time(), !$now && $m[1] && max(array_map('intval', $m[1])) < $y];
    }
    return $keep;
}

// What a buoy's newest report leaves out (waves, trend and so on), from its own list of the past two hours.
// Those lists are long, newest line first, so only the first lines of each are read. Any trouble: the report stays as it was.
function aw_buoy_gaps(array $rows): array
{
    if (!function_exists('curl_multi_init')) { return $rows; }
    $base = getenv('AW_BUOY_LIST') ?: 'https://www.ndbc.noaa.gov/data/realtime2/';
    $all = curl_multi_init(); $H = []; $T = [];
    foreach ($rows as $id => $r) {
        if (!in_array(null, array_slice($r, 1), true) || time() - $r[0] > 21600) { continue; }
        $T[$id] = '';
        $h = curl_init($base . $id . '.txt');
        curl_setopt_array($h, [CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 7, CURLOPT_FOLLOWLOCATION => true, CURLOPT_RANGE => '0-2600', CURLOPT_USERAGENT => $GLOBALS['SITE']['agent'],
            CURLOPT_WRITEFUNCTION => function ($x, string $s) use (&$T, $id): int { $T[$id] .= $s; return strlen($T[$id]) > 2600 ? 0 : strlen($s); }]);
        curl_multi_add_handle($all, $h); $H[$id] = $h;
    }
    $end = microtime(true) + 8;
    do { $e = curl_multi_exec($all, $on); if ($on) { curl_multi_select($all, 0.3); } } while ($on && $e === CURLM_OK && microtime(true) < $end);
    foreach ($H as $id => $h) {
        curl_multi_remove_handle($all, $h);
        if (!str_starts_with($T[$id], '#YY')) { continue; }
        $L = explode("\n", $T[$id]); array_pop($L);                          // the last line may be cut off
        $r = $rows[$id];
        foreach ($L as $l) {
            $a = preg_split('/\s+/', trim($l));
            if (count($a) < 18 || !ctype_digit($a[0])) { continue; }
            $t = gmmktime((int)$a[3], (int)$a[4], 0, (int)$a[1], (int)$a[2], (int)$a[0]);
            if ($t > $r[0] + 7200 || $r[0] - $t > 7200) { continue; }
            // wind from, wind, gust, waves, seconds, barometer, air, water, trend
            $a = array_merge($a, ['MM']);
            foreach (aw_buoy([$t, $a[13], $a[14], $a[5], $a[6], $a[7], $a[8], $a[9], $a[12], $a[17]]) as $i => $v) { if ($i && ($r[$i] ?? null) === null) { $r[$i] = $v; } }
        }
        $rows[$id] = $r;
    }
    curl_multi_close($all);
    return $rows;
}
// one buoy report in our units: time, air, water, wind from, wind, gust, waves in feet, seconds between waves, barometer in inches, barometer change in 3 hours
function aw_buoy(array $x): array
{
    $n = fn(int $i): ?float => is_numeric($x[$i]) ? (float)$x[$i] : null;
    $c = fn(?float $v, float $k, int $d, float $add = 0): ?float => $v === null ? null : round($v * $k + $add, $d);
    return [(int)$x[0], $c($n(1), 1.8, 1, 32), $c($n(2), 1.8, 1, 32), $n(3), $c($n(4), 2.236936, 0), $c($n(5), 2.236936, 0), $c($n(6), 3.28084, 1), $n(7), $c($n(8), 0.02953, 2), $c($n(9), 0.02953, 2)];
}

// start of a season: 0 March equinox, 1 June solstice, 2 September equinox, 3 December solstice. Jean Meeus, Astronomical Algorithms, chapter 27; good to about a minute
function aw_season(int $year, int $k): int
{
    $P = [[2451623.80984, 365242.37404, 0.05169, -0.00411, -0.00057], [2451716.56767, 365241.62603, 0.00325, 0.00888, -0.00030],
        [2451810.21715, 365242.01767, -0.11575, 0.00337, 0.00078], [2451900.05952, 365242.74049, -0.06223, -0.00823, 0.00032]][$k];
    $y = ($year - 2000) / 1000;
    $j = $P[0] + $y * ($P[1] + $y * ($P[2] + $y * ($P[3] + $y * $P[4])));
    $t = ($j - 2451545.0) / 36525;
    $w = deg2rad(35999.373 * $t - 2.47);
    $s = 0.0;
    foreach ([[485, 324.96, 1934.136], [203, 337.23, 32964.467], [199, 342.08, 20.186], [182, 27.85, 445267.112], [156, 73.14, 45036.886], [136, 171.52, 22518.443],
        [77, 222.54, 65928.934], [74, 296.72, 3034.906], [70, 243.58, 9037.513], [58, 119.81, 33718.147], [52, 297.17, 150.678], [50, 21.02, 2281.226],
        [45, 247.54, 29929.562], [44, 325.15, 31555.956], [29, 60.93, 4443.417], [18, 155.12, 67555.328], [17, 288.79, 4562.452], [16, 198.04, 62894.029],
        [14, 199.76, 31436.921], [12, 95.39, 14577.848], [12, 287.11, 31931.756], [12, 320.81, 34777.259], [9, 227.73, 1222.114], [8, 15.45, 16859.074]] as [$a, $b, $c]) {
        $s += $a * cos(deg2rad($b + $c * $t));
    }
    $j += 0.00001 * $s / (1 + 0.0334 * cos($w) + 0.0007 * cos(2 * $w));
    return (int)round(($j - 2440587.5) * 86400 - 69);                      // 69 seconds between the astronomers' clock and ours
}
function aw_order(array $a): array
{
    usort($a, fn(array $x, array $y): int => ($x[1] ?? PHP_INT_MAX) <=> ($y[1] ?? PHP_INT_MAX));
    return $a;
}

// every day in the station's monthly reports (NOAA/NOAA-YYYY-MM.txt), for the daily, monthly and seasonal reports.
// Kept in aurora-almanac.json and read again only when one of the reports has changed.
// heating degree days since July 1: the months that are over, from the station's own monthly reports, and this month so far.
// A station that began later says since which month
function aw_heating(): array
{
    global $AWroot;
    $y = (int)date('Y') - ((int)date('n') < 7 ? 1 : 0); $sum = aw_n('hddmonth'); $since = 'July 1'; $gap = false; $any = false;
    for ($t = mktime(12, 0, 0, 7, 1, $y); date('Y-m', $t) < date('Y-m'); $t = strtotime('+1 month', $t)) {
        $v = null; $f = $AWroot . '/NOAA/NOAA-' . date('Y-m', $t) . '.txt';
        foreach (is_file($f) ? explode("\n", (string)file_get_contents($f)) : [] as $l) {     // the line for the whole month, as in aw_almanac()
            $a = preg_split('/\s+/', trim($l));
            if (count($a) >= 11 && preg_match('/^-?\d+\.\d$/', $a[0]) && preg_match('/^\d\d$/', $a[2]) && preg_match('/^\d\d$/', $a[4]) && is_numeric($a[5])) { $v = (float)$a[5]; }
        }
        foreach (aw_almanac()['old'][date('Y-m', $t)] ?? [] as $d) {                          // the days before WeeWX started, from the older report
            foreach (aw_almanac()['months'][date('Y-m', $t)] as $r) { if ($r[0] === $d && $r[7] !== null) { $v = ($v ?? 0.0) + $r[7]; } }
        }
        if ($v === null) { $gap = $gap || $any; if (!$any) { $since = date('F', strtotime('+1 month', $t)); } continue; }
        $any = true; $sum = $sum === null ? null : $sum + $v;
    }
    return ['Heating since ' . $since, $gap ? null : aw_f($sum, 1)];                    // a month missing in between: no total is better than a wrong one
}

function aw_almanac(): array
{
    global $AWroot, $SITE;
    $files = glob($AWroot . '/NOAA/NOAA-[0-9][0-9][0-9][0-9]-[0-9][0-9].txt') ?: [];
    if (!$files) { return ['ok' => false]; }
    clearstatcache();
    // the month in which WeeWX started can have a second, older report, under a name of its own. It gives the days that WeeWX does not have
    $more = glob($AWroot . '/NOAA/older-[0-9][0-9][0-9][0-9]-[0-9][0-9].txt') ?: []; $years = glob($AWroot . '/NOAA/NOAA-[0-9][0-9][0-9][0-9].txt') ?: [];
    $new = max(array_map(fn(string $f): int => (int)filemtime($f), $files));
    $mark = 'v4 ' . $SITE['max_gust'] . ' ' . count($files) . ' ' . $new . ' ' . count($more) . ' ' . count($years) . ' ' . max(array_map(fn(string $f): int => (int)filemtime($f), [...$more, ...$years, $files[0]]));
    $keep = __DIR__ . '/aurora-almanac.json';
    $old = is_file($keep) ? json_decode((string)file_get_contents($keep), true) : null;
    if (is_array($old) && ($old['mark'] ?? '') === $mark) { return $old; }
    $all = []; $rain = [];
    $n = fn(?string $v): ?float => $v !== null && is_numeric($v) ? (float)$v : null;
    $late = []; $older = [];
    foreach ([...$files, ...$more] as $f) {
        if (!preg_match('/(NOAA|older)-(\d{4})-(\d\d)\.txt$/', $f, $k)) { continue; }
        $days = []; $ym = $k[2] . '-' . $k[3]; $second = $k[1] === 'older';
        foreach (explode("\n", (string)file_get_contents($f)) as $l) {
            $a = preg_split('/\s+/', trim($l));
            // the last line, for the whole month: mean, high, day, low, day, heating, cooling, rain. Adding up rounded days can be a hundredth off
            if (count($a) >= 11 && preg_match('/^-?\d+\.\d$/', $a[0]) && preg_match('/^\d\d$/', $a[2]) && preg_match('/^\d\d$/', $a[4]) && $n($a[7]) !== null) { if (!$second) { $rain[$ym] = $n($a[7]); } continue; }
            // day, mean, high, time, low, time, heating, cooling, rain, wind, gust, time, direction
            if (count($a) < 12 || !preg_match('/^\d\d$/', $a[0]) || !preg_match('/^\d\d:\d\d$/', $a[3]) || !preg_match('/^\d\d:\d\d$/', $a[5])) { continue; }
            $g = $n($a[10]);
            $days[] = [(int)$a[0], $n($a[2]), $n($a[1]), $n($a[4]), $n($a[8]), $n($a[9]), $g !== null && $g > $SITE['max_gust'] ? null : $g, $n($a[6]), $n($a[7])];
        }
        if ($days && $second) { $late[$ym] = $days; } elseif ($days) { $all[$ym] = $days; }
    }
    foreach ($late as $ym => $days) {
        $have = array_column($all[$ym] ?? [], 0); $add = array_values(array_filter($days, fn(array $d): bool => !in_array($d[0], $have, true)));
        if (!$add || empty($all[$ym])) { continue; }                                          // empty: WeeWX's own report is not here (yet)
        $all[$ym] = [...$all[$ym], ...$add]; usort($all[$ym], fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $older[$ym] = array_column($add, 0);
        if (isset($rain[$ym])) { $rain[$ym] = round($rain[$ym] + array_sum(array_column($add, 4)), 2); }
    }
    if (!$all) { return ['ok' => false]; }
    ksort($all);
    $out = ['ok' => true, 'mark' => $mark, 'updated' => $new, 'fields' => 'day high mean low rain wind gust heating cooling', 'months' => $all, 'rain' => $rain, 'old' => $older, 'fill' => aw_fill($all, $rain, $older)];
    @file_put_contents($keep, json_encode($out), LOCK_EX);
    return $out;
}

// The Years page and the graphs by month read the report of each year. A month that is not in there (the owner gave only monthly reports, or WeeWX started
// later that year) is added up here from its days, and so is the month in which WeeWX started: ['2026' => ['10' => [...]]], with the names that months() in aurora-pages.js uses
function aw_fill(array $all, array $rain, array $older): array
{
    global $AWroot; $out = []; $had = [];
    foreach ($all as $ym => $L) {
        [$y, $m] = explode('-', (string)$ym);
        if (!isset($had[$y])) {
            $f = $AWroot . '/NOAA/NOAA-' . $y . '.txt'; $had[$y] = [];
            preg_match_all('/^[ \t]*' . $y . '[ \t]+(\d\d)[ \t]+\S+[ \t]+\S+[ \t]+-?\d/m', is_file($f) ? (string)file_get_contents($f) : '', $q); $had[$y] = array_flip($q[1]);
        }
        if ((isset($had[$y][$m]) && !isset($older[$ym])) || $ym > date('Y-m')) { continue; }
        $o = ['mx' => null, 'mn' => null, 'avg' => null, 'wind' => null]; $c = fn(int $i): array => array_filter(array_column($L, $i, 0), fn(mixed $v): bool => $v !== null);
        foreach (['mx' => 1, 'mn' => 3, 'avg' => 2, 'wind' => 5] as $k => $i) { $v = $c($i); if ($v) { $o[$k] = round(array_sum($v) / count($v), 1); } }
        foreach (['hi' => [1, 'hid', 1], 'lo' => [3, 'lod', -1], 'max' => [4, 'maxd', 1], 'gust' => [6, 'gd', 1]] as $k => [$i, $at, $s]) {
            $v = $c($i); $o[$k] = $v ? ($s > 0 ? max($v) : min($v)) : null; if ($v) { $o[$at] = array_search($o[$k], $v, true); }
        }
        $o['hot'] = count(array_filter($c(1), fn(float $v): bool => $v >= 90)); $o['cold'] = count(array_filter($c(3), fn(float $v): bool => $v <= 32)); $o['zero'] = count(array_filter($c(3), fn(float $v): bool => $v <= 0));
        $o['rain'] = $c(4) ? round($rain[$ym] ?? array_sum($c(4)), 2) : null; $o['wet'] = $c(4) ? count(array_filter($c(4), fn(float $v): bool => $v >= 0.005)) : null;
        $out[$y][(int)$m] = $o;
    }
    return $out;
}

// today so far, from the same tags as the front page. The station's report only gets a line for a day when that day is over.
function aw_today(array $out): array
{
    global $SITE;
    $hi = aw_n('maxtemp'); $lo = aw_n('mintemp'); $avg = aw_n('avtempsincemidnight');
    if (empty($out['ok']) || $hi === null || $lo === null || aw_n('time_hour') === null) { return $out; }
    if (sprintf('%d-%d-%d', aw_n('date_year'), aw_n('date_month'), aw_n('date_day')) !== date('Y-n-j')) { return $out; }
    $k = date('Y-m'); $day = (int)date('j');
    $hours = aw_n('time_hour') + (aw_n('time_minute') ?? 0) / 60;
    $run = aw_n('windruntoday'); $g = aw_n('maxgst');
    $row = [$day, $hi, $avg, $lo, aw_n('dayrn'), $run !== null && $hours >= 0.25 ? round($run / $hours, 1) : null, $g !== null && $g > $SITE['max_gust'] ? null : $g,
        $avg === null ? null : round(max(0, 65 - $avg), 1), $avg === null ? null : round(max(0, $avg - 65), 1), $run];
    $days = array_values(array_filter($out['months'][$k] ?? [], fn(array $d): bool => $d[0] !== $day));
    $days[] = $row;
    $out['months'][$k] = $days;
    if (aw_n('monthrn') !== null) { $out['rain'][$k] = aw_n('monthrn'); }
    if (aw_n('yearrn') !== null) { $out['yearrain'] = [(int)date('Y'), aw_n('yearrn')]; }
    $out['updated'] = max((int)$out['updated'], (int)mktime((int)aw_n('time_hour'), (int)aw_n('time_minute'), 0));
    return $out;
}

// average wind of this month and this year, from every day in the monthly reports plus today so far (the station's own two numbers are rounded to whole mph)
function aw_avgwind(): array
{
    $a = aw_today(aw_almanac());
    if (empty($a['ok'])) { return [null, null]; }
    $s = [[0.0, 0.0], [0.0, 0.0]];
    foreach ($a['months'] as $k => $days) {
        if (!str_starts_with((string)$k, date('Y-'))) { continue; }
        foreach ($days as $d) {
            if (!isset($d[5])) { continue; }
            $w = $k === date('Y-m') && $d[0] === (int)date('j') ? max(0.01, ((int)date('G') + (int)date('i') / 60) / 24) : 1.0;     // today counts for the hours it has had
            $s[1][0] += $d[5] * $w; $s[1][1] += $w;
            if ($k === date('Y-m')) { $s[0][0] += $d[5] * $w; $s[0][1] += $w; }
        }
    }
    return array_map(fn(array $x): ?float => $x[1] >= 1 ? $x[0] / $x[1] : null, $s);
}

// today, this month and this year so far, for the pages made from the station's reports: those only hold days that are over.
// Nothing while the tags still belong to yesterday (the first minutes after midnight)
function aw_sofar(): ?array
{
    global $SITE;
    if (aw_n('maxtemp') === null || aw_n('monthrn') === null || aw_n('yearrn') === null) { return null; }
    if (sprintf('%d-%d-%d', aw_n('date_year'), aw_n('date_month'), aw_n('date_day')) !== date('Y-n-j')) { return null; }
    $t = fn(string $n): ?string => aw_time($n) === null ? null : date('H:i', (int)strtotime((string)aw_time($n)));
    $hours = (aw_n('time_hour') ?? 0) + (aw_n('time_minute') ?? 0) / 60; $run = aw_n('windruntoday'); $g = aw_n('maxgst');
    return ['y' => (int)date('Y'), 'm' => (int)date('n'), 'd' => (int)date('j'),
        'hi' => aw_n('maxtemp'), 'hit' => $t('maxtempt'), 'lo' => aw_n('mintemp'), 'lot' => $t('mintempt'), 'avg' => aw_n('avtempsincemidnight'), 'rain' => aw_n('dayrn'),
        'wind' => $run !== null && $hours >= 0.25 ? round($run / $hours, 1) : null, 'gust' => $g !== null && $g > $SITE['max_gust'] ? null : $g, 'gt' => $t('maxgstt'),
        'month' => ['rain' => aw_n('monthrn'), 'wet' => aw_n('dayswithrain'), 'avg' => aw_n('monthtodateavtemp')],
        'year' => ['rain' => aw_n('yearrn'), 'wet' => aw_n('dayswithrainyear'), 'avg' => aw_n('yeartodateavtemp')]];
}

// The next moonrise or moonset, with the day it is on. WeeWX sends the date beside the time (12/26/2026)
function aw_moonday(string $name): ?string
{
    $time = aw_time($name); $d = aw_t($name . 'date');
    if ($time === null || $d === null || !preg_match('!^(\d{1,2})/(\d{1,2})/(\d{4})$!', $d, $m)) { return $time; }
    [$dy, $mo] = aw_g('datefmt') === 'd/m/y' ? [(int)$m[1], (int)$m[2]] : [(int)$m[2], (int)$m[1]];
    if (!checkdate($mo, $dy, (int)$m[3])) { return $time; }
    $x = mktime(12, 0, 0, $mo, $dy, (int)$m[3]);
    return $time . match ((int)round(($x - mktime(12, 0, 0)) / 86400)) { 0 => ' today', 1 => ' tomorrow', default => date(' D', $x) };
}
