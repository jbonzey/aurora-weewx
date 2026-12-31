<?php
// more.php - airport weather, ocean buoys, earthquakes, sun and moon, about and contact. The "More" menu opens it
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.8.1   30-Dec-2026
// Revision history
//   0.8.1  30-Dec-2026  the page of the buoys can be called Lake Buoys
//   0.7.0  29-Dec-2026  About and Contact are here now; NOAA Weather Radio has a page of its own
//   0.5.0  28-Dec-2026  first version; these parts were on the Station and Records pages
// Every part is only there when the website has it: see au_more() in setup.php
declare(strict_types=1);
require __DIR__ . '/setup.php';
au_page('more', 'More', 'About this website, airport weather, earthquakes, sun and moon.', function (array $s): void {
    $wait = '<p class="panel q">Loading...</p>'; $tabs = au_more($s); ?>
<div class="top"><div><h1>More</h1></div></div>
<nav class="chips" data-tabs aria-label="On this page"><?php foreach ($tabs as $k => $t) { echo '<a href="#t-', $k, '">', $t, '</a>'; } ?></nav>
<?php if (isset($tabs['airports'])) { ?><section class="sec" data-tab="airports"><h2>Airport Weather</h2><p>The newest official readings from nearby airports. Pilots call these METAR reports.</p><div id="air"><?= $wait ?></div></section><?php } ?>
<?php if (isset($tabs['buoys'])) { ?><section class="sec" data-tab="buoys"><h2><?= htmlspecialchars($tabs['buoys']) ?></h2><p>From the National Data Buoy Center.</p><div id="buoys"><?= $wait ?></div></section><?php } ?>
<section class="sec" data-tab="earthquakes"><h2>Earthquakes</h2><p>Magnitude 2 or more within 1,500 miles in the past week.</p><div id="quakes"><?= $wait ?></div></section>
<section class="sec" data-tab="sky"><h2>Sun and Moon</h2><div class="cols four" id="sky"><p class="panel q">Loading...</p></div></section>
<section class="sec abt" data-tab="about"><h2>About this site</h2>
<h3 class="ah">What makes this website work</h3><?= au_work($s) ?>
<?php if (au_home($s)) { ?><h3 class="ah">How it’s built</h3><ol class="how4">
<li><b>The weather station</b> in the yard measures the temperature, humidity, wind and rain, and sends the readings by radio.</li>
<li><b>WeeWX</b>, running on a small computer in the house, picks up the readings and saves every one.</li>
<li><b>Aurora</b> turns them into the pages you see here and sends the newest numbers to the website every few seconds.</li>
<li><b>The rest</b> comes from others: forecasts and warnings from the National Weather Service, radar and official snowfall from NOAA, and air quality from the EPA.</li></ol><?php } ?>
<h3 class="ah">This station</h3><div class="cols"><?php if ($s['about'] !== '') { ?><div class="panel ab"><h3>The station</h3><?= au_words($s['about']) ?></div><?php } foreach ($s['about_more'] as $t => $w) { if (is_string($w) && trim($w) !== '') { ?><div class="panel ab"><h3><?= au_h((string)$t) ?></h3><?= au_words($w) ?></div><?php } } ?><div class="panel ab"><h3><?= $s['thanks'] !== '' ? 'Thanks and credits' : 'Credits and sources' ?></h3><?= $s['thanks'] !== '' ? au_words($s['thanks']) : '' ?><?= au_credits($s) ?><p>On a phone, use the <a href="<?= au_h($s['base']) ?>cell.php">phone version</a> of this site.</p></div></div></section>
<?php if (isset($tabs['contact'])) { ?><section class="sec" data-tab="contact"><h2>Contact</h2><div class="panel" style="max-width:760px;position:relative"><div id="contact"><?= $wait ?></div></div></section><?php } ?>
<?php });
