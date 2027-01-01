<?php
// map.php - the moving radar map, centered on the station.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.9.0   01-Jan-2027
// Revision history
//   0.9.0  01-Jan-2027  the newest radar picture comes first, the older ones after it; the backup radar no longer flashes up while the picture is on its way
//   0.7.7  30-Dec-2026  the credits go away 5 seconds after the map is drawn; they stay in the bottom line and under About (OpenStreetMap allows this)
//   0.6.2  29-Dec-2026  the map no longer shakes when the list below it changes; on the phone the credits are only below the map
//   0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
//   0.3.0  27-Dec-2026  first version for any place
// ?small=1 = the little one on the phone's first screen, ?phone=1 = the phone's radar screen.
declare(strict_types=1);
require __DIR__ . '/../aurora/setup.php';
$s = au_settings(); $v = au_version(); $small = isset($_GET['small']); $phone = isset($_GET['phone']);
au_no_store();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Radar around <?= au_h($s['town']) ?></title>
<?= au_js($s) ?>
<link rel="stylesheet" href="maplibre-gl.css?v=<?= $v ?>">
<style>
html,body{margin:0;height:100%;background:#181b20;font-family:Arial,Helvetica,sans-serif;color:#fff}
body{display:flex;flex-direction:column}
#wrap{position:relative;flex:1;min-height:200px;background:#111418}
#map{position:absolute;inset:0}
#nws{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;background:#111418;display:none;z-index:3}
#note{position:absolute;left:0;top:0;z-index:4;padding:6px 10px;background:#ffcc00;color:#111;font-size:13px;font-weight:bold;max-width:calc(100% - 72px);display:none}
#ctl{display:flex;align-items:center;gap:12px;padding:6px 12px 0}
/* a small round button. ::before makes the part that can be tapped bigger than the part that is seen */
#play{position:relative;flex:none;width:24px;height:24px;padding:0;border:0;border-radius:50%;background:#ff3ea5;color:#181b20;cursor:pointer}
#play::before{content:"";position:absolute;inset:-9px -10px}
#play svg{display:block;width:24px;height:24px;fill:currentColor}
#play .go,#play.off .stop{display:none}#play.off .go{display:inline}
#scrub{flex:1;min-width:60px;height:32px;margin:0;accent-color:#ff3ea5}
#time{font-size:16px;min-width:158px;text-align:right}
#al{display:flex;flex-wrap:wrap;align-items:center;gap:6px 18px;padding:9px 12px 0;font-size:14px;min-height:18px}
#al span{display:flex;align-items:center;gap:7px}
#al i{box-sizing:border-box;width:22px;height:16px}
#al b{color:#ffcc00}
#al u{text-decoration:none}
#al button{height:32px;padding:0 12px;border:1px solid #6b7480;background:#20242b;color:#fff;font:bold 13px Arial,Helvetica,sans-serif;cursor:pointer}
#al em{font-style:normal;color:#cfd6df}
.maplibregl-popup-content{background:#20242b!important;color:#fff;border:1px solid #6b7480;font-size:15px;padding:12px 30px 12px 12px}
.maplibregl-popup-close-button{color:#fff;font-size:20px}
.maplibregl-popup-tip{border-top-color:#6b7480!important;border-bottom-color:#6b7480!important}
.hits{max-height:230px;overflow:auto}
.hit{padding-left:10px;border-left:6px solid}
.hit+.hit{margin-top:10px}
.hit b{display:block;font-size:17px}
#key{display:flex;gap:26px;padding:2px 12px 10px;font-size:14px}
.k{flex:1;display:flex;align-items:center;gap:8px}
.k i{flex:1;height:13px}
.k small{font-size:12px;color:#cfd6df}
.rain{background:linear-gradient(90deg,#0f8a1c,#0a6b14,#d8c000,#d08a00,#c03000)}
.snow{background:linear-gradient(90deg,#8feaf2,#62bff0,#3f95e6)}
#pin{width:14px;height:14px;border-radius:50%;background:#ff3ea5;border:2px solid #fff;box-shadow:0 0 0 2px #111}
#pin b{position:absolute;left:20px;top:0;font-size:15px;text-shadow:0 0 3px #000,0 0 3px #000,0 0 3px #000}
.maplibregl-ctrl-attrib,.maplibregl-ctrl-attrib a{color:#111!important}.maplibregl-ctrl-attrib{font-size:11px!important;transition:opacity .6s,visibility .6s}.seen .maplibregl-ctrl-attrib{opacity:0;visibility:hidden}
button:focus-visible,input:focus-visible{outline:3px solid #fff;outline-offset:2px}
@media(max-width:480px){#time{font-size:14px;min-width:0;white-space:nowrap}#key{gap:12px}.k small{display:none}}
<?php if ($small) { ?>#key,#play,#scrub,.maplibregl-ctrl-top-right{display:none}#al{display:none}#wrap{min-height:0}#ctl{position:absolute;left:0;top:0;z-index:2;padding:4px 9px;background:#181b20cc}#time{flex-basis:auto!important;min-width:0;font-size:14px}.maplibregl-ctrl-attrib{font-size:9px!important}<?php } ?>
<?php if ($phone) { /* the credits are below the map on the phone's page, and that page makes the frame as high as the list needs */ ?>.maplibregl-ctrl-attrib{display:none}#ctl,#al,#key{flex:none}<?php } ?>
</style>
</head>
<body>
<div id="wrap"><div id="map"></div><img id="nws" alt="National Weather Service radar loop<?= $s['radar_name'] !== '' ? ', ' . au_h($s['radar_name']) : '' ?>"><div id="note"></div></div>
<div id="ctl"><button id="play" type="button" aria-label="Pause"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="stop" d="M8 7h3v10H8zM13 7h3v10h-3z"/><path class="go" d="M9.5 6.8v10.4L17.5 12z"/></svg></button><input id="scrub" type="range" min="0" max="11" value="11" aria-label="Radar time"><div id="time">Loading</div></div>
<div id="al" role="status"></div>
<div id="key"><div class="k"><b>Rain</b><small>Light</small><i class="rain"></i><small>Heavy</small></div><div class="k"><b>Snow</b><small>Light</small><i class="snow"></i><small>Heavy</small></div></div>
<script src="maplibre-gl.js?v=<?= $v ?>"></script>
<script src="noaa.js?v=<?= $v ?>"></script>
<script src="alerts.js?v=<?= $v ?>"></script>
<script>
(function () {
  var $ = function (i) { return document.getElementById(i); };
  var list = [], at = 0, timer = null, playing = true, map, under, ready = false, nws = false, nwsAt = 0, wait = null, want = 0, was = false, rest = [], first = null, slow = null, late = false;
  var alerts = null, alertState = 'wait', moved = null, exact = false, seat = '', all = true;         /* all = draw watches and advisories too, not only the warnings. On from the start; the button under the map switches */
  function note(t) { $('note').textContent = t; $('note').style.display = t ? 'block' : 'none'; }
  var P = AURORA.point.split(',').map(Number), small = <?= $small ? 'true' : 'false' ?>;     /* rounded: about half a mile */
  $('nws').onerror = function () { this.style.visibility = 'hidden'; if (nws) { note('The radar is not available right now. This map keeps trying.'); $('al').style.display = ''; alertKey(); } };   /* the map is in sight: keep the alerts on it */
  $('nws').onload = function () { this.style.visibility = ''; if (nws) { $('al').style.display = 'none'; note('Backup radar, from the National Weather Service. Not every alert is on it.'); } };
  function backup(on) {
    if (on && (!nws || Date.now() - nwsAt > 240000)) { nwsAt = Date.now(); if (RAD.nws) { $('nws').src = RAD.nws + '?t=' + nwsAt; } }
    if (on === nws) { return; }
    nws = on;
    $('nws').style.display = on ? 'block' : 'none';
    $('ctl').style.display = $('key').style.display = on ? 'none' : '';
    $('al').style.display = on && RAD.nws ? 'none' : '';
    if (map) { map.resize(); }
    note(on && !RAD.nws ? 'The radar is not available right now. This map keeps trying.' : '');
  }
  try {
    map = new maplibregl.Map({
      container: 'map', style: 'https://tiles.openfreemap.org/styles/dark',
      center: [P[1], P[0]], zoom: small ? 5.6 : window.innerWidth <= 480 ? 6 : 6.6, minZoom: 4, maxZoom: 12,
      dragRotate: false, pitchWithRotate: false, touchPitch: false, scrollZoom: false,
      attributionControl: false
    });
  } catch (e) { backup(true); setInterval(function () { if (!document.hidden) { backup(true); } }, RAD.every); return; }
  /* fetch the pieces ourselves, so that "not found" counts as missing too; the map would skip it without a word */
  maplibregl.addProtocol('radar', function (q, stop) {
    return RAD.paint(q.url.slice(8), stop.signal);
  });
  map.touchZoomRotate.disableRotation();
  map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');
  map.addControl(new maplibregl.AttributionControl({ compact: false, customAttribution: 'Radar: NOAA' }), 'bottom-right');
  map.once('load', function () { setTimeout(function () { document.body.className = 'seen'; }, 5000); });

  /* Make the dark map easier to read: gray land, darker water, no roads, brighter town names */
  function tone() {
    map.getStyle().layers.forEach(function (l) {
      var s = l['source-layer'], id = l.id;
      if (l.type === 'background') { map.setPaintProperty(id, 'background-color', '#2b2f35'); }
      else if (s === 'water' && l.type === 'fill') { map.setPaintProperty(id, 'fill-color', '#111418'); }
      else if (s === 'waterway' && l.type === 'line') { map.setPaintProperty(id, 'line-color', '#111418'); }
      else if (s === 'landcover' || s === 'landuse') { map.setLayoutProperty(id, 'visibility', 'none'); }
      else if (s === 'place' && l.type === 'symbol') {
        map.setPaintProperty(id, 'text-color', '#f0f2f5');
        map.setPaintProperty(id, 'text-halo-color', '#0b0d10');
        map.setPaintProperty(id, 'text-halo-width', 1.5);
        map.setPaintProperty(id, 'text-halo-blur', 0);
        map.setLayoutProperty(id, 'text-transform', 'none');
        map.setLayoutProperty(id, 'text-size', id === 'place_city_large' ? 15 : 13);
      }
      else if (s === 'transportation' || s === 'transportation_name') { map.setLayoutProperty(id, 'visibility', 'none'); }   /* no roads */
      else if (s === 'boundary' && l.type === 'line') { map.setPaintProperty(id, 'line-color', '#aab2bd'); }
      if (!under && s === 'transportation') { under = id; }
    });
    /* Slide the state lines under the water, so the boundary lines out in the ocean don't show */
    if (map.getLayer('water')) {
      map.getStyle().layers.forEach(function (l) { if (l['source-layer'] === 'boundary' && l.type === 'line') { map.moveLayer(l.id, 'water'); } });
    }
  }
  /* the weather alerts: boxes for storm warnings, plain borders for counties and zones. See alerts.js */
  function shape(type, coordinates, p) { return { type: 'Feature', geometry: { type: type, coordinates: coordinates }, properties: p }; }
  function onScreen() { var v = map.getBounds(); return [v.getWest(), v.getSouth(), v.getEast(), v.getNorth()]; }
  /* The key lists what can be seen in the part of the map on screen. same = the map only got another height, nobody moved it: then the key may grow but
     not shrink, because a shorter key makes the map higher, which can bring the line back that just went, and so on: the map would shake */
  function alertKey(same) {
    if (!ready) { return; }
    var v = onScreen(), kinds = [];
    function seen(x) {
      return x.polys.some(function (p) {
        var b = [999, 999, -999, -999];
        p[0].forEach(function (q) { b = [Math.min(b[0], q[0]), Math.min(b[1], q[1]), Math.max(b[2], q[0]), Math.max(b[3], q[1])]; });
        return b[2] > v[0] && b[0] < v[2] && b[3] > v[1] && b[1] < v[3];
      });
    }
    if (alerts) {
      alerts.borders.forEach(function (s) { if (s.areas.some(seen)) { kinds.push(s.kind); } });
      alerts.boxes.forEach(function (b) { if (seen(b)) { kinds.push(b.kind); } });
    }
    var el = $('al'), high = el.offsetHeight;
    el.style.minHeight = '';
    ALERTS.key(el, kinds, alertState, !!alerts && ALERTS.inView(v).some(function (s) { return alerts.sea[s]; }), all, function () { all = !all; drawAlerts(); });
    if (same === true && el.offsetHeight < high) { el.style.boxSizing = 'border-box'; el.style.minHeight = high + 'px'; }
  }
  function drawAlerts() {
    if (!ready || !alerts) { return; }
    var area = [], line = [];
    exact = map.getZoom() >= 8.5;                /* zoomed in close: draw every small bend of the borders */
    function info(x) { return { kind: x.kind, start: x.start, end: x.end, open: x.open, area: x.area }; }
    function edge(kind, lines, box) { if (lines.length) { line.push(shape('MultiLineString', lines, { color: ALERTS.kind(kind).color, edge: ALERTS.kind(kind).edge, box: box })); } }
    function draw(l) { return exact ? l : ALERTS.plain(l); }
    alerts.borders.forEach(function (s) {
      s.areas.forEach(function (x) { area.push(shape('MultiPolygon', x.polys, info(x))); });
      if (!all && !ALERTS.first(s.kind)) { return; }
      edge(s.kind, s.inner.map(draw), 0);
      edge(s.kind, s.edge.map(draw).concat(s.single), ALERTS.kind(s.kind).type === 'Warning' ? 2 : 1);
    });
    alerts.boxes.forEach(function (b) { area.push(shape('MultiPolygon', b.polys, info(b))); });
    alerts.drawn.forEach(function (b) { if (ALERTS.storm(b.kind)) { edge(b.kind, b.lines, 3); } else if (all || ALERTS.first(b.kind)) { edge(b.kind, b.lines, ALERTS.first(b.kind) ? 2 : 1); } });
    area = { type: 'FeatureCollection', features: area }; line = { type: 'FeatureCollection', features: line };
    if (map.getSource('alert-line')) { map.getSource('alert-area').setData(area); map.getSource('alert-line').setData(line); alertKey(); return; }
    var top = map.getStyle().layers.filter(function (l) { return l['source-layer'] === 'place' && l.type === 'symbol'; })[0];
    top = top && top.id;                         /* town names stay on top of the lines */
    map.addSource('alert-area', { type: 'geojson', data: area });
    map.addSource('alert-line', { type: 'geojson', data: line });
    map.addLayer({ id: 'alert-area', type: 'fill', source: 'alert-area', paint: { 'fill-color': '#fff', 'fill-opacity': 0.004, 'fill-antialias': false } }, top);   /* can't be seen: only there to be tapped */
    /* from below to above: thin lines between counties, borders of watches and advisories, borders of warnings, storm warnings. Each with a thin edge, so it shows on any color of radar */
    [1, 2, 3, 3.2].forEach(function (wide, box) {
      if (small) { wide *= 0.75; }
      map.addLayer({ id: 'alert-under' + box, type: 'line', source: 'alert-line', filter: ['==', ['get', 'box'], box], layout: { 'line-join': 'round' }, paint: { 'line-color': ['get', 'edge'], 'line-width': wide + (box ? 1.6 : 0.8) } }, top);
      map.addLayer({ id: 'alert-' + box, type: 'line', source: 'alert-line', filter: ['==', ['get', 'box'], box], layout: { 'line-join': 'round' }, paint: { 'line-color': ['get', 'color'], 'line-width': wide } }, top);
    });
    map.on('mousemove', 'alert-area', function () { map.getCanvas().style.cursor = 'pointer'; });
    map.on('mouseleave', 'alert-area', function () { map.getCanvas().style.cursor = ''; });
    map.on('click', 'alert-area', function (e) {   /* tap inside one: what it is and when it ends */
      var all = document.createElement('div'), had = {};
      e.features.map(function (f) { return f.properties; }).sort(function (a, b) { return ALERTS.kind(a.kind).rank - ALERTS.kind(b.kind).rank; }).forEach(function (p) {
        var id = p.kind + p.start + p.end + p.area, h = document.createElement('div');
        if (had[id] || p.end < Date.now()) { return; }
        had[id] = 1;
        h.className = 'hit'; h.style.borderColor = ALERTS.kind(p.kind).color;
        h.appendChild(document.createElement('b')).textContent = p.kind;
        [ALERTS.when(p.start, p.end, p.open), p.area].forEach(function (t) { if (t) { h.appendChild(document.createElement('div')).textContent = t; } });
        all.appendChild(h);
      });
      all.className = 'hits';
      if (all.childNodes.length) { new maplibregl.Popup({ maxWidth: '290px' }).setLngLat(e.lngLat).setDOMContent(all).addTo(map); }
    });
    alertKey();
  }
  /* only frames whose pictures really arrived; a missing picture must not look like clear skies */
  function live() { return list.filter(function (f) { return f.good; }); }
  function show(n) {
    var l = live();
    if (!l.length) { return; }
    at = Math.max(0, Math.min(n, l.length - 1));
    list.forEach(function (f) { map.setPaintProperty(f.id, 'raster-opacity', f === l[at] ? 0.85 : 0); });
    $('scrub').max = l.length - 1;
    $('scrub').value = at;
    $('time').textContent = RAD.stamp(l[at].time, true);
    var last = l[l.length - 1].time;
    if (!nws) { note(late && RAD.isOld(last) ? 'Loading the radar...' : RAD.isOld(last) && (last >= want || was) ? 'Radar delayed. Latest is ' + RAD.stamp(last, true) : ''); }      /* the backup radar keeps its own label */
  }
  function step() {
    clearTimeout(timer);
    var n = live().length;
    if (!playing || !n) { return; }
    show((at + 1) % n);
    timer = setTimeout(step, at === n - 1 ? 2000 : 400);
  }
  function drop(f) { if (map.getLayer(f.id)) { map.removeLayer(f.id); } if (map.getSource(f.id)) { map.removeSource(f.id); } }
  /* old frames saved in the browser don't count: is newer radar still missing? */
  function missing() { var l = live(), last = l.length ? l[l.length - 1].time : 0; return RAD.isOld(last) && last < want; }
  function onWay() { return list.some(function (f) { return !f.good && !f.bad && !RAD.isOld(f.time); }); }
  function check() {                             /* nothing usable 8 seconds after asking: NWS loop, or 20 seconds when NOAA has answered and pieces are coming in */
    clearTimeout(wait); clearTimeout(slow); late = false;
    was = $('note').style.display === 'block' && $('note').textContent.indexOf('Loading') !== 0;      /* no "Radar delayed" while newer pictures are still on their way */
    slow = setTimeout(function () { if (!nws && missing()) { late = true; note('Loading the radar...'); } }, 3000);      /* an empty map must not look like clear skies */
    wait = setTimeout(function () {
      if (!missing()) { return; }
      if (!onWay()) { late = false; backup(true); return; }
      more();                                    /* the newest is slow: the one before it may be faster */
      wait = setTimeout(function () { late = false; if (missing()) { backup(true); } }, RAD.most - RAD.wait);
    }, RAD.wait);
  }
  function add(f) {
    list.push(f);
    list.sort(function (a, b) { return a.time - b.time; });
    map.addSource(f.id, { type: 'raster', tileSize: RAD.size, maxzoom: RAD.deep, tiles: ['radar://' + RAD.tile(f.path, '{z}', '{x}', '{y}')] });
    map.addLayer({ id: f.id, type: 'raster', source: f.id, paint: { 'raster-opacity': 0, 'raster-opacity-transition': { duration: 0 }, 'raster-fade-duration': 0 } }, under);
  }
  function more() { first = null; rest.splice(0).forEach(add); }      /* the older pictures, newest first */
  function load() {
    if (!ready) { want = Infinity; check(); return; }
    want = Infinity;
    check();
    RAD.list(function (got) {
      want = got[got.length - 1].time;
      var l = live(), wasLast = !l.length || at === l.length - 1, t = l.length ? l[at].time : 0;
      list = list.filter(function (f) { if (f.good) { return true; } drop(f); return false; });   /* try failed ones again */
      /* the newest picture goes first, by itself, because that is the one people want to see. The others follow as soon as it is there */
      rest = got.filter(function (f) { return !list.some(function (x) { return x.time === f.time; }); }).reverse();
      rest.forEach(function (f) { f.id = 'r' + f.time; f.good = f.bad = false; });
      first = rest.shift() || null;
      if (first) { add(first); }
      while (live().length > RAD.frames) { drop(live()[0]); list.splice(list.indexOf(live()[0]), 1); }
      l = live();
      if (l.length) { show(wasLast ? l.length - 1 : Math.max(0, l.findIndex(function (f) { return f.time >= t; }))); }
    });
  }
  /* a time counts only when every piece of its picture has arrived: a missing piece would look like clear skies */
  function whole(f) {
    if (f.good || f.bad || !map.getSource(f.id) || !map.isSourceLoaded(f.id)) { return; }
    var l = live(), end = !l.length || at === l.length - 1, cur = l[at];
    f.good = true;
    if (!RAD.isOld(f.time)) { late = false; }
    if (f === first) { more(); }
    if (nws && !RAD.isOld(f.time)) { backup(false); map.resize(); }
    if (end || !cur) { show(live().length - 1); } else { show(live().indexOf(cur)); }
    if (playing && !timer) { timer = setTimeout(step, 2000); }
  }
  map.on('data', function (e) {
    if (!/^r\d/.test(e.sourceId || '') || !e.tile || e.tile.state !== 'loaded') { return; }
    list.filter(function (x) { return x.id === e.sourceId; }).forEach(whole);
  });
  map.on('idle', function () { list.slice().forEach(whole); });
  map.on('error', function (e) {
    if (!/^r\d/.test(e.sourceId || '')) { return; }
    var f = list.filter(function (x) { return x.id === e.sourceId; })[0];
    if (f) { f.bad = true; if (f === first) { more(); } }
    if (list.length && list.every(function (x) { return x.bad && !x.good; })) { backup(true); }
  });
  map.on('load', function () {
    ready = true;
    tone();
    var p = document.createElement('div');
    p.id = 'pin'; p.appendChild(document.createElement('b')).textContent = AURORA.town;
    new maplibregl.Marker({ element: p }).setLngLat([P[1], P[0]]).addTo(map);
    load();
    moved = ALERTS.keep(function () { return ALERTS.inView(onScreen()); }, function (a, state) { alerts = a; alertState = state; drawAlerts(); });
    map.on('moveend', function () {
      var c = map.getCenter(), was = seat; seat = [c.lng.toFixed(5), c.lat.toFixed(5), map.getZoom().toFixed(3), window.innerWidth].join();
      moved(); if (exact !== map.getZoom() >= 8.5) { drawAlerts(); } else { alertKey(was === seat); }
    });
  });
  RAD.keepFresh(load);
  function face() { $('play').className = playing ? '' : 'off'; $('play').setAttribute('aria-label', playing ? 'Pause' : 'Play'); }
  $('play').onclick = function () {
    playing = !playing; face();
    clearTimeout(timer);
    if (playing) { step(); }
  };
  $('scrub').oninput = function () {
    if (!live().length) { return; }
    playing = false; face(); clearTimeout(timer);
    show(Number(this.value));
  };
})();
</script>
</body>
</html>
