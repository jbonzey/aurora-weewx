<?php
// snow-input.php - the owner's private page to type in snow, or to change a day. Made for a phone.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.8.0   30-Dec-2026
// Revision history
//   0.8.0  30-Dec-2026  with a snow station, a number is only for today unless the owner keeps it; a storm of more than one day; a station that went quiet
//   0.7.0  29-Dec-2026  northern lights behind the name
//   0.6.0  28-Dec-2026  first version, after the page John Bonzey used on his own website
// Nothing shows before the snow password is right. The password itself is not on this website, only a scrambled form of it (aurora-settings.php).
// After 5 wrong tries the page is locked for 15 minutes. A phone can stay signed in for 30 days. Another password in the setup signs everybody out.
declare(strict_types=1);
require __DIR__ . '/aurora/setup.php';
$s = au_settings();
if (!$s['snow'] || ($s['snow_key'] ?? '') === '' || !function_exists('as_all')) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("There is no such page here.\n"); }
au_no_store(); header('X-Robots-Tag: noindex, nofollow'); header('X-Frame-Options: DENY'); header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
const SI_COOKIE = 'aurora_snow';
const SI_STAY = 30 * 86400;
$self = $s['base'] . 'snow-input.php'; $now = time(); $say = $bad = ''; $posted = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$https = ($_SERVER['HTTPS'] ?? '') !== '' && strtolower((string)$_SERVER['HTTPS']) !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$post = fn(string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
$seal = fn(string $t): string => hash_hmac('sha256', $t, $s['snow_key'] . $s['snow_salt']);
$cookie = function (string $v, int $until) use ($self, $https): void { setcookie(SI_COOKIE, $v, ['expires' => $until, 'path' => $self, 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']); };

// signed in? The cookie says until when, sealed so nobody can make one
$in = preg_match('/^(\d{10})\.([0-9a-f]{16})\.([0-9a-f]{64})$/D', is_string($_COOKIE[SI_COOKIE] ?? null) ? $_COOKIE[SI_COOKIE] : '', $m) === 1 && (int)$m[1] > $now && hash_equals($seal("in $m[1] $m[2]"), $m[3]) ? $m[2] : '';

// one file, changed by one visitor at a time. $change gets what is in it and hands back what it has to be, or null to leave it
function si_change(string $file, callable $change): bool
{
    $h = @fopen($file . '.lock', 'c'); if (!$h || !flock($h, LOCK_EX)) { return false; }
    try {
        $d = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        $n = $change(is_array($d) ? $d : []);
        if ($n === null) { return true; }
        $t = (string)json_encode($n);
        return file_put_contents($file . '.new', $t) === strlen($t) && rename($file . '.new', $file);
    } finally { flock($h, LOCK_UN); fclose($h); }
}

if ($posted && $post('do') === 'in') {
    $who = substr($seal('who ' . ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 16); $locked = false;
    // counted before the password is looked at, so many tries at the same moment can not slip through. From everywhere together at most 40
    $ok = si_change(__DIR__ . '/cache/snow-tries.json', function (array $d) use ($who, $now, &$locked): array {
        $d = array_filter(array_map(fn($L): array => array_values(array_filter(is_array($L) ? $L : [], fn($t): bool => is_int($t) && $t > $now - 900)), $d));
        $locked = count($d[$who] ?? []) >= 5 || array_sum(array_map('count', $d)) >= 40;
        if (!$locked) { $d[$who][] = $now; }
        return $d;
    });
    if (!$ok) { $bad = 'The website could not check the password just now. Please try again.'; }
    elseif ($locked) { $bad = 'Too many wrong tries. Please wait 15 minutes.'; }
    elseif (!hash_equals($s['snow_key'], hash_pbkdf2('sha256', is_string($_POST['password'] ?? null) ? $_POST['password'] : '', $s['snow_salt'], 100000))) { $bad = 'That is not the snow password.'; }
    else {
        si_change(__DIR__ . '/cache/snow-tries.json', function (array $d) use ($who): array { unset($d[$who]); return $d; });
        $stay = $post('stay') === '1'; $until = $now + ($stay ? SI_STAY : 43200); $id = bin2hex(random_bytes(8));
        $cookie("$until.$id." . $seal("in $until $id"), $stay ? $until : 0);
        header('Location: ' . $self, true, 303); exit;
    }
}
$form = $in === '' ? '' : $seal('form ' . $in);                              // so that no other website can send this form for you
$day = as_day(); $yest = as_day(1); $a = as_all($s); $hand = $s['snow'] === 'hand';
if ($in !== '' && $posted && $post('do') !== 'in') {
    if (!hash_equals($form, $post('f'))) { $bad = 'This page was open too long. Please try again.'; }
    elseif ($post('do') === 'out') { $cookie('', 1); header('Location: ' . $self, true, 303); exit; }
    else {
        $d = $post('day'); $t = strtotime($d . ' 12:00'); $v = str_replace(',', '.', $post('inches')); $gone = $post('do') === 'remove';
        if (!preg_match('/^\d{4}-\d\d-\d\d$/D', $d) || !$t || date('Y-m-d', $t) !== $d || $d > $day || $d < date('Y-m-d', $now - 100 * 366 * 86400)) { $bad = 'Please pick a day that is not after today.'; }
        elseif (!$gone && !preg_match('/^\d{1,3}(\.\d{1,2})?$|^\.\d{1,2}$/D', $v)) { $bad = 'Please type the inches as a number, for example 3.5'; }
        elseif (!$gone && (float)$v > AS_MAX) { $bad = 'That is more snow than ever fell in one day in the USA. Please check the number.'; }
        else {
            $keep = $hand || $post('keep') === '1'; $from = !$hand && $keep && preg_match('/^\d{4}-\d\d-\d\d$/D', $post('start')) && $post('start') < $d && $post('start') >= date('Y-m-d', $t - 6 * 86400) ? $post('start') : $d;
            $o = $a['official'][$d] ?? null;
            if (!$gone && !$keep && $d < $yest) { $bad = 'Without the check mark a number is only for today. To use yours for ' . as_ago($d) . ', tick "Keep my number".'; }
            elseif (!$gone && !$keep && $d === $yest && $o !== null) { $bad = 'The official number for yesterday is in already. To use yours, tick "Keep my number".'; }
            else {
            $ok = si_change(__DIR__ . '/aurora/snow-typed.json', function (array $x) use ($d, $v, $gone, $now, $keep, $from): array {
                $L = is_array($x['days'] ?? null) ? $x['days'] : [];
                foreach ($L as $k => $e) { if (($e[3] ?? '') === $d) { unset($L[$k]); } }                           // the other days of a storm that was typed in for this day
                if ($gone) { unset($L[$d]); }
                else {
                    $L[$d] = [round((float)$v, 1), $now, $keep ? 1 : 0];
                    for ($k = $from; $k < $d; $k = date('Y-m-d', (int)strtotime($k . ' 12:00') + 86400)) { $L[$k] = [0, $now, 1, $d]; }
                }
                ksort($L);
                return ['v' => 1, 'days' => (object)$L];
            });
            if ($ok) { header('Location: ' . $self . '?day=' . $d . '&done=' . ($gone ? 'removed' : 'saved'), true, 303); exit; }
            $bad = 'It could not be saved on the web host. Nothing was changed.';
            }
        }
        if (preg_match('/^\d{4}-\d\d-\d\d$/D', $d) && $d <= $day) { $day = $d; }
    }
} elseif ($in !== '' && is_string($_GET['day'] ?? null) && preg_match('/^\d{4}-\d\d-\d\d$/D', $_GET['day']) && $_GET['day'] <= $day) {
    $day = $_GET['day'];
    if (($_GET['done'] ?? '') === 'saved') { $say = 'Saved: ' . ucfirst(as_ago($day)) . '.'; } elseif (($_GET['done'] ?? '') === 'removed') { $say = 'Your number for ' . as_ago($day) . ' is taken out.'; }
}
$n1 = fn(?float $v): string => $v === null ? '--' : number_format($v, 1);
$flake = '<svg class="fl" width="86" height="86" viewBox="-50 -50 100 100" aria-hidden="true"><g stroke="#bfe6ff" stroke-width="5" stroke-linecap="round">' . implode('', array_map(fn(int $r): string => '<path transform="rotate(' . $r . ')" d="M0 0V-42M0-27l-11-9M0-27l11-9M0-14l-8-7M0-14l8-7"/>', [0, 60, 120, 180, 240, 300])) . '</g></svg>';
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#04122a"><meta name="robots" content="noindex,nofollow">
<title>Add snowfall - <?= au_h($s['name']) ?></title><link rel="icon" href="<?= au_h($s['base']) ?>aurora/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Exo+2:wght@400;600;700&amp;family=Red+Hat+Display:wght@800&amp;display=swap">
<style>
*{box-sizing:border-box}.kp{padding-bottom:4px}.kp>input{float:left;width:26px;height:26px;min-height:0;margin:1px 12px 0 0;accent-color:#19f0a0}.kp>label{color:#fff;padding-bottom:10px;overflow:hidden}.kp>div{clear:both}.kp>input:not(:checked)~div{display:none}select{width:100%;font:inherit;font-size:20px;color:#04122a;background:#fff;border:2px solid #3a578f;border-radius:12px;padding:0 11px;margin-bottom:15px;min-height:52px}html{-webkit-text-size-adjust:100%}body{margin:0;background:#04122a;color:#fff;font:18px/1.45 'Exo 2','Segoe UI',system-ui,sans-serif}h1,h2,p{margin:0}
.bn{padding:calc(14px + env(safe-area-inset-top)) 18px 14px}.bn b{display:block;font:800 clamp(27px,8vw,42px)/1.05 'Red Hat Display','Segoe UI',sans-serif;letter-spacing:-.03em;overflow-wrap:anywhere}.bn h1{font-size:19px;font-weight:700;padding-top:2px}
main{max-width:560px;margin:0 auto;padding:16px 14px calc(40px + env(safe-area-inset-bottom))}.fl{display:block;margin:14px auto 18px}
.pn{background:#0d2350;border-radius:18px;padding:16px;margin-bottom:14px}.pn h2{font-size:21px;font-weight:600;color:#6ff5c0;padding-bottom:4px}
label{display:block;color:#bfe6ff;margin:0 0 5px}input{width:100%;font:inherit;font-size:20px;color:#04122a;background:#fff;border:2px solid #3a578f;border-radius:12px;padding:11px 13px;margin-bottom:15px;min-height:52px}input[name=inches]{font-size:32px;font-weight:600}
.ck{display:flex;align-items:center;gap:12px;color:#fff;margin-bottom:16px;min-height:32px}.ck input{width:26px;height:26px;min-height:0;margin:0;accent-color:#19f0a0;flex:none}
button{font:inherit;font-weight:700;cursor:pointer;border:0;border-radius:14px;min-height:54px;width:100%;background:#19f0a0;color:#04122a;font-size:20px}button.sm{width:auto;min-height:44px;padding:0 15px;font-size:16px;font-weight:600;background:#1b3d7a;color:#fff;border:1px solid #3a578f}
:focus-visible{outline:3px solid #fff;outline-offset:2px}.ok,.no{border-radius:14px;padding:12px 15px;margin-bottom:14px;font-weight:600}.ok{background:#0f4d3c;color:#c9ffe8}.no{background:#7a1730;color:#ffe3e8}
.tot{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px;margin-bottom:14px}.tot div{background:#33508f;border-radius:14px;text-align:center;padding:9px 4px}.tot b{display:block;font-size:24px;font-weight:600;white-space:nowrap}.tot span{font-size:15px;color:#d9e6ff}
.q{color:#aebfe0;font-size:16px}.pn .q{padding-bottom:10px}ul{list-style:none;margin:0;padding:0}li{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:4px 12px;border-top:1px solid #22375f;padding:9px 0}li>a{flex:1 1 170px;color:#fff;text-decoration:underline;text-decoration-color:#4f6fae;text-underline-offset:3px;min-height:32px;display:flex;align-items:center}li>span{text-align:right;margin-left:auto}li small{display:block;color:#aebfe0;font-size:15px}li.on>a{color:#19f0a0;font-weight:700}li form{flex-basis:100%;text-align:right}.end{text-align:center}
</style><?= au_lights($s) ?></head><body><div class="bn nl"><?= AU_HILLS ?><b><?= au_name($s['name']) ?></b><h1>Add snowfall</h1></div><main>
<?php if ($bad !== '') { ?><p class="no" role="alert"><?= au_h($bad) ?></p><?php } if ($say !== '') { ?><p class="ok" role="status"><?= au_h($say) ?></p><?php }
if ($in === '') { ?>
<?= $flake ?><form class="pn" method="post" action="<?= au_h($self) ?>"><input type="hidden" name="do" value="in"><label for="pw">Snow password</label><input id="pw" type="password" name="password" autocomplete="current-password" required autofocus>
<label class="ck"><input type="checkbox" name="stay" value="1">Keep me signed in for 30 days</label><button>Sign in</button></form>
<?php } else {
    $T = $a ? as_totals($a) : ['month' => 0.0, 'winter' => 0.0]; $E = as_entries(); $e = $E[$day] ?? null; $e = $e && $e[3] !== '' ? null : $e; $has = $e[0] ?? null; $off = $a['official'][$day] ?? null; $box = $has ?? ($hand ? null : $off);
    $m = $a['report'] ?? null; $today = $a['typed'][as_day()] ?? ($m && $m['date'] === as_day() ? (float)$m['in'] : ($a['days'][as_day()] ?? null)); $start = $day; foreach ($E as $k => $x) { if ($x[3] === $day && $k < $start) { $start = $k; } }
    if ($a && $a['silent']) { $q = date('F j', (int)strtotime($a['silent'][0] . ' 12:00')); ?>
<section class="pn"><h2><?= au_h($a['name']) ?> went quiet</h2><p><?= au_h(($a['silent'][1] ?? false) ? $a['name'] . ' still reports, but has sent no snow numbers since ' . $q . '.' : 'No report from ' . $a['name'] . ' since ' . $q . '.') ?> <?= $a['backup'] !== '' ? 'Your backup, ' . au_h($a['backup']) . ', stands in when it has a number.' : 'You have no backup station.' ?> To pick another station, type <b>sudo aurora setup</b> on the WeeWX computer.</p></section>
<?php } ?>
<div class="tot"><div><b><?= $today === null ? '--' : $n1($today) . ' in' ?></b><span>Today</span></div><div><b><?= $n1($T['month']) ?> in</b><span><?= date('F') ?></span></div><div><b><?= $n1($T['winter']) ?> in</b><span>This winter</span></div></div>
<form class="pn" method="post" action="<?= au_h($self) ?>"><input type="hidden" name="do" value="save"><input type="hidden" name="f" value="<?= $form ?>">
<label for="day">Which day?</label><input id="day" type="date" name="day" value="<?= $day ?>" max="<?= as_day() ?>" required>
<label for="in">Total snow for that day, in inches</label><input id="in" type="text" name="inches" inputmode="decimal" autocomplete="off" value="<?= $box === null ? '' : $n1($box) ?>" placeholder="0.0" required>
<?php if (!$hand) { ?><div class="kp"><input id="keep" type="checkbox" name="keep" value="1"<?= $e && $e[2] ? ' checked' : '' ?>><label for="keep">Keep my number instead of NOAA's</label>
<div><label for="start">When did this snow start?</label><select id="start" name="start"><?php for ($i = 0; $i < 7; $i++) { $k = date('Y-m-d', (int)strtotime($day . ' 12:00') - $i * 86400); ?><option value="<?= $k ?>"<?= $k === $start ? ' selected' : '' ?>><?= $i ? date('l, F j', (int)strtotime($k . ' 12:00')) : 'The same day' ?></option><?php } ?></select><p class="q">All of it goes on the day above, and the days before it, back to the start, are set to 0.</p></div></div>
<?php } ?><p class="q"><?php
    if ($has !== null) { echo 'Saved now for ' . as_ago($day) . ': ' . $n1($has) . ' in, typed in by you.', !$hand && !$e[2] ? ' It shows until the official number is in.' : ''; }
    elseif ($hand) { echo 'Always type the whole day so far. It takes the place of what was there.'; }
    elseif ($off !== null) { echo 'Official number for ' . as_ago($day) . ': ' . $n1($off) . ' in.'; }
    else { echo 'Type the whole day so far. Without the check mark it shows until the official number is in.'; } ?></p><button>Save</button></form>
<section class="pn"><h2>Last 30 days</h2><p class="q"><?= $hand ? 'Tap a day to change it. A day you leave out shows as "No report".' : 'These come in by themselves. Tap a day only if you want to change it.' ?></p><ul>
<?php for ($i = 0; $i < 30; $i++) {
        $d = as_day($i); $x = $E[$d] ?? null; $t = $x && $x[2] ? $x[0] : null; $o = $a['official'][$d] ?? null; $lock = $x[3] ?? ''; $b = $a['back'][$d] ?? null; ?>
<li<?= $d === $day ? ' class="on"' : '' ?>><a href="<?= au_h($self) ?>?day=<?= $d ?>"><?= au_h(ucfirst($i < 7 ? as_ago($d) : date('l, M j', (int)strtotime($d . ' 12:00')))) ?></a><span><?php
        if ($lock !== '') { echo 'None<small>all of it is on ', date('l, M j', (int)strtotime($lock . ' 12:00')), $o ? ', official ' . $n1($o) . ' in' : '', '</small>'; }
        elseif ($t !== null) { echo '<b>', $n1($t), ' in</b><small>measured here', $o !== null ? ', official ' . $n1($o) . ' in' : '', '</small>'; }
        elseif ($x && $o === null && $d >= $yest) { echo '<b>', $n1($x[0]), ' in</b><small>typed in by you, ', date('g:i a', $x[1]), '</small>'; }
        elseif ($b !== null) { echo $b > 0 ? '<b>' . $n1($b) . ' in</b>' : 'None', '<small>backup, ', au_h($a['backup']), '</small>'; }
        elseif ($o !== null) { echo $o > 0 ? '<b>' . $n1($o) . ' in</b><small>official</small>' : 'None'; }
        else { echo '<span class="q">', $i === 0 ? 'Not yet' : ($hand ? 'No report' : 'No report yet'), '</span>'; } ?></span><?php
        if ($lock === '' && ($t !== null || $x && $o === null && $d >= $yest)) { ?><form method="post" action="<?= au_h($self) ?>"><input type="hidden" name="do" value="remove"><input type="hidden" name="f" value="<?= $form ?>"><input type="hidden" name="day" value="<?= $d ?>"><button class="sm"><?= $hand || $t === null ? 'Remove' : 'Use official' ?></button></form><?php } ?></li>
<?php } ?></ul></section>
<form class="end" method="post" action="<?= au_h($self) ?>"><input type="hidden" name="do" value="out"><input type="hidden" name="f" value="<?= $form ?>"><button class="sm">Sign out</button></form>
<?php } ?>
<p class="q end" style="padding-top:16px"><a style="color:#bfe6ff" href="<?= au_h($s['base']) ?>">To the website</a></p></main></body></html>
