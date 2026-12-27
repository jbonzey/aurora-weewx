<?php
// webcam.php - the webcam picture, and the time lapse when there is one
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.4.0   27-Dec-2026
// Revision history
//   0.4.0  27-Dec-2026  first version
declare(strict_types=1);
require __DIR__ . '/setup.php';
$s = au_settings();
if ($s['webcam'] === '') { header('Location: ' . $s['base'], true, 302); exit; }      // this station has no webcam
au_page('webcam', 'Webcam', 'The view from ' . $s['place'] . '.', function (array $s): void { $two = $s['webcam_video'] !== ''; ?>
<style>.cam{display:block;width:100%;height:auto;aspect-ratio:16/9;object-fit:contain;border-radius:20px;background:#0d0d0d}.cams{display:grid;grid-template-columns:minmax(0,1fr);gap:18px;align-items:start}.cams h1,.cams h2{font-size:28px;line-height:1.2;padding:6px 0 8px}.cams.one .cam{max-width:calc((100vh - 260px)*16/9);min-width:min(100%,640px);margin:0 auto}@media (min-width:900px){.cams.two{grid-template-columns:repeat(2,minmax(0,1fr))}}</style>
<div class="cams <?= $two ? 'two' : 'one' ?>"><section class="sec"><h1>Webcam</h1><img id="cam" class="cam" src="<?= au_h(au_bust(au_src($s, $s['webcam']))) ?>" alt="Latest webcam picture from <?= au_h($s['place']) ?>"><p class="note" id="camnote"><?= $s['webcam_words'] !== '' ? au_h($s['webcam_words']) . '. ' : '' ?>Checks for a new picture every 2 minutes.</p></section><?php if ($two) { ?><section class="sec"><h2>Time lapse</h2><video id="lapse" class="cam" controls muted playsinline preload="metadata" src="<?= au_h(au_src($s, $s['webcam_video'])) ?>?v=<?= date('Ymd') ?>" aria-label="Time lapse video from the webcam"></video><p class="note">Press play to watch.</p></section><?php } ?></div>
<?php });
