<?php
// station.php - how the station is doing, about and contact. What is not about the station is on more.php
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.5.0   28-Dec-2026
// Revision history
//   0.5.0  28-Dec-2026  NOAA radio, airports, buoys and earthquakes moved to the More page; the CWOP number may be written the CWOP way, CW1234; who made Aurora
//   0.4.5  28-Dec-2026  NOAA Weather Radio with a pull-down and a map of every station that is playing
//   0.4.4  28-Dec-2026  credits and sources, from setup.php; room for more boxes of the owner's own on the About page
//   0.4.0  27-Dec-2026  first version
// Every part is only there when the station has it: see "the Station page" in aurora-settings.php.
declare(strict_types=1);
require __DIR__ . '/setup.php';
au_page('station', 'Station', 'How the weather station in ' . au_settings()['place'] . ' is doing.', function (array $s): void {
    $wait = '<p class="panel q">Loading...</p>'; $ex = au_h($s['sensor_title']);
    $tabs = ['health' => 'Station Status'];
    $tabs += ['about' => 'About'];
    if ($s['contact_form'] !== '') { $tabs['contact'] = 'Contact'; }
    ?>
<div class="top"><div><div class="sth"><h1>Station</h1><a class="stb" id="stb" href="#t-health">Checking...</a><?php if (preg_match('/^\w{3,12}$/', $s['madis_id'])) { ?><a class="btn qcb" href="http://weather.gladstonefamily.net/site/search?site=<?= au_h(preg_replace('/^([A-Z])W(\d{4})$/', '$1$2', strtoupper($s['madis_id']))) ?>&amp;Get+information=Get+information" target="_blank" rel="noopener">MADIS QC Results</a><?php } ?></div><div id="state" role="status"></div></div></div>
<nav class="chips" data-tabs aria-label="On this page"><?php foreach ($tabs as $k => $t) { echo '<a href="#t-', $k, '">', $t, '</a>'; } ?></nav>
<div class="cols two" data-tab="health"><section class="sec"><h2>Weather Station Status</h2><div id="health"><?= $wait ?></div></section><section class="sec"><h2>Component status</h2><div id="comp"><?= $wait ?></div></section></div>
<div data-tab="health"><section class="sec" id="counts-s" hidden><h2 id="counts-h">Reception, events and QC Checks</h2><div id="counts"></div></section>
<div class="cols" id="pair" hidden><section class="sec" id="rx-s" hidden><h2>Reception Quality: <span id="rxnow"></span></h2><p>% of expected weather station packets received, last archive period</p><div class="panel"><img id="rx" alt="72-hour reception quality" style="display:block;max-width:100%;margin:0 auto;border-radius:10px"></div></section><section class="sec" id="sens-s" hidden><h2><?= $ex ?></h2><p>Readings received, last 24 hrs</p><div id="sens"></div></section></div></div>
<section class="sec" data-tab="about"><h2>About</h2><style>.ab p+p{padding-top:10px}</style><div class="cols"><?php if ($s['about'] !== '') { ?><div class="panel ab"><h3>The station</h3><?= au_words($s['about']) ?></div><?php } foreach ($s['about_more'] as $t => $w) { if (is_string($w) && trim($w) !== '') { ?><div class="panel ab"><h3><?= au_h((string)$t) ?></h3><?= au_words($w) ?></div><?php } } ?><div class="panel ab"><h3>Aurora</h3><?= au_maker($s) ?></div><div class="panel ab"><h3><?= $s['thanks'] !== '' ? 'Thanks' : 'Credits and sources' ?></h3><?= $s['thanks'] !== '' ? au_words($s['thanks']) : '' ?><?= au_credits($s) ?><p>On a phone, use the <a href="<?= au_h($s['base']) ?>cell.php">phone version</a> of this site.</p></div></div></section>
<?php if (isset($tabs['contact'])) { ?><section class="sec" data-tab="contact"><h2>Contact</h2><div class="panel" style="max-width:760px;position:relative"><div id="contact"><?= $wait ?></div></div></section><?php } ?>
<?php });
