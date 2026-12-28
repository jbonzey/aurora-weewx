<?php
// more.php - what is not about the station itself: NOAA Weather Radio, airport weather, ocean buoys, earthquakes, sun and moon. The "More" menu opens it
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.5.0   28-Dec-2026
// Revision history
//   0.5.0  28-Dec-2026  first version; these parts were on the Station and Records pages
// Every part is only there when the website has it: see au_more() in setup.php
declare(strict_types=1);
require __DIR__ . '/setup.php';
require __DIR__ . '/radio-part.php';
au_page('more', 'More', 'NOAA Weather Radio, airport weather, earthquakes, sun and moon.', function (array $s): void {
    $wait = '<p class="panel q">Loading...</p>'; $tabs = au_more($s); ?>
<div class="top"><div><h1>More</h1></div></div>
<nav class="chips" data-tabs aria-label="On this page"><?php foreach ($tabs as $k => $t) { echo '<a href="#t-', $k, '">', $k === 'radio' ? '<img class="rx" src="' . au_h($s['base']) . 'aurora/radio-icon.svg?v=' . au_version() . '" alt="">' : '', $t, '</a>'; } ?></nav>
<?php if (isset($tabs['radio'])) { ?><section class="sec" data-tab="radio"><h2 class="rhd"><img class="ic" src="<?= au_h($s['base']) ?>aurora/radio-icon.svg?v=<?= au_version() ?>" alt="">NOAA Weather Radio</h2><div style="padding-top:10px"><?= au_radio($s) ?></div></section><?php } ?>
<?php if (isset($tabs['airports'])) { ?><section class="sec" data-tab="airports"><h2>Airport Weather</h2><p>The newest official readings from nearby airports. Pilots call these METAR reports.</p><div id="air"><?= $wait ?></div></section><?php } ?>
<?php if (isset($tabs['buoys'])) { ?><section class="sec" data-tab="buoys"><h2>Ocean Buoys</h2><p>From the National Data Buoy Center.</p><div id="buoys"><?= $wait ?></div></section><?php } ?>
<section class="sec" data-tab="earthquakes"><h2>Earthquakes</h2><p>Magnitude 2 or more within 1,500 miles in the past week.</p><div id="quakes"><?= $wait ?></div></section>
<section class="sec" data-tab="sky"><h2>Sun and Moon</h2><div class="cols four" id="sky"><p class="panel q">Loading...</p></div></section>
<?php });
