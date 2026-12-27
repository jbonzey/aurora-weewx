/* The weather alerts on the moving map. Needs noaa.js first.
   Copyright (c) 2026 John Bonzey
   Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
   Version 0.4.0   27-Dec-2026
   Revision history
     0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
     0.3.0  27-Dec-2026  first version for any place
   Data: National Weather Service, api.weather.gov (free, no key), read by the visitor's browser every 2 minutes.
   Storm warnings come with their own shape and are drawn as a box. The others only list counties or forecast zones; those shapes are in
   zones/, one file for each state, made from api.weather.gov. Each county or zone is drawn with its true border:
   the outside edge of the whole alert at full width, the lines between two of its counties thin.
   Drawn the way the Weather Service draws its radar pictures (radar.weather.gov/ridge/standard): bright lines without a fill, with a thin
   dark edge. Every warning is drawn at once; watches and advisories are named under the map, and a button draws them too.
   Each county or zone shows only its most serious alert, as on the map at weather.gov.
   The map must never look all clear when it is not known to be: anything that could not be loaded or drawn is said on the map. */
var ALERTS = {};
ALERTS.order = [       /* most serious first: this is also the order of the key, and of what is drawn on top */
  'Tornado Warning', 'Extreme Wind Warning', 'Severe Thunderstorm Warning', 'Flash Flood Warning', 'Snow Squall Warning',
  'Dust Storm Warning', 'Tsunami Warning', 'Storm Surge Warning', 'Hurricane Warning', 'Typhoon Warning', 'Tropical Storm Warning',
  'Blizzard Warning', 'Ice Storm Warning', 'Winter Storm Warning', 'Lake Effect Snow Warning', 'High Wind Warning', 'Flood Warning',
  'Extreme Heat Warning', 'Extreme Cold Warning', 'Red Flag Warning', 'Freeze Warning', 'Tornado Watch', 'Severe Thunderstorm Watch',
  'Tsunami Watch', 'Storm Surge Watch', 'Hurricane Watch', 'Typhoon Watch', 'Tropical Storm Watch', 'Winter Storm Watch',
  'Flash Flood Watch', 'Flood Watch', 'High Wind Watch', 'Lake Effect Snow Watch', 'Extreme Heat Watch', 'Extreme Cold Watch',
  'Fire Weather Watch', 'Freeze Watch', 'Winter Weather Advisory', 'Wind Advisory', 'Flood Advisory', 'Heat Advisory',
  'Cold Weather Advisory', 'Dust Advisory', 'Blowing Dust Advisory', 'Dense Fog Advisory', 'Frost Advisory'
];
/* One color for each kind of weather, the same for its warning, watch and advisory. The first line that fits is used.
   A line gets a dark edge, or the second color given here: blue on the blue of falling snow needs a light one */
ALERTS.colors = [
  [/Tornado|Hurricane|Typhoon|Tropical|Storm Surge|Tsunami/, '#ff0000'],                                    /* red */
  [/Thunderstorm/, '#ffff00'],                                                                              /* yellow */
  [/Flood/, '#00ff00'],                                                                                     /* green */
  [/Snow|Winter|Blizzard|Ice|Icing|Sleet|Freez|Frost|Cold|Chill/, '#0a50ff', '#ffffff'],                               /* blue */
  [/Wind|Dust|Sand|Red Flag|Fire|Heat/, '#ff9a00'],                                                         /* orange */
  [/./, '#ffffff']                                                                                          /* white: fog and anything else */
];
ALERTS.skip = /^(Civil|Law|Fire Warning|Shelter|Nuclear|Radiological|Hazardous Materials|Avalanche|Earthquake|Volcano|Child|Blue|911|Local|Evacuation)/;   /* not weather */
ALERTS.sea = /Marine|Coastal|Surf|Tsunami Advisory|Lakeshore|Small Craft|Gale|^Storm W|Hurricane Force|Seas|Spray|Brisk|Low Water|Rip Current|Beach/;   /* only about the coast and the water */
ALERTS.kind = function (event) {      /* color, type and rank; null = not drawn */
  var m = /(Warning|Watch|Advisory)$/.exec(event || '');
  if (!m || ALERTS.skip.test(event) || ALERTS.sea.test(event)) { return null; }
  var all = ALERTS.order, i = all.indexOf(event), t = m[1];
  if (i < 0) { all.forEach(function (n, k) { if (n.slice(-t.length) === t) { i = k + 0.5; } }); }   /* a new kind: after the others of its type */
  var c = ALERTS.colors.filter(function (c) { return c[0].test(event); })[0];
  return { color: c[1], edge: c[2] || '#000000', type: t, rank: i };
};
/* the warnings that belong on a radar picture: short ones, for the storm itself */
ALERTS.storm = function (event) { return /^(Tornado|Severe Thunderstorm|Flash Flood|Snow Squall|Extreme Wind|Dust Storm) Warning$/.test(event); };
/* where each state is: west, south, east, north */
ALERTS.states = {
  AK: [-179.15, 51.22, -129.99, 71.36], AL: [-88.47, 30.22, -84.89, 35.01], AR: [-94.62, 33, -89.64, 36.5], AS: [-171.09, -14.56, -168.14, -11.05],
  AZ: [-114.82, 31.33, -109.05, 37], CA: [-124.41, 32.54, -114.13, 42.01], CO: [-109.06, 36.99, -102.04, 41], CT: [-73.73, 41, -71.79, 42.05],
  DC: [-77.12, 38.81, -76.91, 38.99], DE: [-75.79, 38.45, -75.05, 39.84], FL: [-87.63, 24.63, -80.03, 31], GA: [-85.6, 30.36, -80.84, 35],
  GU: [144.62, 13.25, 144.96, 13.65], HI: [-160.25, 18.91, -154.81, 22.23], IA: [-96.64, 40.38, -90.14, 43.5], ID: [-117.24, 41.99, -110.77, 49],
  IL: [-91.51, 36.97, -87.5, 42.51], IN: [-88.1, 37.77, -84.79, 41.76], KS: [-102.05, 36.99, -94.59, 40], KY: [-89.57, 36.5, -81.97, 39.15],
  LA: [-94.04, 28.93, -89.06, 33.02], MA: [-73.51, 41.24, -69.93, 42.89], MD: [-79.49, 37.93, -75.09, 39.72], ME: [-71.08, 43.07, -66.95, 47.46],
  MI: [-90.42, 41.7, -82.42, 48.18], MN: [-97.24, 43.5, -89.49, 49.39], MO: [-95.77, 36, -89.1, 40.61], MP: [145.12, 14.11, 145.85, 18.81],
  MS: [-91.65, 30.18, -88.1, 35], MT: [-116.05, 44.36, -102.94, 49], NC: [-84.32, 33.84, -75.46, 36.59], ND: [-104.05, 45.93, -96.55, 49],
  NE: [-104.05, 40, -95.31, 43], NH: [-72.56, 42.7, -70.7, 45.31], NJ: [-75.56, 38.95, -73.89, 41.36], NM: [-109.05, 31.33, -103, 37],
  NV: [-120.25, 35, -114.04, 42], NY: [-79.76, 40.5, -71.86, 45.02], OH: [-84.82, 38.4, -80.52, 41.98], OK: [-103, 33.62, -94.43, 37],
  OR: [-124.57, 41.88, -116.46, 46.24], PA: [-80.52, 39.72, -74.69, 42.27], PR: [-67.95, 17.93, -65.25, 18.52], RI: [-71.88, 41.15, -71.12, 42.02],
  SC: [-83.35, 32.03, -78.54, 35.22], SD: [-104.37, 42.48, -96.44, 45.95], TN: [-90.31, 34.98, -81.65, 36.68], TX: [-106.65, 25.84, -93.51, 36.5],
  UT: [-114.05, 37, -109.04, 42], VA: [-83.67, 36.54, -75.26, 39.47], VI: [-65.04, 17.67, -64.57, 18.38], VT: [-73.44, 42.73, -71.47, 45.02],
  WA: [-124.73, 45.53, -116.92, 49], WI: [-92.89, 42.49, -86.84, 47.08], WV: [-82.64, 37.2, -77.72, 40.64], WY: [-111.15, 40.99, -104.05, 45.11]
};
ALERTS.inView = function (b) {        /* b = west, south, east, north of the map on screen */
  return Object.keys(ALERTS.states).filter(function (s) {
    var x = ALERTS.states[s];
    return x[2] > b[0] && x[0] < b[2] && x[3] > b[1] && x[1] < b[3];
  });
};

/* "Until 7:30 PM CST", or "Thu 7 AM to Fri 1 AM CST" when it has not started yet */
ALERTS.when = function (start, end, open) {
  function f(ms, zone) {
    var d = new Date(ms), z = AURORA.tz, o = { timeZone: z, hour: 'numeric', minute: '2-digit' }, day = { timeZone: z, dateStyle: 'short' };
    if (zone) { o.timeZoneName = 'short'; }
    var t = d.toLocaleTimeString('en-US', o).replace(':00', '');
    if (d.toLocaleDateString('en-US', day) === new Date().toLocaleDateString('en-US', day)) { return t; }
    o = { timeZone: z, weekday: 'short' };
    if (Math.abs(ms - Date.now()) > 6 * 86400000) { o.month = 'short'; o.day = 'numeric'; }
    return d.toLocaleDateString('en-US', o) + ' ' + t;
  }
  var to = open ? 'further notice' : f(end, true);
  return start > Date.now() + 60000 ? f(start) + (open ? ' until ' : ' to ') + to : 'Until ' + to;
};
ALERTS.now = function (f) {
  var p = f.properties || {};
  return (p.status || 'Actual') === 'Actual' && p.messageType !== 'Cancel' && Date.parse(p.ends || p.expires) > Date.now();
};
ALERTS.alive = function (f) { return ALERTS.now(f) && !!ALERTS.kind(f.properties.event); };
/* the areas an alert is for: 'forecast/KSZ032', 'county/KSC169' or 'fire/KSZ032'. Fire zones can have another shape under the same number.
   Only in the given states: the part of an alert that is far off the screen is not needed */
ALERTS.areas = function (f, states) {
  return (f.properties.affectedZones || []).map(function (u) { return String(u).split('/zones/')[1] || ''; }).filter(function (c) {
    return /^(forecast|county|fire)\/[A-Z]{2}[CZ]\d{3}$/.test(c) && states.indexOf(c.split('/')[1].slice(0, 2)) >= 0;
  });
};
ALERTS.boxed = function (f) { return !!f.geometry && /Polygon$/.test(f.geometry.type) && !!f.geometry.coordinates; };

/* the shapes. files = the state files so far, single = areas that were not in a file and were asked for one by one */
ALERTS.files = {};
ALERTS.single = {};
ALERTS.shape = function (code) {
  var file = ALERTS.files[code.split('/')[1].slice(0, 2)], c = file && (file.areas[code] || file.areas[code.replace('fire/', 'forecast/')]);
  return c ? { file: file, name: c[0], parts: c[1] } : ALERTS.single[code] || null;
};
/* A line with the points left out that can't be seen when zoomed out (less than about half a mile off). The ends stay, so the lines still meet */
ALERTS.plain = function (l) {
  var keep = {}, todo = [[0, l.length - 1]], w = Math.cos(l[0][1] * Math.PI / 180);
  while (todo.length) {
    var s = todo.pop(), a = l[s[0]], b = l[s[1]], far = 0, at = 0;
    keep[s[0]] = keep[s[1]] = 1;
    for (var i = s[0] + 1; i < s[1]; i++) {
      var x = (b[0] - a[0]) * w, y = b[1] - a[1], u = (l[i][0] - a[0]) * w, v = l[i][1] - a[1], q = x * x + y * y, k = q ? Math.max(0, Math.min(1, (u * x + v * y) / q)) : 0;
      var o = Math.hypot(u - k * x, v - k * y);
      if (o > far) { far = o; at = i; }
    }
    if (far > 0.008) { todo.push([s[0], at], [at, s[1]]); }
  }
  return l.filter(function (p, i) { return keep[i]; });
};
/* Every box is drawn whole, as the Weather Service does. Only a flood box that lies completely inside another one of the same kind
   is left out, because floods often have many boxes on top of each other. A tap still lists them all */
ALERTS.outside = function (boxes) {
  var all = [];
  function inside(p, r) {
    for (var i = 1, odd = false; i < r.length; i++) {
      var a = r[i - 1], b = r[i];
      if ((a[1] > p[1]) !== (b[1] > p[1]) && p[0] < (b[0] - a[0]) * (p[1] - a[1]) / (b[1] - a[1]) + a[0]) { odd = !odd; }
    }
    return odd;
  }
  boxes.forEach(function (b) { b.polys.forEach(function (p) { all.push({ kind: b.kind, r: p[0], lines: p, same: String(p[0]) }); }); });
  return all.filter(function (b, n) {
    return !/^Flood/.test(b.kind) || !all.some(function (o, m) {
      if (m === n || o.kind !== b.kind) { return false; }
      if (o.same === b.same) { return m < n; }                        /* twice the same box: keep the first */
      return o.lines.length === 1 && b.r.every(function (p, k) {      /* corners and the middle of each side */
        var q = b.r[k + 1] || p;
        return inside(p, o.r) && inside([(p[0] + q[0]) / 2, (p[1] + q[1]) / 2], o.r);
      });
    });
  }).map(function (b) { return { kind: b.kind, lines: b.lines }; });
};
/* Turn the Weather Service list into boxes and borders */
ALERTS.read = function (list, states) {
  var out = { boxes: [], borders: [], missing: 0, sea: {} }, by = {};
  list.forEach(function (f) {              /* the states with a coast or ocean alert: not drawn, but the map says so */
    if (ALERTS.now(f) && ALERTS.sea.test(f.properties.event)) { ALERTS.areas(f, states).forEach(function (c) { out.sea[c.split('/')[1].slice(0, 2)] = 1; }); }
  });
  list.filter(ALERTS.alive).forEach(function (f) {
    var p = f.properties, a = { kind: p.event, start: Date.parse(p.onset || p.effective) || 0, end: Date.parse(p.ends || p.expires), open: !p.ends };
    if (ALERTS.boxed(f)) {
      a.area = String(p.areaDesc || ''); a.polys = f.geometry.type === 'MultiPolygon' ? f.geometry.coordinates : [f.geometry.coordinates];
      out.boxes.push(a);
      return;
    }
    ALERTS.areas(f, states).forEach(function (c) {
      if (!ALERTS.shape(c)) { out.missing++; return; }
      var e = by[p.event] = by[p.event] || {}, o = e[c];
      e[c] = o ? { start: Math.min(o.start, a.start), end: Math.max(o.end, a.end), open: o.open || a.open } : a;
    });
  });
  var first = {};                          /* for each area its most serious alert: the only one that is drawn there */
  Object.keys(by).forEach(function (event) {
    Object.keys(by[event]).forEach(function (code) { if (!first[code] || ALERTS.kind(event).rank < ALERTS.kind(first[code]).rank) { first[code] = event; } });
  });
  Object.keys(by).forEach(function (event) {
    var uses = {}, line = {}, b = { kind: event, areas: [], edge: [], inner: [], single: [] };
    Object.keys(by[event]).forEach(function (code) {
      var s = ALERTS.shape(code), w = by[event][code];
      function ring(r) {
        if (!s.file) { if (first[code] === event) { b.single.push(r); } return r; }
        var pts = [];
        r.forEach(function (i) {
          var n = i < 0 ? ~i : i, a = s.file.lines[n], k = code.split('/')[0] + n;      /* counties and zones apart, because they can lie on top of each other */
          if (first[code] === event) { uses[k] = (uses[k] || 0) + 1; line[k] = a; }
          if (i < 0) { a = a.slice().reverse(); }
          pts = pts.concat(pts.length ? a.slice(1) : a);
        });
        return pts;
      }
      b.areas.push({ kind: event, start: w.start, end: w.end, open: w.open, area: s.name + (code.slice(0, 6) === 'county' ? ' County' : ''),
        polys: s.parts.map(function (p) { return p.map(ring); }) });
    });
    /* a line between two areas that are both in the alert is used twice, the outside edge only once. Lines have the same number in every state's file */
    Object.keys(uses).forEach(function (k) { (uses[k] === 1 ? b.edge : b.inner).push(line[k]); });
    out.borders.push(b);
  });
  function most(a, b) { return ALERTS.kind(b.kind).rank - ALERTS.kind(a.kind).rank; }     /* most serious last = on top */
  out.boxes.sort(most); out.borders.sort(most);
  out.drawn = ALERTS.outside(out.boxes);
  return out;
};

/* Keep the alerts current: every 2 minutes, right away when a sleeping page wakes, and when the map moves to another state.
   view() = the states on screen. draw(alerts, state), state = 'ok', 'wait' (still asking), 'part' (some could not be drawn) or 'fail' */
ALERTS.keep = function (view, draw) {
  var list = [], have = [], ok = 0, tried = 0, busy = false, again = false, seen = '';
  function get(url, ms) {
    var c = new AbortController(), t = setTimeout(function () { c.abort(); }, ms);
    return fetch(url, { cache: 'no-cache', signal: c.signal }).then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
      .finally(function () { clearTimeout(t); });
  }
  function covered() { return view().every(function (s) { return have.indexOf(s) >= 0; }); }
  function show() {
    var a = ALERTS.read(list, have), old = Date.now() - ok > 600000;
    var state = !tried ? 'wait' : old || (!covered() && !busy) ? 'fail' : !covered() ? 'wait' : a.missing ? 'part' : 'ok';
    var key = state + a.missing + have.join() + '|' + list.filter(ALERTS.now).map(function (f) { return f.properties.id + f.properties.ends; }).join();
    if (key !== seen) { seen = key; draw(a, state); }
  }
  function shapes(l, want) {                     /* get a state's shapes only when an alert uses them */
    var need = [], states = {};
    l.forEach(function (f) { if (ALERTS.alive(f) && !ALERTS.boxed(f)) { need = need.concat(ALERTS.areas(f, want)); } });
    need.forEach(function (c) { states[c.split('/')[1].slice(0, 2)] = 1; });
    return Promise.all(Object.keys(states).filter(function (s) { return !ALERTS.files[s]; }).map(function (s) {
      return get('zones/' + s + '.json?v=' + AURORA.version, 15000).then(function (j) {
        Object.keys(j.lines).forEach(function (n) {      /* saved as steps from point to point, in thousandths of a degree */
          var x = 0, y = 0, q = j.lines[n], o = [];
          for (var i = 0; i < q.length; i += 2) { x += q[i]; y += q[i + 1]; o.push([x / 1000, y / 1000]); }
          j.lines[n] = o;
        });
        ALERTS.files[s] = j;
      }).catch(function () {});
    })).then(function () {                 /* the Weather Service changes its zones now and then: ask for a new one by itself */
      var gone = need.filter(function (c, i) { return need.indexOf(c) === i && !ALERTS.shape(c); }).slice(0, 25);
      return Promise.all(gone.map(function (c) {
        return get('https://api.weather.gov/zones/' + c, 10000).then(function (z) {
          var g = z.geometry, all = g.type === 'GeometryCollection' ? g.geometries : [g], parts = [];
          all.forEach(function (x) { if (x.type === 'Polygon') { parts.push(x.coordinates); } else if (x.type === 'MultiPolygon') { parts = parts.concat(x.coordinates); } });
          if (parts.length) { ALERTS.single[c] = { file: null, name: z.properties.name, parts: parts }; }
        }).catch(function () {});
      }));
    });
  }
  function load() {
    if (busy) { again = true; return; }
    var want = have.concat(view()).filter(function (s, i, l) { return l.indexOf(s) === i; }).sort();
    if (!want.length) { tried = ok = Date.now(); show(); return; }
    busy = true; again = false;
    get('https://api.weather.gov/alerts/active?status=actual&area=' + want.join(','), 20000).then(function (j) {
      if (!Array.isArray(j.features)) { throw new Error('no list'); }
      return shapes(j.features, want).then(function () { list = j.features; have = want; ok = Date.now(); });
    }).catch(function () {}).then(function () { busy = false; tried = Date.now(); show(); if (again && !covered()) { load(); } });
  }
  function go(min) {
    if (document.hidden) { return; }
    show();                                /* take ended alerts off right away */
    if (Date.now() - tried > min) { load(); }
  }
  setInterval(function () { go(tried - ok > 1000 || !covered() ? 28000 : 118000); }, 10000);   /* sooner after a failure */
  document.addEventListener('visibilitychange', function () { go(20000); });
  window.addEventListener('pageshow', function (e) { if (e.persisted) { go(0); } });
  window.addEventListener('online', function () { go(3000); });
  load();
  return function () { if (!covered()) { load(); show(); } };      /* call this after the map has moved */
};
/* drawn as soon as the map opens: every warning. Watches and advisories wait for the button */
ALERTS.first = function (event) { return ALERTS.kind(event).type === 'Warning'; };
/* The key: only what is on screen. kinds = list of alert names, all = the other alerts are drawn too, flip = what the button does, sea = there are coast or ocean alerts around here */
ALERTS.key = function (el, kinds, state, sea, all, flip) {
  var rest = [], drawn = false;
  el.textContent = '';
  kinds.filter(function (k, i) { return kinds.indexOf(k) === i; }).sort(function (a, b) { return ALERTS.kind(a).rank - ALERTS.kind(b).rank; }).forEach(function (k) {
    var s = document.createElement('span'), i = document.createElement('i'), x = ALERTS.kind(k);
    if (!ALERTS.first(k)) { rest.push(k); if (!all) { return; } }
    if (!ALERTS.storm(k)) { drawn = true; }
    i.style.border = '3px solid ' + x.color;
    if (x.edge !== '#000000') { i.style.boxShadow = '0 0 0 1px ' + x.edge; }
    s.appendChild(i); s.appendChild(document.createTextNode(k)); el.appendChild(s);
  });
  var say = { wait: 'Checking for weather alerts...', fail: 'Weather alerts could not be loaded. There may be some that this map does not show.', part: 'Some weather alerts could not be drawn.' }[state];
  if (say) { el.appendChild(document.createElement('b')).textContent = say; }
  if (drawn) { el.appendChild(document.createElement('u')).textContent = 'Each county shows its most serious alert. Tap it to see the others.'; }
  if (rest.length) {
    if (!all) { el.appendChild(document.createElement('u')).textContent = 'Also in effect here, not drawn: ' + rest.join(', ') + '.'; }
    if (flip) { var go = el.appendChild(document.createElement('button')); go.type = 'button'; go.textContent = all ? 'Show warnings only' : 'Show these too'; go.onclick = flip; }
  }
  say = !say && !kinds.length ? 'No weather alerts on this part of the map.' : '';
  if (sea) { say += (say ? ' ' : '') + 'There are active coast or ocean alerts not on this map.'; }
  if (say) { el.appendChild(document.createElement('em')).textContent = say; }
};
