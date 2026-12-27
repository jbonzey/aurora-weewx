<?php
// radar.php - the moving radar map and more maps
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.4.0   27-Dec-2026
// Revision history
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
declare(strict_types=1);
require __DIR__ . '/setup.php';
au_page('radar', 'Radar', 'Live radar around ' . au_settings()['place'] . '.', function (array $s): void { ?>
<section class="sec map"><h1 class="vh">Radar</h1><iframe id="rmap" title="Moving radar map" allow="fullscreen; geolocation"></iframe><p class="note">Radar: NOAA. Map: &copy; OpenStreetMap contributors. The pink dot is <?= au_h($s['town']) ?>. The lines are weather alerts: red for a tornado or hurricane, yellow for a severe thunderstorm, green for a flood, blue for snow, ice and cold, orange for wind, fire, dust and heat, white for the rest. Tap inside a colored border to see every alert there and when it ends. The button under the map shows the warnings only. Alerts for the coast and the water are not on this map.</p></section><section class="sec" id="more"><h2>More maps</h2><div class="chips" id="tabs" role="group" aria-label="Choose a map"><button data-k="sat" aria-pressed="true">Satellite</button><button data-k="fronts" aria-pressed="false">Weather fronts</button><?php if (strtolower($s['satellite']) === 'ne') { ?><button data-k="snow" aria-pressed="false">Snow cover</button><?php } ?><button data-k="storms" aria-pressed="false">Hurricanes</button></div><div class="pics" id="pics"></div><p class="note">Pictures from NOAA and the National Weather Service.</p></section>
<?php });
