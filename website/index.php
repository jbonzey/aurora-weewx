<?php
// index.php - the main address of the website. Phones are sent to cell.php; ?view=full shows the full site on a phone, for that visit.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.4.0   27-Dec-2026
// Revision history
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
declare(strict_types=1);
header('Vary: User-Agent');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {      // this page takes no forms: make it a plain visit
    header('Location: index.php', true, 303);
    exit;
}
$auUA = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$auTablet = preg_match('/iPad|Android(?!.*Mobile)|Tablet|Kindle|Silk|PlayBook/i', $auUA) === 1;
$auPhone = preg_match('/iPhone|iPod|Android.*Mobile|BlackBerry|IEMobile|Opera Mini|Windows Phone/i', $auUA) === 1;
if ($auPhone && !$auTablet && ($_GET['view'] ?? '') !== 'full') {
    header('Cache-Control: no-store');
    header('Location: cell.php', true, 303);
    exit;
}
$auPage = 'index';
if (is_file(__DIR__ . '/aurora-own.php')) { include_once __DIR__ . '/aurora-own.php'; }      // the owner's own code, such as a visitor counter. Updates never change that file
require __DIR__ . '/aurora/now.php';
echo "\n<!-- PAGE-RENDER-COMPLETE -->\n";              // for owners who let something check that the page came through whole
