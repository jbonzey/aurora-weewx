/* The radar times and pictures for map.php, straight from NOAA (MRMS, opengeo.ncep.noaa.gov), repainted in the colors of this map.
   Two pictures for each time: how strong the echo is, and what reaches the ground (rain or snow). Only what reaches the ground is drawn.
   Lower 48 states, Alaska and Hawaii: the place in the settings decides which one.
   Copyright (c) 2026 John Bonzey
   Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
   Version 0.9.0   01-Jan-2027
   Revision history
     0.9.0  01-Jan-2027  a longer wait when NOAA has answered and the picture is on its way
     0.4.0  27-Dec-2026  first version */
var RAD = {
  frames: 12,           /* 12 frames, 10 minutes apart = 2 hours */
  nws: '',              /* the nearest National Weather Service radar loop, the backup */
  wait: 8000,           /* NOAA has not answered after 8 seconds: show the National Weather Service loop */
  most: 20000,          /* NOAA has answered and the newest picture is on its way: wait this long for it */
  every: 300000         /* look for new radar every 5 minutes */
};
(function () {          /* to try the other two: map.php?look=alaska or map.php?look=hawaii */
  var m = /[?&]look=(alaska|hawaii)\b/.exec(location.search), a = m && { alaska: ['58.30,-134.42', 'Juneau', 'America/Juneau', 'PACG'], hawaii: ['21.31,-157.86', 'Honolulu', 'Pacific/Honolulu', 'PHMO'] }[m[1]];
  if (a) { AURORA.point = a[0]; AURORA.town = a[1]; AURORA.tz = a[2]; AURORA.radar = a[3]; }
})();
RAD.near = function (r) { if (/^[A-Z]{4}$/.test(r || '')) { RAD.nws = 'https://radar.weather.gov/ridge/standard/' + r + '_loop.gif'; } };
RAD.near(AURORA.radar);
if (!RAD.nws) {         /* not in the settings: the Weather Service knows which one is nearest */
  fetch('https://api.weather.gov/points/' + AURORA.point).then(function (r) { return r.json(); }).then(function (j) { RAD.near(j.properties.radarStation); }).catch(function () {});
}
RAD.stamp = function (t, withDay) {
  var o = { timeZone: AURORA.tz, hour: 'numeric', minute: '2-digit' };
  if (withDay) { o.weekday = 'short'; o.month = 'short'; o.day = 'numeric'; }
  return new Date(t * 1000).toLocaleString('en-US', o);
};
/* Also look right away when someone comes back to a sleeping tab, wakes the iPad, or gets their internet back */
RAD.keepFresh = function (load) {
  var last = 0;
  function go(min) { if (!document.hidden && Date.now() - last > min) { last = Date.now(); load(); } }
  setInterval(function () { go(RAD.every - 5000); }, 15000);
  document.addEventListener('visibilitychange', function () { go(60000); });
  window.addEventListener('pageshow', function (e) { if (e.persisted) { go(0); } });
  window.addEventListener('online', function () { go(5000); });
  go(0);
};
RAD.isOld = function (t) { return Date.now() / 1000 - t > 2400; };
(function () {
  var P = AURORA.point.split(',').map(Number), AREA = '';      /* the edges of NOAA's three maps */
  [['conus', 20, 50.5, -130, -60], ['alaska', 50.5, 72, -176, -126], ['hawaii', 15, 26, -164, -151]].forEach(function (a) { if (P[0] > a[1] && P[0] < a[2] && P[1] > a[3] && P[1] < a[4]) { AREA = a[0]; } });
  var HOST = 'https://opengeo.ncep.noaa.gov/geoserver/' + AREA + '/', REF = AREA + '_bref_qcd', TYP = AREA + '_pcpn_typ', EDGE = 20037508.342789244, STEP = 600, PAD = 2;
  RAD.size = 1024; RAD.deep = 7;                             /* big pieces = few questions to NOAA. Closer in than 7 its picture has no more detail */
  RAD.tile = function (path, z, x, y) { return path + '/' + z + '/' + x + '/' + y; };
  function times(layer) {                                    /* the times NOAA has now, oldest first */
    return fetch(HOST + layer + '/ows?service=wms&version=1.3.0&request=GetCapabilities', { cache: 'no-store' })
      .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.text(); })
      .then(function (t) {
        var m = /<Dimension[^>]*name="time"[^>]*>([^<]*)</.exec(t);
        var l = (m ? m[1] : '').split(',').map(function (s) { s = s.trim(); return { iso: s, t: Date.parse(s) / 1000 }; }).filter(function (o) { return /^[\w:.-]+$/.test(o.iso) && o.t > 0; });
        if (!l.length) { throw new Error('no times'); }
        return l.sort(function (a, b) { return a.t - b.t; });
      });
  }
  /* one picture for every 10 minutes of the clock, so that a new look needs only the newest one */
  RAD.list = function (done, again) {
    if (!AREA) { return; }                                   /* outside NOAA's maps: never an empty map, that looks like clear skies */
    Promise.all([times(REF), times(TYP)]).then(function (a) {
      var ref = a[0], typ = a[1], last = Math.floor(ref[ref.length - 1].t / STEP) * STEP, l = [];
      for (var i = RAD.frames - 1; i >= 0; i--) {
        var s = last - i * STEP, r = ref.filter(function (o) { return o.t >= s && o.t < s + 300; })[0];
        if (!r) { continue; }
        var k = typ.reduce(function (p, o) { return Math.abs(o.t - r.t) < Math.abs(p.t - r.t) ? o : p; });
        if (Math.abs(k.t - r.t) <= 300) { l.push({ time: s, path: 'noaa/' + r.iso + '/' + k.iso }); }
      }
      if (l.length) { done(l); }
    }).catch(function () { if (!again) { setTimeout(function () { RAD.list(done, true); }, 15000); } });     /* no answer: the map shows its backup after RAD.wait, and this asks once more */
  };
  function picture(layer, iso, box, n, stop) {
    return fetch(HOST + layer + '/ows?SERVICE=WMS&VERSION=1.3.0&REQUEST=GetMap&LAYERS=' + layer + '&STYLES=&CRS=EPSG:3857&BBOX=' + box + '&WIDTH=' + n + '&HEIGHT=' + n +
      '&FORMAT=image/png&TRANSPARENT=true&TIME=' + encodeURIComponent(iso), { signal: stop }).then(function (r) {
      if (!r.ok || !/^image\/png/.test(r.headers.get('content-type') || '')) { throw new Error('radar piece missing'); }
      return r.blob();
    });
  }

  /* the painter. It stands on its own, because it runs in a worker where the browser can do that */
  function painter() {
    var KEY = '8e847890876f928a66948e5e9591579b975da09d66a5a56facab7ab1b283b7b88cbebf97c5c5a0cbcda8d2d3b4ccceb3c5c9b4bdc2b4b8bdb5b1b7b6abb1b4a5acb5a0a6b69ba0b5959bb58d94b2828caf7886ad6e7ea96477a75e72a5586da35268a34a63a14360a0486ca74f7baf548cb85a9bc35faacc5cb4c65bbcbe5ac3b656ccab55d4a347d5893ad56d2cd5511fd43713d31b0fc6160fb6160ca8130d98120c8a0f0c800e0c780d0b6f0c0c650d0e5e0937750966910797aa06c7c406f6de08fada0af7d013f2c71feebd26ebb42bedb228f1b320f4b215f8b20def7318ec0405d80709c80a0cb40e0ea50f11a20f0fa50b0ca90708ab0504b55759fae6fff4cbfdeeaefce795fae279f8e676faec76fbf176fcf777fadf4ef09a03f48b02ea7a01e26a01d85309b8';                                       /* NOAA's key: one color for every 1 dBZ, from -27 */
    var KINDS = [[0, 80, 170], [200, 200, 200], [255, 45, 45], [145, 0, 145], [115, 255, 255], [0, 250, 0], [0, 150, 0]];   /* [1] = snow */
    var RAIN = [[8, 15, 138, 28], [25, 10, 107, 20], [38, 216, 192, 0], [46, 208, 138, 0], [55, 192, 48, 0]], SNOW = [[5, 143, 234, 242], [18, 98, 191, 240], [32, 63, 149, 230]];
    var key = KEY.match(/.{6}/g).map(function (h) { return [0, 2, 4].map(function (i) { return parseInt(h.substr(i, 2), 16); }); });
    function near(list, r, g, b) { var best = 0, far = 1e9; list.forEach(function (c, i) { var d = (c[0] - r) * (c[0] - r) + (c[1] - g) * (c[1] - g) + (c[2] - b) * (c[2] - b); if (d < far) { far = d; best = i; } }); return best; }
    function table(list, f) { var t = new Float32Array(32768); for (var i = 0; i < 32768; i++) { t[i] = f(near(list, (i >> 10) * 8 + 4, (i >> 5 & 31) * 8 + 4, (i & 31) * 8 + 4)); } return t; }
    var DBZ = table(key, function (i) { return Math.max(0, i - 27); }), SNOWY = table(KINDS, function (i) { return i === 1 ? 1 : 0; });
    function ramp(s) {                                       /* color for every quarter dBZ, 0 to 75 */
      var o = new Uint8Array(301 * 3);
      for (var i = 0; i < 301; i++) {
        var v = i / 4, k = 0; while (k < s.length - 2 && v > s[k + 1][0]) { k++; }
        var p = Math.max(0, Math.min(1, (v - s[k][0]) / (s[k + 1][0] - s[k][0])));
        for (var c = 0; c < 3; c++) { o[i * 3 + c] = Math.round(s[k][c + 1] + p * (s[k + 1][c + 1] - s[k][c + 1])); }
      }
      return o;
    }
    var R = ramp(RAIN), S = ramp(SNOW);
    function canvas(n) { if (typeof OffscreenCanvas !== 'undefined') { return new OffscreenCanvas(n, n); } var c = document.createElement('canvas'); c.width = c.height = n; return c; }
    function pixels(blob, n) { return createImageBitmap(blob).then(function (b) { var x = canvas(n).getContext('2d', { willReadFrequently: true }); x.drawImage(b, 0, 0); return x.getImageData(0, 0, n, n).data; }); }
    function soft(a, n) {                                    /* a light blur, so that the squares don't show */
      var b = new Float32Array(a.length), i, x, y;
      for (y = 0; y < n; y++) { for (x = 1, i = y * n + 1; x < n - 1; x++, i++) { b[i] = (a[i - 1] + 2 * a[i] + a[i + 1]) / 4; } }
      for (y = 1; y < n - 1; y++) { for (x = 1, i = y * n + 1; x < n - 1; x++, i++) { a[i] = (b[i - n] + 2 * b[i] + b[i + n]) / 4; } }
      return a;
    }
    return function (ref, typ, n, pad) {
      return Promise.all([pixels(ref, n), pixels(typ, n)]).then(function (p) {
        var a = p[0], t = p[1], z = new Float32Array(n * n), has = new Float32Array(n * n), sno = new Float32Array(n * n), any = false, m = n - 2 * pad, i, j;
        for (i = 0, j = 0; i < n * n; i++, j += 4) {
          if (a[j + 3] > 99) { z[i] = DBZ[(a[j] >> 3) << 10 | (a[j + 1] >> 3) << 5 | a[j + 2] >> 3]; }
          if (t[j + 3] > 99) { any = true; has[i] = 1; sno[i] = SNOWY[(t[j] >> 3) << 10 | (t[j + 1] >> 3) << 5 | t[j + 2] >> 3]; }
        }
        var c = canvas(m), x = c.getContext('2d');
        if (any) {
          soft(z, n); soft(has, n); soft(sno, n);
          var im = x.createImageData(m, m), o = im.data;
          for (var y = 0; y < m; y++) {
            for (i = (y + pad) * n + pad, j = y * m * 4; j < (y + 1) * m * 4; i++, j += 4) {
              var al = Math.max(0, Math.min(1, (has[i] - 0.35) / 0.3)) * Math.max(0, Math.min(1, (z[i] - 3) / 3));
              if (!al) { continue; }
              var k = Math.min(300, Math.round(z[i] * 4)) * 3, q = sno[i] > has[i] / 2 ? S : R;
              o[j] = q[k]; o[j + 1] = q[k + 1]; o[j + 2] = q[k + 2]; o[j + 3] = al * 255;
            }
          }
          x.putImageData(im, 0, 0);
        }
        return c.convertToBlob ? c.convertToBlob() : new Promise(function (ok) { c.toBlob(ok); });
      }).then(function (b) { return b.arrayBuffer(); });
    };
  }
  var worker = null, asked = {}, count = 0, here = null;
  try {
    worker = typeof OffscreenCanvas !== 'undefined' && new Worker(URL.createObjectURL(new Blob(['var paint=(' + painter + ')();onmessage=function(e){var d=e.data;paint(d.a,d.b,d.n,d.p).then(function(r){postMessage({id:d.id,r:r},[r])}).catch(function(){postMessage({id:d.id})})}'])));
    if (worker) {
      worker.onmessage = function (e) { var f = asked[e.data.id]; delete asked[e.data.id]; if (f) { f(e.data.r); } };
      worker.onerror = function () { worker = null; Object.keys(asked).forEach(function (i) { asked[i](null); }); asked = {}; };
    }
  } catch (e) { worker = null; }
  function self(a, b, n) { here = here || painter(); return here(a, b, n, PAD); }
  function paint(a, b, n) {
    if (!worker) { return self(a, b, n); }
    return new Promise(function (ok) { asked[++count] = ok; worker.postMessage({ id: count, a: a, b: b, n: n, p: PAD }); }).then(function (r) { return r || self(a, b, n); });
  }
  RAD.paint = function (url, stop) {                         /* one piece of the map: noaa/time/time/z/x/y */
    var u = url.split('/'), w = 2 * EDGE / Math.pow(2, u[3]), n = RAD.size + 2 * PAD, d = w * PAD / RAD.size, x = -EDGE + u[4] * w, y = EDGE - u[5] * w;
    var box = [x - d, y - w - d, x + w + d, y + d].join(',');
    return Promise.all([picture(REF, u[1], box, n, stop), picture(TYP, u[2], box, n, stop)]).then(function (p) { return paint(p[0], p[1], n); }).then(function (r) { return { data: r }; });
  };
})();
