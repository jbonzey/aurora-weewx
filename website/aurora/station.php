<?php
// station.php - how the station is doing. About, contact and what is not about the station is on more.php
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.8.6   31-Dec-2026
// Revision history
//   0.8.6  31-Dec-2026  a box with all sensors
//   0.7.0  29-Dec-2026  About and Contact moved to the More page
//   0.5.0  28-Dec-2026  NOAA radio, airports, buoys and earthquakes moved to the More page; the CWOP number may be written the CWOP way, CW1234; who made Aurora
//   0.4.5  28-Dec-2026  NOAA Weather Radio with a pull-down and a map of every station that is playing
//   0.4.4  28-Dec-2026  credits and sources, from setup.php; room for more boxes of the owner's own on the About page
//   0.4.0  27-Dec-2026  first version
// Every part is only there when the station has it: see "the Station page" in aurora-settings.php.
declare(strict_types=1);
require __DIR__ . '/setup.php';
au_page('station', 'Station', 'How the weather station in ' . au_settings()['place'] . ' is doing.', function (array $s): void {
    $wait = '<p class="panel q">Loading...</p>'; $ex = au_h($s['sensor_title']);
    ?>
<div class="top"><div><div class="sth"><h1>Station</h1><a class="stb" id="stb" href="#top-h">Checking...</a><?php if (preg_match('/^\w{3,12}$/', $s['madis_id'])) { ?><a class="btn qcb" href="http://weather.gladstonefamily.net/site/search?site=<?= au_h(preg_replace('/^([A-Z])W(\d{4})$/', '$1$2', strtoupper($s['madis_id']))) ?>&amp;Get+information=Get+information" target="_blank" rel="noopener">MADIS QC Results</a><?php } ?></div><div id="state" role="status"></div></div></div>
<div class="cols two"><section class="sec"><h2 id="top-h">Weather Station Status</h2><div id="health"><?= $wait ?></div></section><section class="sec"><h2>Component status</h2><div id="comp"><?= $wait ?></div></section></div>
<section class="sec" id="watch-s" hidden><h2>Sensors</h2><div id="watch"></div></section>
<div><section class="sec" id="counts-s" hidden><h2 id="counts-h">Reception, events and QC Checks</h2><div id="counts"></div></section>
<div class="cols" id="pair" hidden><section class="sec" id="rx-s" hidden><h2>Reception Quality: <span id="rxnow"></span></h2><p>% of expected weather station packets received, last archive period</p><div class="panel"><img id="rx" alt="72-hour reception quality" style="display:block;max-width:100%;margin:0 auto;border-radius:10px"></div></section><section class="sec" id="sens-s" hidden><h2><?= $ex ?></h2><p>Readings received, last 24 hrs</p><div id="sens"></div></section></div></div>
<?php });
