<?php
// setup.php - reads the owner's settings and draws the parts every page shares (top banner, menu, bottom line).
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.6.3   29-Dec-2026
// Revision history
//   0.6.3  29-Dec-2026  same as 0.6.2, the number goes along with the release
//   0.6.2  29-Dec-2026  same as 0.6.1, the number goes along with the release
//   0.6.1  28-Dec-2026  since when a sensor is silent
//   0.6.0  28-Dec-2026  snowfall for every station (aurora-snow.php); readings that have been silent for 7 days are left out
//   0.5.0  28-Dec-2026  the "More" menu; the check that today's highs and lows can be believed, for the record alerts; NOAA's normals in the credits; Aurora's own maker is named
//   0.4.5  28-Dec-2026  NOAA Weather Radio with every station that is playing (radio-part.php)
//   0.4.4  28-Dec-2026  the closest official air quality is filled in by itself; everybody whose work or numbers are used is named, on every website
//   0.4.3  28-Dec-2026  the closest NOAA Weather Radio station is filled in by itself
//   0.4.1  27-Dec-2026  the owner's own pages can have a button in the menu
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
// The settings themselves are in aurora-settings.php, one folder up. Nothing about a place belongs in this file.
declare(strict_types=1);

require_once __DIR__ . '/aurora-snow.php';

if (PHP_VERSION_ID < 80300) { au_stop('This website needs PHP 8.3 or newer', 'The web host is using PHP ' . PHP_VERSION . '. Please choose PHP 8.3 or newer in the host\'s control panel.'); }

// every setting and what it is when the owner leaves it out. Blank or false = not shown at all.
const AU_DEFAULTS = [
    'name' => '', 'place' => '', 'motto' => '', 'address' => '', 'banner_photo' => '', 'banner_photo_words' => '',
    'town' => '', 'state' => '', 'latitude' => null, 'longitude' => null, 'elevation_ft' => null, 'timezone' => '',
    'airport' => '', 'radar' => '', 'radar_name' => '', 'satellite' => '', 'other_places' => [],
    'max_gust' => 120, 'snow' => false, 'snow_from' => '', 'snow_key' => '', 'snow_salt' => '',
    'webcam' => '', 'webcam_video' => '', 'webcam_words' => '',
    'airports' => [], 'buoys' => [], 'buoy_map' => [], 'madis_id' => '', 'sensor_names' => [], 'sensor_title' => 'Extra sensors', 'sensors_on_front' => true,
    'about' => '', 'about_more' => [], 'thanks' => '', 'contact_form' => '', 'radio_words' => '',
    'tip_link' => '', 'contact_link' => '', 'radio_link' => '', 'radio_name' => '', 'radio_auto' => true, 'own_pages' => [], 'base' => '',
];

function au_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// the address of a picture or file of the owner's: a full address stays as it is, anything else is in the website's folder
function au_src(array $s, string $f): string { return preg_match('#^(https?:)?/#', $f) ? $f : $s['base'] . $f; }

// a picture that changes: a new number each time, so that no browser shows an old one
function au_bust(string $u): string { return $u . (str_contains($u, '?') ? '&' : '?') . 't=' . time(); }

// the owner's own words: a blank line starts a new paragraph, and [words](https://address) makes a link
function au_words(string $t): string
{
    $o = '';
    foreach (preg_split('/\n\s*\n/', trim($t)) ?: [] as $p) {
        $o .= '<p>' . preg_replace('~\[([^\]\n]+)\]\(((?:https?://|mailto:|/)[^\s)]+)\)~', '<a href="$2" rel="noopener">$1</a>', au_h(trim($p))) . '</p>';
    }
    return $o;
}

function au_stop(string $title, string $text): never
{
    if (!headers_sent()) { http_response_code(503); header('Retry-After: 600'); header('Content-Type: text/html; charset=utf-8'); }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . au_h($title) . '</title></head>'
        . '<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#04122a;color:#eaf2ff;font:20px/1.5 system-ui,sans-serif;text-align:center"><main style="padding:24px;max-width:640px"><h1 style="font-size:32px;margin:0 0 10px">'
        . au_h($title) . '</h1><p>' . au_h($text) . '</p></main></body></html>';
    exit;
}

// the settings, checked once per visit. $quiet: hand back null when something is wrong, for scripts that answer with data instead of a page
function au_settings(bool $quiet = false): ?array
{
    static $S = null;
    if ($S !== null) { return $S; }
    $f = dirname(__DIR__) . '/aurora-settings.php';
    $in = null;
    if (is_file($f)) { try { $in = include $f; } catch (\Throwable $e) { $in = null; } }
    $bad = [];
    if (!is_array($in)) {
        if ($quiet) { return null; }
        au_stop('Almost ready', is_file($f) ? 'The settings file, aurora-settings.php, has a mistake in it.' : 'The settings file, aurora-settings.php, is not here yet. Copy aurora-settings.sample.php to that name and fill it in.');
    }
    $s = array_merge(AU_DEFAULTS, $in);
    $f = dirname(__DIR__) . '/aurora-own-settings.php';                    // optional: settings the setup does not ask for. They win
    if (is_file($f)) { try { $own = include $f; if (is_array($own)) { $s = array_merge($s, $own); } } catch (\Throwable $e) { $bad[] = 'aurora-own-settings.php'; } }
    foreach (['name', 'town', 'state', 'timezone'] as $k) { if (!is_string($s[$k]) || trim($s[$k]) === '') { $bad[] = $k; } }
    if (!is_numeric($s['latitude']) || abs((float)$s['latitude']) > 90 || (float)$s['latitude'] === 0.0) { $bad[] = 'latitude'; }
    if (!is_numeric($s['longitude']) || abs((float)$s['longitude']) > 180 || (float)$s['longitude'] === 0.0) { $bad[] = 'longitude'; }
    if (!in_array('timezone', $bad, true) && !in_array($s['timezone'], timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) { $bad[] = 'timezone'; }
    if ($bad) {
        if ($quiet) { return null; }
        au_stop('Almost ready', 'These settings in aurora-settings.php are missing or not right: ' . implode(', ', $bad) . '.');
    }
    $s['latitude'] = (float)$s['latitude']; $s['longitude'] = (float)$s['longitude'];
    if ($s['place'] === '') { $s['place'] = $s['town'] . ', ' . $s['state']; }
    date_default_timezone_set($s['timezone']);
    // Visitors' browsers get a rounded location (within about a mile), never the station's exact spot. That is close enough for forecasts and the map.
    $s['point'] = sprintf('%.2f,%.2f', $s['latitude'], $s['longitude']);
    $s['agent'] = 'Aurora for WeeWX/' . au_version() . ($s['address'] !== '' ? ' (' . $s['address'] . ')' : '');
    if ($s['base'] === '') { $s['base'] = au_base(); }
    if (!in_array($s['snow'], ['auto', 'hand'], true)) { $s['snow'] = false; }
    if ($s['snow'] && $s['snow_from'] === '') { $s['snow_from'] = $s['snow'] === 'hand' ? 'this station' : (string)(as_file('snow.json')['name'] ?? ''); }
    foreach (['own_pages', 'about_more', 'airports', 'buoys', 'buoy_map', 'sensor_names', 'other_places'] as $k) { if (!is_array($s[$k])) { $s[$k] = []; } }
    if (!$s['airports'] && $s['airport'] !== '') { $s['airports'] = [$s['airport'] => $s['town'] . ', ' . $s['state']]; }
    if ($s['contact_form'] !== '' && $s['contact_link'] === '') { $s['contact_link'] = $s['base'] . 'aurora/station.php#t-contact'; }
    if ($s['radio_link'] === '' && $s['radio_auto'] && ($r = au_extra()['radio'])) {      // the owner's own radio always wins
        $s['radio_link'] = $r['link'];
        if ($s['radio_name'] === '') { $s['radio_name'] = 'NOAA Weather Radio, ' . $r['name']; }
        if ($s['radio_words'] === '') {
            $s['radio_words'] = $r['call'] . ($r['freq'] !== '' ? ', ' . $r['freq'] . ' MHz' : '') . ', about ' . $r['miles'] . ' miles away.' . ($r['local'] ? '' : ' May not include warnings for your area.')
                . "\n\nThe sound comes from a volunteer on [wxradio.org](https://wxradio.org/).";
        }
    }
    return $S = $s;
}

// aurora-extra.json, the small file our WeeWX add-on sends: the storm total, the owner's extra sensors, reception and battery.
// When it is more than 30 minutes old every number in it is blanked, so the pages show "--" and never an old reading as if it were new.
// The sensors keep their names. No file, or a broken one: no numbers and no sensors.
function au_extra(): array
{
    static $x = null;
    if ($x !== null) { return $x; }
    $f = dirname(__DIR__) . '/aurora-extra.json';
    $j = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
    if (!is_array($j)) { $j = []; }
    $on = is_numeric($j['time'] ?? null) && abs(time() - $j['time']) <= 1800;
    $n = fn(mixed $v): ?float => $on && is_numeric($v) ? (float)$v : null;
    $x = ['storm' => $n($j['storm'] ?? null), 'reception' => $n($j['reception'] ?? null), 'battery' => $on && in_array($j['battery'] ?? null, ['OK', 'Low'], true) ? $j['battery'] : null,
        'software' => is_string($j['software'] ?? null) ? $j['software'] : null,
        'latest' => is_string($j['aurora_latest'] ?? null) && preg_match('/^\d+(\.\d+){1,3}$/', $j['aurora_latest']) ? $j['aurora_latest'] : null,      // the newest release of Aurora, looked up once a day by the WeeWX computer
        'newest' => array_filter(is_array($j['newest'] ?? null) ? $j['newest'] : [], fn(mixed $v): bool => is_string($v) && preg_match('/^\d+(\.\d+){1,3}$/', $v) === 1),              // the same for WeeWX and the driver
        'news' => array_values(array_filter(is_array($j['aurora_news'] ?? null) ? $j['aurora_news'] : [], 'is_string')),               // what is new in it, plain lines
        'station' => is_string($j['station'] ?? null) ? $j['station'] : null, 'driver' => is_string($j['driver'] ?? null) ? $j['driver'] : null,
        'silent' => array_values(array_intersect(['baro', 'hum', 'wind', 'gust', 'rain'], is_array($j['silent'] ?? null) ? $j['silent'] : [])),        // no value for 7 days: left out everywhere until one comes in
        'since' => array_map('intval', array_filter(is_array($j['silent_since'] ?? null) ? $j['silent_since'] : [], fn(mixed $v): bool => is_numeric($v) && $v > 0)),        // when each of those last had one
        'radio' => null, 'air' => null, 'sure' => null, 'sensors' => []];
    $q = $j['sure'] ?? null;                                                // today's highs and lows that other readings agree with
    if ($on && is_array($q) && is_string($q['day'] ?? null)) { $x['sure'] = ['day' => $q['day']] + array_map($n, array_intersect_key($q, ['hi' => 0, 'lo' => 0, 'gust' => 0, 'rain' => 0])); }
    $r = $j['radio'] ?? null;                                               // looked up once a week, so it stays when the numbers are old
    if (is_array($r) && is_string($r['link'] ?? null) && preg_match('#^https://wxradio\.org/[\w./%-]+$#D', $r['link']) && is_string($r['name'] ?? null) && $r['name'] !== '' && is_string($r['call'] ?? null) && is_numeric($r['miles'] ?? null)) {
        $x['radio'] = ['link' => $r['link'], 'name' => $r['name'], 'call' => $r['call'], 'freq' => is_numeric($r['freq'] ?? null) ? (string)$r['freq'] : '', 'miles' => (int)$r['miles'], 'local' => ($r['local'] ?? false) === true];
    }
    $a = $j['air'] ?? null;                                                 // official air quality, looked up every half hour. After 6 hours it is not "now" any more
    if (is_array($a) && is_string($a['area'] ?? null) && $a['area'] !== '' && is_numeric($a['time'] ?? null) && time() - $a['time'] <= 21600) {
        $v = fn(string $k): ?int => is_numeric($a[$k] ?? null) && $a[$k] >= 0 && $a[$k] <= 500 ? (int)$a[$k] : null;
        $v = [$v('pm25'), $v('pm10'), $v('o3')]; $on = array_filter($v, 'is_int');
        if ($on) {
            $x['air'] = ['aqi' => max($on), 'v' => $v, 'area' => $a['area'] . (is_string($a['state'] ?? null) && $a['state'] !== '' ? ', ' . $a['state'] : ''), 'miles' => (int)($a['miles'] ?? 0),
                'source' => is_string($a['source'] ?? null) ? $a['source'] : '', 'time' => (int)$a['time']];
        }
    }
    foreach (is_array($j['sensors'] ?? null) ? $j['sensors'] : [] as $s) {
        if (!is_array($s) || !is_string($s['name'] ?? null) || $s['name'] === '') { continue; }
        $x['sensors'][] = [$s['name'], $n($s['value'] ?? null), max(0, min(3, (int)($s['digits'] ?? 1))), is_string($s['unit'] ?? null) ? $s['unit'] : '', $n($s['received'] ?? null)];
    }
    return $x;
}

function au_version(): string
{
    static $v = null;
    return $v ??= preg_replace('/[^\w.\-]/', '', (string)@file_get_contents(__DIR__ . '/VERSION')) ?: '0';
}

// the folder the website is in, as a visitor's browser sees it: "/" or "/weather/"
function au_base(): string
{
    $root = str_replace('\\', '/', (string)realpath(dirname(__DIR__)));
    $file = str_replace('\\', '/', (string)realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')));
    $name = (string)($_SERVER['SCRIPT_NAME'] ?? '');
    if ($root !== '' && str_starts_with($file, $root . '/')) {
        $rel = substr($file, strlen($root));                                // "/aurora/graphs.php"
        if (str_ends_with($name, $rel)) { return substr($name, 0, -strlen($rel)) . '/'; }
    }
    return '/';
}

// the first year with a monthly report on file, for the lists of years
function au_first_year(): int
{
    $y = (int)date('Y');
    foreach (glob(dirname(__DIR__) . '/NOAA/NOAA-[12][0-9][0-9][0-9]-[0-9][0-9].txt') ?: [] as $f) { if (filesize($f) > 200) { $y = min($y, (int)substr(basename($f), 5, 4)); } }                // not the empty one that undo leaves
    return $y;
}

// what the page scripts need to know. The exact location and anything private stay out of here
function au_js(array $s): string
{
    $places = [];
    foreach (is_array($s['other_places']) ? $s['other_places'] : [] as $n => $p) { if (is_string($p) && preg_match('/^-?\d+(\.\d+)?,-?\d+(\.\d+)?$/', $p)) { $places[] = [(string)$n, $p]; } }
    $c = ['base' => $s['base'], 'version' => au_version(), 'name' => $s['name'], 'town' => $s['town'], 'state' => $s['state'], 'point' => $s['point'], 'tz' => $s['timezone'], 'first' => au_first_year(),
        'airport' => $s['airport'], 'places' => $places, 'radar' => strtoupper($s['radar']), 'radarName' => $s['radar_name'], 'sat' => strtolower($s['satellite']), 'maxGust' => (float)$s['max_gust'],
        'webcam' => $s['webcam'] === '' ? '' : au_src($s, $s['webcam']), 'video' => $s['webcam_video'] === '' ? '' : au_src($s, $s['webcam_video']), 'airports' => array_map(fn(string $k, string $v): array => [$k, $v], array_map('strval', array_keys($s['airports'])), array_values($s['airports'])),
        'buoyMap' => $s['buoys'] && $s['buoy_map'] ? array_merge($s['buoy_map'], ['picture' => au_src($s, (string)($s['buoy_map']['picture'] ?? ''))]) : null, 'sensors' => $s['sensor_title'], 'form' => $s['contact_form'] === '' ? '' : au_src($s, $s['contact_form']),
        'extra' => $s['sensors_on_front'] && au_extra()['sensors'], 'snow' => $s['snow'] ? ($s['snow_from'] ?: $s['town']) : '', 'off' => au_extra()['silent']];
    return '<script>window.AURORA=' . json_encode($c, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . ';</script>';
}

function au_no_store(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

// the top of the <head>. $phone: the phone version has its own fonts and no "Phone version" button
function au_head(array $s, string $title, string $words, string $path, bool $phone = false): string
{
    $b = $s['base']; $u = rtrim($s['address'], '/');
    $o = '<meta charset="utf-8">' . "\n" . '<meta name="viewport" content="width=device-width,initial-scale=1' . ($phone ? ',viewport-fit=cover' : '') . '">' . "\n" . '<meta name="theme-color" content="#04122a">' . "\n" . au_js($s) . "\n";
    if (!$phone) { $o .= '<script src="' . au_h($b) . 'aurora/aurora-full.js?v=' . au_version() . '"></script>' . "\n"; }
    $o .= '<title>' . au_h($title) . '</title>' . "\n" . '<meta name="description" content="' . au_h($words) . '">' . "\n";
    if ($u !== '') { $o .= '<link rel="canonical" href="' . au_h($u . '/' . $path) . '">' . "\n"; }
    return $o . '<link rel="icon" href="' . au_h($b) . 'favicon.ico" sizes="32x32"><link rel="icon" href="' . au_h($b) . 'aurora/icon.svg" type="image/svg+xml">' . "\n"
        . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Exo+2:wght@300;400;600;700&amp;family=Red+Hat+Display:wght@700;800&amp;display=swap">' . "\n";
}

// the parts of the More page, in the order of the menu. Only what this website has
function au_more(array $s): array
{
    $o = [];
    if (au_has_radio($s)) { $o['radio'] = 'NOAA Radio'; }
    if ($s['airports']) { $o['airports'] = 'Airport Weather'; }
    if ($s['buoys']) { $o['buoys'] = 'Ocean Buoys'; }
    return $o + ['earthquakes' => 'Earthquakes', 'sky' => 'Sun and Moon'];
}

// the colored banner and the menu. $page: which menu button is lit. $extra: put between the two (the main page's alert bars)
function au_top(array $s, string $page, string $extra = ''): string
{
    $b = au_h($s['base']); $photo = '';
    if ($s['banner_photo'] !== '') {
        $photo = '<div class="bp"><img src="' . au_h(au_src($s, $s['banner_photo'])) . '" alt="' . au_h($s['banner_photo_words']) . '"></div>';
    }
    $o = '<header class="hdr"><a class="bn' . ($photo === '' ? ' np' : '') . '" href="' . ($page === 'now' ? '#top' : $b) . '"><div class="bw"><div class="b1">' . au_h($s['name']) . '</div><div class="b2">' . au_h($s['place']) . '</div>'
        . ($s['motto'] !== '' ? '<div class="b3">' . au_h($s['motto']) . '</div>' : '') . '</div>' . $photo . '</a>' . $extra . '<div class="mn"><nav class="n" aria-label="Main">';
    foreach (['now' => ['Now', ''], 'radar' => ['Radar', 'aurora/radar.php'], 'forecast' => ['Forecast', 'aurora/forecast.php'], 'webcam' => ['Webcam', 'aurora/webcam.php'],
        'graphs' => ['Graphs', 'aurora/graphs.php'], 'records' => ['Records', 'aurora/records.php'], 'station' => ['Station', 'aurora/station.php']] as $k => [$t, $h]) {
        if ($k === 'webcam' && $s['webcam'] === '') { continue; }          // no webcam: no button
        $o .= '<a href="' . $b . $h . '"' . ($k === $page ? ' aria-current="page"' : '') . '>' . $t . ($k === 'station' ? as_dot($s) : '') . '</a>';
    }
    $m = ''; $on = $page === 'more';                                        // the pull-down: the parts of the More page, then the owner's own pages
    foreach (au_more($s) as $k => $t) { $m .= '<a href="' . $b . 'aurora/more.php#t-' . $k . '">' . ($k === 'radio' ? '<img src="' . $b . 'aurora/radio-icon.svg?v=' . au_version() . '" alt="">' : '') . $t . '</a>'; }
    foreach ($s['own_pages'] as $t => $h) { if (is_string($h) && $h !== '') { $on = $on || $h === $page; $m .= '<a href="' . au_h(au_src($s, $h)) . '"' . ($h === $page ? ' aria-current="page"' : '') . '>' . au_h((string)$t) . '</a>'; } }
    return $o . '<details class="md"><summary' . ($on ? ' class="on"' : '') . '>More<i aria-hidden="true"></i></summary><div class="mp">' . $m . '</div></details></nav></div></header>';
}

// where visitors can get the source code. The plugin's license asks for this link, so please keep it. Not public yet: blank = no link
const AU_SOURCE = '';

// who made Aurora: a box of its own on the About page and on the phone's More screen, and a line at the bottom of every page. Please keep it
const AU_HOME = 'https://www.auburnweatherlive.com/';
function au_maker(array $s): string
{
    $mine = preg_match('#^https?://(www\.)?auburnweatherlive\.com(/|$)#i', $s['address']) === 1;       // no "see his own station" on that station itself
    return '<p>This website runs on Aurora for WeeWX, designed and created by <b>John Bonzey</b> of Auburn, Massachusetts.' . ($mine ? '' : ' See his own station at <a href="' . AU_HOME . '" rel="noopener">auburnweatherlive.com</a>.') . '</p>';
}
function au_by(): string { return '<a href="' . AU_HOME . '" rel="noopener">Aurora for WeeWX by John Bonzey</a>'; }

// whose work and whose numbers this website stands on: on the About page and on the phone's More screen. The first one is about the plugin
// this was made from; its license asks that the names stay. Please keep all of them. A source that this website does not use is left out
function au_credits(array $s): string
{
    $l = fn(string $u, string $t): string => '<a href="' . $u . '" rel="noopener">' . $t . '</a>';
    $o = ['The readings are collected by ' . $l('https://www.weewx.com/', 'WeeWX') . '. The WeeWX plugin behind this site was made from ' . $l('https://github.com/ktrue/weewx-saratoga', 'weewx-saratoga')
        . ', written by Gary Roderick and kept up by Ken True of ' . $l('https://saratoga-weather.org/', 'Saratoga-Weather.org') . '.'];
    $a = au_extra()['air'];
    if ($a) {
        $o[] = '<b>Air quality:</b> ' . $l('https://www.airnow.gov/', 'EPA AirNow') . ($a['source'] !== '' ? ' and ' . au_h($a['source']) : '') . '. Preliminary readings for ' . au_h($a['area']) . '.';
    }
    if (is_file(dirname(__DIR__) . '/cache/uv-forecast.txt')) { $o[] = '<b>UV forecast:</b> ' . $l('https://www.temis.nl/uvradiation/', 'TEMIS') . ', the Netherlands.'; }
    $w = is_file(__DIR__ . '/normals.json') ? json_decode((string)file_get_contents(__DIR__ . '/normals.json'), true) : null;
    if (is_string($w['name'] ?? null)) { $o[] = '<b>Normals:</b> NOAA, 1991 to 2020, for ' . au_h($w['name']) . ', about ' . (int)($w['miles'] ?? 0) . ' miles away, from the ' . $l('https://www.rcc-acis.org/', 'Regional Climate Centers') . '. Records are always this station\'s own.'; }
    $w = $s['snow'] === 'auto' ? as_all($s) : null;
    if ($w) { $o[] = '<b>Snowfall:</b> ' . au_h($w['name']) . ', a station of the National Weather Service, from the ' . $l('https://www.rcc-acis.org/', 'Regional Climate Centers') . '.' . ($w['today'] !== 'nothing' ? ' Today\'s snow: spotters of the National Weather Service, partly through the ' . $l('https://mesonet.agron.iastate.edu/', 'Iowa Environmental Mesonet') . '.' : ''); }
    $o[] = '<b>Forecasts and alerts:</b> National Weather Service. <b>Radar and USA extremes:</b> NOAA.' . ($s['buoys'] ? ' <b>Buoys:</b> National Data Buoy Center.' : '') . ' <b>Earthquakes:</b> U.S. Geological Survey.';
    $o[] = '<b>Map:</b> &copy; ' . $l('https://www.openstreetmap.org/copyright', 'OpenStreetMap') . ' contributors, OpenMapTiles and OpenFreeMap, drawn with MapLibre.';
    if (str_starts_with($s['radio_link'], 'https://wxradio.org/') || ($s['radio_link'] === '' && au_has_radio($s))) { $o[] = '<b>NOAA Weather Radio sound:</b> the volunteers of ' . $l('https://wxradio.org/', 'wxradio.org') . '.'; }
    if (au_has_radio($s)) { $o[] = '<b>NOAA Weather Radio page:</b> after the radio player of Ken True, first made by Chappelleweather.com. Its map: US Census Bureau, through us-atlas.'; }
    return '<p>' . implode('</p><p>', $o) . '</p>';
}

// is there a weather radio page? With a station of our own (named by the owner, or found within 75 miles), or with the list of all stations to pick from
function au_has_radio(array $s): bool { return $s['radio_link'] !== '' || ($s['radio_auto'] && is_file(__DIR__ . '/radio-stations.json')); }

function au_bottom(array $s): string
{
    $l = [];
    foreach (['contact_link' => 'Contact', 'tip_link' => 'Support this station'] as $k => $t) { if (preg_match('#^(https?://|mailto:|/)#', $s[$k])) { $l[] = '<a href="' . au_h($s[$k]) . '" rel="noopener">' . $t . '</a>'; } }
    if (AU_SOURCE !== '') { $l[] = '<a href="' . au_h(AU_SOURCE) . '" rel="noopener">Source code</a>'; }
    return '<footer class="ftr">&copy; ' . date('Y') . ' ' . au_h($s['name']) . '. Radar: NOAA. Map: &copy; OpenStreetMap contributors. Forecasts and alerts: National Weather Service.' . (au_extra()['air'] ? ' Air quality: EPA AirNow, preliminary.' : '') . ($l ? ' ' . implode(' &middot; ', $l) : '')
        . '<br>Never base important decisions on this or any weather information from the internet.<br>' . au_by() . '</footer>';
}

// one of the inner pages: Radar, Forecast, Webcam, Graphs, Records, Station, More
function au_page(string $page, string $title, string $words, callable $body): void
{
    $s = au_settings(); au_no_store(); $b = au_h($s['base']); $v = au_version();
    echo "<!doctype html>\n<html lang=\"en\">\n<head>\n", au_head($s, $title . ' - ' . $s['name'], $words, 'aurora/' . $page . '.php'),
        '<link rel="stylesheet" href="' . $b . 'aurora/aurora-top.css?v=' . $v . '"><link rel="stylesheet" href="' . $b . 'aurora/aurora-pages.css?v=' . $v . '">' . "\n</head>\n<body data-page=\"$page\">\n",
        '<div class="pg">', au_top($s, $page), "\n", '<div class="live" id="live" aria-label="Live readings">Getting the live readings...</div>', "\n<main>\n";
    $body($s);
    echo "\n</main></div>\n", au_bottom($s), "\n", '<script src="' . $b . 'aurora/aurora-pages.js?v=' . $v . '"></script>', "\n</body>\n</html>\n";
}
