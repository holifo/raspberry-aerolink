// The Live page's signal: /live/data every 3 s. A bar from the noise to the signal on a scale from
// -80 to 0 dB, and the last ten minutes as dots.
(function () {
  var box = document.getElementById('signal'), chips = document.getElementById('receivers');
  var LOW = -80, SPAN = 600, rows = {};
  function el(name, cls, text) {
    var e = document.createElement(name);
    e.className = cls;
    if (text !== undefined) { e.textContent = text; }
    return e;
  }
  function pct(db) { return Math.max(0, Math.min(100, (db - LOW) / -LOW * 100)); }
  function set(e, text) { if (e.textContent !== text) { e.textContent = text; } }
  function ago(s) { return s < 60 ? tr('ago_s', '{n} s').replace('{n}', s) : tr('ago_m', '{n} min').replace('{n}', Math.floor(s / 60)); }
  function row(c) {
    var r = { box: el('div', 'sig-row') };
    var name = el('div', 'sig-name');
    name.appendChild(el('b', 'num', (c.freq / 1e6).toFixed(3) + ' MHz'));
    name.appendChild(el('span', 'dim', c.link === 'acars' ? 'ACARS' : 'VDL2'));
    r.track = el('div', 'sig-track');
    r.bar = el('span', 'sig-bar');
    r.track.appendChild(r.bar);
    r.dots = el('div', 'sig-dots');
    r.dots.setAttribute('aria-hidden', 'true');
    r.text = el('div', 'sig-text');
    r.val = el('b', 'num'); r.snr = el('span', 'dim'); r.ago = el('span', 'dim num');
    [r.val, r.snr, r.ago].forEach(function (x) { r.text.appendChild(x); });
    [name, r.track, r.dots, r.text].forEach(function (x) { r.box.appendChild(x); });
    return r;
  }
  // for the admin only: the server leaves 'check' out for everyone else
  function checks(list) {
    var at = document.getElementById('checks'), out = [];
    list.forEach(function (r) {
      var c = r.check, name = r.link === 'acars' ? 'ACARS' : 'VDL2';
      if (!c) { return; }
      if (c.quiet) { out.push(['bad', name + ': ' + tr('ck_quiet', '{n} h').replace('{n}', Math.floor(c.quiet / 60))]); }
      if (c.gain === 'high') { out.push(['bad', name + ': ' + tr('ck_high', '{n} %').replace('{n}', c.clipped)]); }
      if (c.gain === 'low') { out.push(['bad', name + ': ' + tr('ck_low', '')]); }
      if (c.gain === 'ok' && !c.quiet) { out.push(['ok', name + ': ' + tr('ck_ok', '')]); }
    });
    if (at.dataset.now === JSON.stringify(out)) { return; }
    at.dataset.now = JSON.stringify(out);
    at.textContent = '';
    out.forEach(function (o) {
      var p = el('p', 'check check-' + o[0]);
      p.appendChild(el('i', 'fas ' + (o[0] === 'ok' ? 'fa-check-circle' : 'fa-exclamation-triangle')));
      p.appendChild(el('span', '', o[1]));
      at.appendChild(p);
    });
  }
  function draw(d) {
    checks(d.receivers);
    chips.textContent = '';
    d.receivers.forEach(function (r) {
      var p = el('span', 'st-pill sig-pill st-' + r.state);
      p.appendChild(el('span', 'st-dot'));
      var t = (r.link === 'acars' ? 'ACARS' : 'VDL2') + ': ' + tr('st_' + r.state, r.state);
      if (r.reason) { t += ' · ' + tr('st_' + r.reason, r.reason); }
      if (r.until) { t += ' · ' + tr('st_until', '{t}').replace('{t}', r.until); }
      p.appendChild(el('span', '', t));
      chips.appendChild(p);
    });
    if (!d.channels.length) { return; }
    var keys = d.channels.map(function (c) { return c.link + c.freq; });
    if (Object.keys(rows).join() !== keys.join()) {
      rows = {};
      box.textContent = '';
      d.channels.forEach(function (c, i) { rows[keys[i]] = row(c); box.appendChild(rows[keys[i]].box); });
    }
    d.channels.forEach(function (c, i) {
      var r = rows[keys[i]], heard = c.ts !== null && d.now - c.ts < SPAN;
      r.box.classList.toggle('is-quiet', !heard);
      r.box.classList.toggle('is-new', heard && r.ts !== undefined && r.ts !== c.ts);
      r.ts = c.ts;
      r.bar.style.insetInlineStart = heard ? pct(c.noise) + '%' : '0';
      r.bar.style.width = heard ? Math.max(1, pct(c.level) - pct(c.noise)) + '%' : '0';
      set(r.val, heard ? Math.round(c.level) + ' dB' : '');
      set(r.snr, heard ? tr('lv_snr', '{n} dB').replace('{n}', Math.max(0, Math.round(c.level - c.noise))) : tr('lv_quiet', '–'));
      set(r.ago, heard ? ago(Math.max(0, Math.round(d.now - c.ts))) : '');
      r.dots.textContent = '';
      c.recent.forEach(function (p) {
        var age = d.now - p[0];
        if (age > SPAN) { return; }
        var b = document.createElement('i');
        b.style.insetInlineStart = 100 - Math.max(0, age) / SPAN * 100 + '%';
        b.style.bottom = pct(p[1]) + '%';
        r.dots.appendChild(b);
      });
    });
  }
  function load() {
    if (document.hidden) { return; }
    fetch('/live/data').then(function (r) { return r.json(); }).then(draw).catch(function () {});
  }
  load();
  setInterval(load, 3000);
})();
