<?php
// graphs.php - graphs of the last day, month, year and two hours
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.4.0   27-Dec-2026
// Revision history
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
declare(strict_types=1);
require __DIR__ . '/setup.php';
au_page('graphs', 'Graphs', 'Weather graphs from ' . au_settings()['place'] . '.', function (array $s): void { ?>
<div class="top"><div><h1>Graphs</h1><p>Slide along any graph to read it.</p></div></div><nav class="chips" aria-label="On this page"><a href="#g24">Last 24 hours</a><a href="#g30">Last 30 days</a><a href="#g12">Last 12 months</a><a href="#g2">Last 2 hours</a></nav><section class="sec" id="g24"><h2>Last 24 hours</h2><div class="gs four" id="day"><p class="panel q">Loading...</p></div></section><section class="sec" id="g30"><h2>Last 30 days</h2><div class="gs four" id="month"><p class="panel q">Loading...</p></div></section><section class="sec" id="g12"><h2>Last 12 months</h2><div class="gs" id="year"><p class="panel q">Loading...</p></div></section><section class="sec" id="g2"><h2>Last 2 hours</h2><div id="ago"><p class="panel q">Loading...</p></div></section>
<?php });
