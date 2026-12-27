<?php
// forecast.php - the week ahead, hour by hour, and the forecasters' notes
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.4.0   27-Dec-2026
// Revision history
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
declare(strict_types=1);
require __DIR__ . '/setup.php';
au_page('forecast', 'Forecast', 'The week ahead and hour by hour for ' . au_settings()['place'] . '.', function (array $s): void { ?>
<div class="top"><div><h1 id="ftitle">Forecast for <?= au_h($s['town']) ?></h1><p id="head"></p></div><div class="bar" id="placebar" style="padding:0"><label for="place">Place</label><select class="sel" id="place"></select></div></div><div id="alerts"></div><section class="sec"><h2>The week ahead</h2><div id="week"><p class="panel q">Getting the forecast...</p></div><p class="note" id="fnote"></p></section><section class="sec"><h2>Hour by hour, next 2 days</h2><p>Slide along a graph to read any hour.</p><div class="gs" id="hours"><p class="panel q">Loading...</p></div></section><section class="sec"><h2>Notes from the forecasters</h2><p><span id="tnote"></span></p><div id="talk"><p class="panel q">Loading...</p></div></section>
<?php });
