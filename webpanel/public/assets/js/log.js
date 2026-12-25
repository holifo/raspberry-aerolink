// Admin > Live log: /admin/stats every 3 s and what is new in the log (/admin/tail) every 2 s; nothing
// is fetched while the page can't be seen.
(function () {
  'use strict';
  var MAX = 3000, HISTORY = 60, KEY = 'al1-log-levels';
  var $ = function (id) { return document.getElementById(id); }, tr = window.tr, box = $('sl-log');
  var offset = -1, partial = '', lines = [], paused = false, follow = true, query = '', last = '';
  var hist = { cpu: [], temp: [], mem: [] }, levels = { ERROR: true, WARN: true, INFO: true, DEBUG: false };
  try { Object.assign(levels, JSON.parse(localStorage.getItem(KEY))); } catch (e) { /* the usual ones */ }

  function bytes(n) {
    var u = ['B', 'KB', 'MB', 'GB', 'TB'], i = 0;
    while (n >= 1024 && i < 4) { n /= 1024; i++; }
    return n.toFixed(n >= 100 || !i ? 0 : 1) + ' ' + u[i];
  }
  function colour(p) { return p >= 90 ? 'var(--rec)' : p >= 75 ? 'var(--warn)' : 'var(--bar)'; }
  function spark(k, v, max, stroke) {
    var h = hist[k], NS = 'http://www.w3.org/2000/svg', svg = $('sp-' + k);
    h.push(v);
    if (h.length > HISTORY) { h.shift(); }
    if (h.length < 2) { return; }
    var x0 = 100 * (HISTORY - h.length) / (HISTORY - 1);
    var line = 'M' + h.map(function (y, i) { return (x0 + 100 * i / (HISTORY - 1)).toFixed(2) + ',' + (32 - Math.min(y / max, 1) * 30).toFixed(2); }).join('L');
    svg.textContent = '';
    [['area', line + 'L100,34L' + x0.toFixed(2) + ',34Z', 'fill'], ['line', line, 'stroke']].forEach(function (p) {
      var el = document.createElementNS(NS, 'path');
      el.setAttribute('class', p[0]); el.setAttribute('d', p[1]); el.style[p[2]] = stroke;
      svg.appendChild(el);
    });
  }
  function get(url) {
    return fetch(url, { cache: 'no-store' }).then(function (r) {
      if (r.redirected) { location.reload(); }            // signed out meanwhile: the sign-in page
      return r.json();
    });
  }

  function stats(s) {
    $('sl-host').textContent = [s.host, s.model].filter(Boolean).join(' · ');
    if (s.cpu !== undefined) { $('sl-cpu').textContent = Math.round(s.cpu) + ' %'; spark('cpu', s.cpu, 100, colour(s.cpu)); }
    $('sl-cores').textContent = s.cores ? '× ' + s.cores : '';
    $('sl-temp-card').hidden = s.temp === undefined;
    if (s.temp !== undefined) { $('sl-temp').textContent = s.temp.toFixed(1) + ' °C'; spark('temp', s.temp, 90, s.temp >= 80 ? 'var(--rec)' : s.temp >= 70 ? 'var(--warn)' : 'var(--ok)'); }
    if (s.mem_total) {
      var m = Math.round(100 * s.mem_used / s.mem_total);
      $('sl-mem').textContent = bytes(s.mem_used); $('sl-mem-pct').textContent = m + ' % / ' + bytes(s.mem_total); spark('mem', m, 100, colour(m));
    }
    if (s.disk_total) {
      var d = Math.round(100 * s.disk_used / s.disk_total), bar = $('sl-disk-bar').style;
      $('sl-disk').textContent = bytes(s.disk_used) + ' / ' + bytes(s.disk_total); $('sl-disk-pct').textContent = d + ' %'; bar.width = d + '%'; bar.backgroundColor = colour(d);
    }
    if (s.load) { $('sl-load').textContent = s.load.map(function (v) { return v.toFixed(2); }).join(' · '); }
    var min = Math.floor(s.uptime / 60);
    $('sl-uptime').textContent = tr('lg_dhm').replace('{d}', Math.floor(min / 1440)).replace('{h}', Math.floor(min / 60) % 24).replace('{m}', min % 60);
    $('sl-sdr').textContent = '';
    s.receivers.forEach(function (r) {
      var row = document.createElement('div'), name = document.createElement('span'), pill = document.createElement('span');
      row.className = 'sl-sdr-row'; name.className = 'sl-sdr-name';
      name.textContent = (r.link === 'acars' ? 'ACARS' : 'VDL2') + (r.serial ? ' · ' + r.serial : '');
      pill.className = 'sl-pill ' + (r.state === 'listening' ? 'good' : r.state === 'paused' ? 'warn' : 'bad');
      pill.textContent = tr('st_' + r.state) || r.state;
      row.appendChild(name); row.appendChild(pill); $('sl-sdr').appendChild(row);
    });
  }

  // "24-12-2026 04:23:01 listen WARN : text"; other lines are a program's own output and always show
  var LINE = /^(\d\d-\d\d)-\d{4} (\d\d:\d\d(?::\d\d)?) (?:(\S+) )?(ERROR|WARN|INFO|DEBUG) : ?(.*)$/;
  function parse(text) {
    var m = LINE.exec(text);
    return m ? { t: m[1] + ' ' + m[2], s: m[3] || '', l: m[4], m: m[5] } : { t: '', s: '', l: 'OTHER', m: text };
  }
  function element(o, fresh) {
    var d = document.createElement('div');
    d.className = 'sl-line ' + o.l + (fresh ? ' new' : '');
    [['t', o.t], ['s', o.s], ['l', o.l === 'OTHER' ? '' : o.l], ['m', o.m]].forEach(function (x) {
      if (!x[1]) { return; }
      var e = document.createElement('span');
      e.className = x[0]; e.textContent = x[1]; d.appendChild(e);
    });
    return d;
  }
  function wanted(o) { return levels[o.l] !== false && (!query || (o.s + ' ' + o.m).toLowerCase().indexOf(query) >= 0); }
  function say(text) {
    if (text === last) { return; }
    last = text;
    box.textContent = '';
    var e = document.createElement('div');
    e.className = 'sl-empty'; e.textContent = text; box.appendChild(e);
  }
  function add(list, fresh) {
    var f = document.createDocumentFragment();
    list.filter(wanted).forEach(function (o) { f.appendChild(element(o, fresh)); });
    if (last && f.childNodes.length) { box.textContent = ''; last = ''; }
    box.appendChild(f);
    while (box.childNodes.length > MAX) { box.removeChild(box.firstChild); }
    if (!last && !box.childNodes.length) { say(tr('lg_empty')); }
    $('sl-count').textContent = tr('lg_lines').replace('{n}', last ? 0 : box.childNodes.length);
    if (follow) { box.scrollTop = box.scrollHeight; }
  }
  function all() { box.textContent = ''; last = ''; add(lines, false); }
  function tail(r) {
    if (r.error) { offset = -1; lines = []; say(tr('lg_' + r.error)); return; }
    if (r.reset) { lines = []; partial = ''; box.textContent = ''; last = ''; }
    offset = r.offset;
    $('sl-size').textContent = bytes(r.size);
    var got = (partial + r.text).split('\n');
    partial = got.pop();                                  // not finished yet
    got = got.filter(function (x) { return x.trim(); }).map(parse);
    lines = lines.concat(got).slice(-MAX);
    if (got.length || r.reset) { add(got, !r.reset && got.length < 50); }
  }

  function every(ms, url, done) {
    var busy = false;
    function go() {
      if (busy || paused || document.hidden) { return; }
      busy = true;
      get(url()).then(done).catch(function () { $('sl-size').textContent = tr('lg_lost'); }).then(function () { busy = false; });
    }
    go();
    setInterval(go, ms);
    document.addEventListener('visibilitychange', go);
  }
  every(3000, function () { return '/admin/stats'; }, stats);
  every(2000, function () { return '/admin/tail' + (offset < 0 ? '' : '?offset=' + offset); }, tail);

  function press(b, on) { b.setAttribute('aria-pressed', on ? 'true' : 'false'); }
  document.querySelectorAll('.sl-chip').forEach(function (b) {
    var l = b.getAttribute('data-level');
    press(b, levels[l]);
    b.addEventListener('click', function () {
      levels[l] = !levels[l];
      press(b, levels[l]);
      try { localStorage.setItem(KEY, JSON.stringify(levels)); } catch (e) { /* for this visit only */ }
      all();
    });
  });
  $('sl-search').addEventListener('input', function () { query = this.value.trim().toLowerCase(); all(); });
  $('sl-pause').addEventListener('click', function () { paused = !paused; press(this, paused); $('sl-live').classList.toggle('paused', paused); });
  $('sl-follow').addEventListener('click', function () { follow = !follow; press(this, follow); if (follow) { box.scrollTop = box.scrollHeight; } });
})();
