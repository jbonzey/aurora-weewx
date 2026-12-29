<?php
// radio.php - the NOAA Weather Radio page. The button in the menu opens it
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.7.0   29-Dec-2026
// Revision history
//   0.7.0  29-Dec-2026  first version; it was a part of the More page
declare(strict_types=1);
require __DIR__ . '/setup.php';
require __DIR__ . '/radio-part.php';
au_page('radio', 'NOAA Radio', 'NOAA Weather Radio, live.', function (array $s): void { ?>
<div class="top"><div><h1 class="rhd"><img class="ic" src="<?= au_h($s['base']) ?>aurora/radio-icon.svg?v=<?= au_version() ?>" alt="">NOAA Weather Radio</h1></div></div>
<?= au_has_radio($s) ? au_radio($s) : '<p class="panel q">There is no weather radio on this website.</p>' ?>
<?php });
