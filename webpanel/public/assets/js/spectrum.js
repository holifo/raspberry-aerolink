// The Live page's spectra: /live/spectrum every second gives the rows since the last one, two a second,
// 1024 levels each in half dB above -120 dB. Above, the newest row and the last minute's highest; below,
// the waterfall, newest on top. Nothing shows when the station doesn't make a spectrum.
(function () {
  var box = document.getElementById('spectra'), RING = 120, plots = {}, busy = false;
  var STOPS = [[11, 18, 32], [22, 50, 104], [38, 110, 190], [91, 156, 245], [190, 226, 255], [255, 255, 255]];
  var PAL = new Uint8Array(256 * 3);
  // the quiet parts have the box's own colour, which a theme may change (themes.css: --t-ins)
  function palette() {
    var h = /^#(..)(..)(..)$/.exec(getComputedStyle(document.documentElement).getPropertyValue('--spec').trim());
    STOPS[0] = h ? [1, 2, 3].map(function (i) { return parseInt(h[i], 16); }) : [11, 18, 32];
    for (var v = 0; v < 256; v++) {
      var p = v / 255 * (STOPS.length - 1), n = Math.min(STOPS.length - 2, Math.floor(p));
      for (var c = 0; c < 3; c++) { PAL[v * 3 + c] = STOPS[n][c] + (STOPS[n + 1][c] - STOPS[n][c]) * (p - n); }
    }
  }
  palette();
  document.addEventListener('themechange', function () { palette(); Object.keys(plots).forEach(function (k) { paint(plots[k]); }); });
  function el(name, cls, text) {
    var e = document.createElement(name);
    e.className = cls;
    if (text) { e.textContent = text; }
    return e;
  }
  function make(s) {
    var o = { rows: [], queue: [], seq: 0, key: s.link + s.bins + s.centre + s.rate + s.channels.join() };
    o.box = el('section', 'panel spec');
    var head = el('div', 'spec-head');
    head.appendChild(el('h2', '', tr('lv_spectrum', 'Spectrum') + ' · ' + (s.link === 'acars' ? 'ACARS' : 'VDL2')));
    o.read = el('span', 'dim num', '');
    head.appendChild(o.read);
    o.box.appendChild(head);
    var wrap = el('div', 'spec-wrap');
    wrap.dir = 'ltr';                                   // frequencies run to the right in every language
    o.line = el('canvas', 'spec-line');
    o.fall = el('canvas', 'spec-fall');
    o.fall.width = s.bins; o.fall.height = RING;
    o.fall.setAttribute('role', 'img');
    o.fall.setAttribute('aria-label', tr('lv_spec_hint', ''));
    wrap.appendChild(o.line); wrap.appendChild(o.fall);
    s.channels.forEach(function (f) {
      var x = (f - s.centre) / s.rate + 0.5;
      if (x <= 0 || x >= 1) { return; }
      var m = el('span', 'spec-ch');
      m.style.left = x * 100 + '%';
      m.appendChild(el('b', 'num', (f / 1e6).toFixed(3)));
      wrap.appendChild(m);
    });
    o.names = wrap.querySelectorAll('.spec-ch b');
    o.cur = el('span', 'spec-cur');
    wrap.appendChild(o.cur);
    wrap.addEventListener('pointermove', function (e) {
      var r = wrap.getBoundingClientRect(), x = Math.max(0, Math.min(.9999, (e.clientX - r.left) / r.width)), row = o.rows[o.rows.length - 1];
      if (!row) { return; }
      o.cur.style.left = x * 100 + '%';
      o.cur.style.opacity = 1;
      o.x = x;
      say(o, s);
    });
    wrap.addEventListener('pointerleave', function () { o.cur.style.opacity = 0; o.x = null; o.read.textContent = ''; });
    o.wrap = wrap;
    o.box.appendChild(wrap);
    o.box.appendChild(el('p', 'note', tr('lv_spec_hint', '')));
    box.appendChild(o.box);
    return o;
  }
  // channels close together: their names take turns further down
  function names(o) {
    var ends = [], width = o.wrap.clientWidth;
    if (!width || o.named === width) { return; }
    o.named = width;
    Array.prototype.map.call(o.names, function (b) { return { b: b, x: parseFloat(b.parentNode.style.left) * width / 100 }; })
      .sort(function (a, b) { return a.x - b.x; })
      .forEach(function (n) {
        var row = 0;
        while (row < 2 && ends[row] !== undefined && n.x - ends[row] < n.b.offsetWidth + 1) { row++; }
        ends[row] = n.x;
        n.b.style.top = 4 + row * (n.b.offsetHeight + 5) + 'px';
      });
  }
  function say(o, s) {
    if (o.x === null || o.x === undefined) { return; }
    var row = o.rows[o.rows.length - 1];
    o.read.textContent = ((s.centre + (o.x - 0.5) * s.rate) / 1e6).toFixed(3) + ' MHz · ' + Math.round(row[Math.floor(o.x * s.bins)] / 2 - 120) + ' dB';
  }
  // from just under the noise to the strongest signal of the last minute, but at least 25 dB
  function range(o) {
    var last = o.rows[o.rows.length - 1], sorted = Array.prototype.slice.call(last).sort(function (a, b) { return a - b; });
    var low = sorted[Math.floor(sorted.length * 0.3)] - 8, high = low + 50;
    o.rows.forEach(function (r) { for (var i = 0; i < r.length; i += 2) { if (r[i] > high) { high = r[i]; } } });
    var k = o.low === undefined ? 1 : 0.15;
    o.low = k === 1 ? low : o.low + (low - o.low) * k;
    o.high = k === 1 ? high + 4 : o.high + (high + 4 - o.high) * k;
  }
  function paint(o) {
    if (!o.rows.length) { return; }
    range(o);
    names(o);
    var bins = o.fall.width, g = o.fall.getContext('2d'), img = g.createImageData(bins, RING), d = img.data, k = 255 / (o.high - o.low);
    for (var y = 0; y < RING; y++) {
      var row = o.rows[o.rows.length - 1 - y];
      for (var x = 0; x < bins; x++) {
        var q = (y * bins + x) * 4, v = row ? Math.max(0, Math.min(255, Math.round((row[x] - o.low) * k))) * 3 : 0;
        d[q] = PAL[v]; d[q + 1] = PAL[v + 1]; d[q + 2] = PAL[v + 2]; d[q + 3] = 255;
      }
    }
    g.putImageData(img, 0, 0);
    var dpr = window.devicePixelRatio || 1, w = Math.round(o.line.clientWidth * dpr), h = Math.round(o.line.clientHeight * dpr);
    if (o.line.width !== w || o.line.height !== h) { o.line.width = w; o.line.height = h; }
    var c = o.line.getContext('2d'), now = o.rows[o.rows.length - 1], top = new Uint8Array(bins);
    o.rows.forEach(function (r) { for (var i = 0; i < bins; i++) { if (r[i] > top[i]) { top[i] = r[i]; } } });
    c.clearRect(0, 0, w, h);
    c.font = 10 * dpr + 'px sans-serif';
    for (var db = Math.ceil((o.low / 2 - 120) / 10) * 10; db < o.high / 2 - 120; db += 10) {
      var gy = h - ((db + 120) * 2 - o.low) / (o.high - o.low) * h;
      c.fillStyle = 'rgba(159,179,200,.16)'; c.fillRect(0, gy, w, dpr);
      c.fillStyle = 'rgba(159,179,200,.75)'; if (gy > 12 * dpr) { c.fillText(db + ' dB', 4 * dpr, gy - 3 * dpr); }
    }
    function trace(r, stroke, width, fill) {
      c.beginPath();
      for (var x = 0; x < w; x++) {                  // several bins to a pixel: the highest
        var a = Math.floor(x / w * bins), b = Math.max(a + 1, Math.floor((x + 1) / w * bins)), v = 0;
        for (; a < b; a++) { if (r[a] > v) { v = r[a]; } }
        var y = h - Math.max(0, (v - o.low) / (o.high - o.low)) * h;
        if (x) { c.lineTo(x, y); } else { c.moveTo(x, y); }
      }
      c.strokeStyle = stroke; c.lineWidth = width * dpr; c.stroke();
      if (fill) { c.lineTo(w, h); c.lineTo(0, h); c.closePath(); c.fillStyle = fill; c.fill(); }
    }
    trace(top, 'rgba(159,179,200,.45)', 1);
    trace(now, '#5b9cf5', 1.3, 'rgba(91,156,245,.18)');
  }
  function take(s) {
    var o = plots[s.link], key = s.link + s.bins + s.centre + s.rate + s.channels.join();
    if (o && o.key !== key) { o.box.remove(); o = null; }
    if (!o) { o = plots[s.link] = make(s); }
    var raw = atob(s.rows), count = raw.length / s.bins, fresh = [];
    if (s.seq < o.seq) { o.rows = []; o.low = undefined; }
    for (var r = 0; r < count; r++) {
      var row = new Uint8Array(s.bins);
      for (var i = 0; i < s.bins; i++) { row[i] = raw.charCodeAt(r * s.bins + i); }
      fresh.push(row);
    }
    o.seq = s.seq; o.s = s;
    o.box.classList.toggle('is-off', !s.live);
    if (!o.rows.length || fresh.length > 6) { o.rows = o.rows.concat(o.queue, fresh).slice(-RING); o.queue = []; paint(o); }
    else { o.queue = o.queue.concat(fresh); }
  }
  // a row every half second, so that the waterfall flows instead of jumping
  setInterval(function () {
    Object.keys(plots).forEach(function (k) {
      var o = plots[k];
      if (!o.queue.length || document.hidden) { return; }
      do { o.rows.push(o.queue.shift()); } while (o.queue.length > 3);
      if (o.rows.length > RING) { o.rows = o.rows.slice(-RING); }
      paint(o);
      say(o, o.s);
    });
  }, 500);
  function load() {
    if (document.hidden || busy) { return; }
    busy = true;
    var q = Object.keys(plots).map(function (k) { return k + '=' + plots[k].seq; }).join('&');
    fetch('/live/spectrum' + (q ? '?' + q : '')).then(function (r) { return r.json(); }).then(function (d) {
      d.spectra.forEach(take);
      Object.keys(plots).forEach(function (k) {
        if (!d.spectra.some(function (s) { return s.link === k; })) { plots[k].box.remove(); delete plots[k]; }
      });
    }).catch(function () {}).then(function () { busy = false; });
  }
  load();
  setInterval(load, 1000);
  window.addEventListener('resize', function () { Object.keys(plots).forEach(function (k) { paint(plots[k]); }); });
})();
