<?php
// phone.php - the phone version. cell.php at the top of the website shows it
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.7.7   30-Dec-2026
// Revision history
//   0.7.7  30-Dec-2026  one or two alerts stand on the small radar
//   0.7.3  29-Dec-2026  the readings beside the temperature stand close together again
//   0.7.0  29-Dec-2026  northern lights behind the banner; the boxes about WeeWX and Aurora; About this site
//   0.6.0  28-Dec-2026  a reading that has been silent for 7 days is left out; a red dot when the snow numbers stopped
//   0.5.0  28-Dec-2026  "New station record", under the big temperature, and a big one for an all-time record; who made Aurora
//   0.4.5  28-Dec-2026  NOAA Weather Radio with a pull-down and a map of every station that is playing
//   0.4.4  28-Dec-2026  credits and sources on the More screen
//   0.4.3  28-Dec-2026  a few words about the weather radio: how far away it is, and whether it is meant for this county
//   0.4.1  27-Dec-2026  the owner's own pages can have a button
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
declare(strict_types=1);
require __DIR__ . '/setup.php';
require __DIR__ . '/radio-part.php';
$s = au_settings(); $b = au_h($s['base']); $v = au_version();
$off = array_values(array_filter(au_extra()['silent'], fn(string $k): bool => $k !== 'rain' || !$s['snow']));
au_no_store();
?>
<!doctype html>
<html lang="en">
<head>
<?= au_head($s, $s['name'], 'Live weather from ' . $s['place'] . '.', '', true) ?>
<link rel="stylesheet" href="<?= $b ?>aurora/aurora-pages.css?v=<?= $v ?>">
<link rel="stylesheet" href="<?= $b ?>aurora/aurora-phone.css?v=<?= $v ?>"><?= au_lights($s) ?>
</head>
<body data-page="phone">
<div class="app"><main class="view" id="v-now">
<h1 class="ban nl"><?= AU_HILLS ?><span style="all:unset"><b><?= au_name($s['name']) ?></b><span><?= au_h($s['place']) ?></span></span><?php if ($s['banner_photo'] !== '') { ?><img src="<?= au_h(au_src($s, $s['banner_photo'])) ?>" width="200" height="106" alt="<?= au_h($s['banner_photo_words']) ?>"><?php } ?></h1>
<div class="als" id="als"></div>
<div class="bigr" id="bigr" role="status"></div>
<section class="hero" aria-label="Right now"><div><div class="big1" id="nt">--</div><p class="sub" id="nhl"></p><p class="sub" id="nfl"></p></div><div class="now5"><a<?= in_array('rain', $off, true) ? ' hidden' : '' ?> href="#rain" style="--c:#6fdcff">Rain today <b id="nn">--</b></a><a<?= in_array('wind', $off, true) ? ' hidden' : '' ?> href="#wind" style="--c:#ffe07a">Wind <b id="nw">--</b></a><a<?= in_array('gust', $off, true) ? ' hidden' : '' ?> href="#wind" style="--c:#ffb27a">Gust <b id="ng">--</b></a><a<?= in_array('baro', $off, true) ? ' hidden' : '' ?> href="#baro" style="--c:#c0a5ff">Barometer <b id="np">--</b></a><a<?= in_array('hum', $off, true) ? ' hidden' : '' ?> href="#temp" style="--c:#19f0a0">Humidity <b id="nr">--</b></a></div>
<div class="lv" id="lv"><i></i><b id="ls">Connecting</b><span id="lt"></span><u aria-hidden="true"><s id="lb" style="width:0"></s></u><span id="ln"></span></div><div class="nr" id="nrec"></div></section>
<a<?= in_array('rain', $off, true) ? ' hidden' : '' ?> class="rainbar" id="rainbar" href="#rain"><span><i id="rnl">Rain yesterday </i><b id="rnyest">--</b></span><span>Storm total <b id="rnstorm">--</b></span><em id="rnx" hidden></em></a>
<a class="hl" id="nh" href="#forecast">Getting the forecast</a>
<div class="radb"><div class="rad"><iframe id="loop" title="Radar, last two hours" tabindex="-1"></iframe><a href="#radar" aria-label="Open the big radar map"></a></div><div id="rleg" hidden></div></div>
<div class="five" id="five"></div>
<div class="two"><a class="bt" href="#temp">All the numbers</a><a class="bt" href="<?= $b ?>index.php?view=full">Full site</a></div>
</main>
<main class="view" id="v-radar" hidden><header class="hd"><h1>Radar</h1><a href="#now" aria-label="Back to the main screen, temperature now"><i></i><b class="nowt">--</b></a></header><div class="pick" role="group" aria-label="Choose a map"><button type="button" data-k="radar">Radar</button><button type="button" data-k="fronts">Fronts</button><button type="button" data-k="sat">Satellite</button><?php if (strtolower($s['satellite']) === 'ne') { ?><button type="button" data-k="snow">Snow cover</button><?php } ?><button type="button" data-k="storms">Hurricanes</button></div><div id="maps"></div></main>
<main class="view" id="v-forecast" hidden><header class="hd"><h1 id="ftitle">Forecast</h1><a href="#now" aria-label="Back to the main screen, temperature now"><i></i><b class="nowt">--</b></a></header><div class="top"><p id="head"></p></div><div id="alerts"></div>
<section class="sec"><h2>The week ahead</h2><div id="week"><p class="panel q">Getting the forecast...</p></div><p class="note" id="fnote"></p></section>
<section class="sec"><h2>Next 2 days</h2><p>Slide along a graph to read any hour.</p><div class="gs" id="hours"><p class="panel q">Loading...</p></div></section>
<section class="sec"><h2>Notes from the forecasters</h2><p id="tnote"></p><div id="talk"><p class="panel q">Loading...</p></div></section>
<section class="sec" id="placesec"><h2><label for="place">Another place</label></h2><select class="sel" id="place" style="margin-top:6px"></select></section></main>
<?php if ($s['webcam'] !== '') { ?><main class="view" id="v-webcam" hidden><header class="hd"><h1>Webcam</h1><a href="#now" aria-label="Back to the main screen, temperature now"><i></i><b class="nowt">--</b></a></header><img class="pic" id="cam" style="aspect-ratio:16/9;object-fit:contain" alt="Latest webcam picture from <?= au_h($s['place']) ?>"><p class="capt">Checks for a new picture every 2 minutes.</p><?php if ($s['webcam_video'] !== '') { ?><h2 style="font-size:23px;font-weight:600;padding-bottom:6px">Time lapse</h2><video id="lapse" class="pic" style="aspect-ratio:16/9" controls muted playsinline preload="metadata" aria-label="Time lapse video from the webcam"></video><p class="capt">Press play to watch.</p><?php } ?></main><?php } ?>
<main class="view" id="v-numbers" hidden><header class="hd"><h1>All the numbers</h1><a href="#now" aria-label="Back to the main screen, temperature now"><i></i><b class="nowt">--</b></a></header><div class="pick"><a href="#temp">Temperature</a><?php if (!in_array('rain', $off, true)) { ?><a href="#rain">Rain</a><?php } ?><?php if (!in_array('wind', $off, true)) { ?><a href="#wind">Wind</a><?php } ?><?php if (!in_array('baro', $off, true)) { ?><a href="#baro">Barometer</a><?php } ?><?php if ($s['snow']) { ?><a href="#snow">Snow</a><?php } ?><?php if ($s['sensors_on_front'] && au_extra()['sensors']) { ?><a href="#extra">Extra sensors</a><?php } ?><a href="#sky">Sun, moon, air</a></div><div id="nums"></div></main>
<main class="view" id="v-status" hidden><header class="hd"><h1>Station Status</h1><a href="#now" aria-label="Back to the main screen, temperature now"><i></i><b class="nowt">--</b></a></header><div id="stat"><p class="panel q">Loading...</p></div></main>
<?php if (au_has_radio($s)) { ?><main class="view" id="v-radio" hidden><header class="hd"><h1>NOAA Radio</h1><a href="#now" aria-label="Back to the main screen, temperature now"><i></i><b class="nowt">--</b></a></header><?= au_radio($s) ?></main><?php } ?>
<main class="view" id="v-more" hidden><header class="hd"><h1>More</h1><a href="#now" aria-label="Back to the main screen, temperature now"><i></i><b class="nowt">--</b></a></header><a class="full" href="<?= $b ?>index.php?view=full">Go to the full site<small>Everything, laid out for a big screen</small></a>
<nav class="panel menu" aria-label="More pages"><a href="#temp">Temperature</a><?php if (!in_array('rain', $off, true)) { ?><a href="#rain">Rain</a><?php } ?><?php if (!in_array('wind', $off, true)) { ?><a href="#wind">Wind</a><?php } ?><?php if (!in_array('baro', $off, true)) { ?><a href="#baro">Barometer</a><?php } ?><?php if ($s['snow']) { ?><a href="#snow">Snow</a><?php } ?><?php if ($s['sensors_on_front'] && au_extra()['sensors']) { ?><a href="#extra">Extra sensors</a><?php } ?><a href="#sky">Sun, moon, air</a><a href="#fronts">Fronts</a><?php if (au_has_radio($s)) { ?><a href="#radio"><span><img class="rx" src="<?= au_h($s['base']) ?>aurora/radio-icon.svg?v=<?= au_version() ?>" alt="">NOAA Radio</span></a><?php } ?><a href="#status"><span>Station Status<?= as_dot($s) ?></span></a></nav>
<nav class="panel menu" aria-label="Pages on the full site"><h2>On the full site</h2><a href="<?= $b ?>aurora/graphs.php">Graphs</a><a href="<?= $b ?>aurora/records.php">Records</a><?php foreach ($s['own_pages'] as $t => $h) { if (is_string($h) && $h !== '') { ?><a href="<?= au_h(au_src($s, $h)) ?>"><?= au_h((string)$t) ?></a><?php } } ?><a href="<?= $b ?>aurora/more.php#t-about">About this site</a><?php if ($s['contact_link'] !== '') { ?><a href="<?= au_h($s['contact_link']) ?>">Contact</a><?php } ?></nav>
<?php if ($s['tip_link'] !== '') { ?><a class="bt coffee" href="<?= au_h($s['tip_link']) ?>" target="_blank" rel="noopener">Support this station</a><?php } ?>
<?= au_work($s) ?>
<details class="panel cr"><summary>Credits and sources</summary><?= au_credits($s) ?></details>
<p class="foot">&copy; <?= date('Y') ?> <?= au_h($s['name']) ?>. Readings by <a href="https://www.weewx.com/" id="sw">WeeWX</a>. Never base important decisions on this or any weather information obtained from the Internet.<br><?= au_by() ?></p></main></div>
<nav class="tabs" aria-label="Main"><a href="#now"><svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 11l8-7 8 7v9H4z"/></svg>Now</a><a href="#radar"><svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9M12 12l6-7"/></svg>Radar</a><a href="#forecast"><svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 18h10a4 4 0 0 0 .6-7.900 6 6 0 0 0-11.500 1.300A3.400 3.400 0 0 0 7 18z"/></svg>Forecast</a><?php if ($s['webcam'] !== '') { ?><a href="#webcam"><svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h12v10H3zM15 11l6-3v8l-6-3"/></svg>Webcam</a><?php } ?><a href="#more"><svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg><span>More<?= as_dot($s) ?></span></a></nav>
<script src="<?= $b ?>aurora/aurora-pages.js?v=<?= $v ?>"></script>
<script src="<?= $b ?>aurora/aurora-phone.js?v=<?= $v ?>"></script>
</body>
</html>
