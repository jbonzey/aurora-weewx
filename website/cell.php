<?php
// cell.php - the phone version of the website.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.4.0   27-Dec-2026
// Revision history
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
declare(strict_types=1);
header('Vary: User-Agent');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {      // this page takes no forms: make it a plain visit
    header('Location: cell.php', true, 303);
    exit;
}
$auPage = 'cell';
if (is_file(__DIR__ . '/aurora-own.php')) { include_once __DIR__ . '/aurora-own.php'; }      // the owner's own code, such as a visitor counter. Updates never change that file
require __DIR__ . '/aurora/phone.php';
echo "\n<!-- PAGE-RENDER-COMPLETE -->\n";              // for owners who let something check that the page came through whole
