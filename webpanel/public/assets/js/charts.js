// Statistics > Since the start: the graphs, drawn from the page's own numbers (#all-data). Each one is drawn
// twice from the same code: in the page, and as a 16:9 slide for the presentation and the saved picture.
(function () {
  var D = document.getElementById('all-data'), home = document.getElementById('charts');
  if (!D || !home) { return; }
  D = JSON.parse(D.textContent);
  var locale = window.AL1_LOCALE || 'en', FONT = '-apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif';

  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function num(n) { return String(Math.round(n * (n < 1 ? 100 : 10)) / (n < 1 ? 100 : 10)).replace(/\B(?=(\d{3})+(?!\d))/g, '\u202f'); }
  function r1(n) { return Math.round(n * 10) / 10; }
  function colours() {
    var s = getComputedStyle(document.documentElement), c = {};
    ['ink', 'pl-dim', 'pl-line', 'pl-low', 'pl-card', 'pl-track', 'bar'].forEach(function (k) { c[k.replace('pl-', '')] = s.getPropertyValue('--' + k).trim(); });
    return c;
  }
  var ruler = document.createElement('canvas').getContext('2d');
  function wide(s, f, bold) { ruler.font = (bold ? '700 ' : '') + f + 'px ' + FONT; return ruler.measureText(s).width; }
  function fit(s, f, room, bold) {
    if (wide(s, f, bold) <= room + .5) { return s; }
    while (s.length > 1 && wide(s + '\u2026', f, bold) > room) { s = s.slice(0, -1); }
    return s.trim() + '\u2026';
  }
  function text(x, y, s, f, fill, anchor, bold) {
    return '<text x="' + r1(x) + '" y="' + r1(y) + '" font-size="' + f + '" fill="' + fill + '"' + (anchor ? ' text-anchor="' + anchor + '"' : '') + (bold ? ' font-weight="700"' : '') + '>' + esc(s) + '</text>';
  }
  // round steps up to the highest value
  function steps(max) {
    var p = Math.pow(10, Math.floor(Math.log10(Math.max(1, max) / 4))), s = [1, 2, 2.5, 5, 10].map(function (k) { return k * p; }).filter(function (k) { return k * 4 >= max && k >= 1; })[0] || 1, out = [];
    for (var v = 0; v < max + s; v += s) { out.push(v); if (v >= max) { break; } }
    return out;
  }

  // every drawing gets its box b (x y w h), the size of its text f and the colours c

  function frame(b, f, c, top, labels, at) {
    var ticks = steps(top), max = ticks[ticks.length - 1], left = Math.max.apply(null, ticks.map(function (t) { return wide(num(t), f); })) + f * .7;
    var p = { x: b.x + left, y: b.y + f * .6, w: b.w - left, h: b.h - f * 2.4 }, out = '';
    p.at = function (v) { return p.y + p.h - v / max * p.h; };
    ticks.forEach(function (t) {
      out += '<path d="M' + r1(p.x) + ' ' + r1(p.at(t)) + 'H' + r1(p.x + p.w) + '" stroke="' + (t ? c.line : c.low) + '"/>' + text(p.x - f * .5, p.at(t) + f * .35, num(t), f, c.dim, 'end');
    });
    // as many dates as there is room for, the last one always
    var free = Infinity, n = labels.length, every = Math.max(1, Math.ceil(n * (wide(labels[0], f) + f * 1.6) / p.w));
    for (var i = n - 1; i >= 0; i -= every) {
      var x = at(p, i), half = wide(labels[i], f) / 2;
      x = Math.min(Math.max(x, p.x + half), p.x + p.w - half);
      if (x + half + f * .8 > free) { continue; }
      free = x - half;
      out += text(x, p.y + p.h + f * 1.6, labels[i], f, c.dim, 'middle');
    }
    p.svg = out;
    return p;
  }

  function columns(key) {
    return { rows: function () { return D.time.map(function (t) { return [t.label, num(t[key])]; }); },
      draw: function (b, f, c) {
        var n = D.time.length, mid = function (p, i) { return p.x + (i + .5) * p.w / n; };
        var p = frame(b, f, c, Math.max.apply(null, D.time.map(function (t) { return t[key]; })), D.time.map(function (t) { return t.label; }), mid), step = p.w / n;
        var w = Math.max(1, Math.min(step - 2, f * 3.4)), out = p.svg;
        D.time.forEach(function (t, i) {
          var x = mid(p, i) - w / 2, y = p.at(t[key]), h = p.y + p.h - y, r = Math.min(f / 3, w / 2, h);
          out += '<g data-t="' + esc(t.label + ' \u00b7 ' + num(t[key])) + '"><rect class="hit" x="' + r1(p.x + i * step) + '" y="' + r1(p.y) + '" width="' + r1(step) + '" height="' + r1(p.h) + '" fill="none" pointer-events="all"/>';
          if (h > 0) { out += '<path fill="' + c.bar + '" d="M' + r1(x) + ' ' + r1(y + h) + 'v' + r1(r - h) + 'q0 ' + -r1(r) + ' ' + r1(r) + ' ' + -r1(r) + 'h' + r1(w - 2 * r) + 'q' + r1(r) + ' 0 ' + r1(r) + ' ' + r1(r) + 'v' + r1(h - r) + 'z"/>'; }
          out += '</g>';
        });
        return out;
      } };
  }

  // the first point is the start, with nothing heard yet
  var growth = { rows: function () { return D.time.map(function (t) { return [t.label, num(t.aircraft)]; }); },
    draw: function (b, f, c) {
      var pts = [{ label: D.from, aircraft: 0 }].concat(D.time), n = pts.length, x = function (p, i) { return p.x + i * (p.w - f * .5) / (n - 1); };
      var p = frame(b, f, c, D.aircraft, pts.map(function (t, i) { return i ? t.label : ''; }).map(function (l, i) { return i ? l : D.time[0].label; }), x), line = '', dots = '', step = p.w / (n - 1);
      pts.forEach(function (t, i) {
        line += (i ? 'L' : 'M') + r1(x(p, i)) + ' ' + r1(p.at(t.aircraft));
        if (i) {
          dots += '<g data-t="' + esc(t.label + ' \u00b7 ' + num(t.aircraft)) + '"><rect class="hit" x="' + r1(x(p, i) - step / 2) + '" y="' + r1(p.y) + '" width="' + r1(step) + '" height="' + r1(p.h) + '" fill="none" pointer-events="all"/>'
            + (n < 40 || i === n - 1 ? '<circle cx="' + r1(x(p, i)) + '" cy="' + r1(p.at(t.aircraft)) + '" r="' + r1(f / 3) + '" fill="' + c.bar + '" stroke="' + c.card + '" stroke-width="' + r1(f / 6) + '"/>' : '') + '</g>';
        }
      });
      return p.svg + '<path d="' + line + 'V' + r1(p.y + p.h) + 'H' + r1(p.x) + 'Z" fill="' + c.bar + '" fill-opacity=".12"/><path d="' + line + '" fill="none" stroke="' + c.bar + '" stroke-width="' + r1(f / 6) + '" stroke-linejoin="round"/>' + dots;
    } };

  // one: with a filter there can be a single bar left, which says nothing
  function lying(rows, one) {
    return { empty: !rows.length || (one && rows.length < 2), rows: function () { return rows.map(function (r) { return [r.name, num(r.n)]; }); },
      draw: function (b, f, c) {
        var top = Math.max.apply(null, rows.map(function (r) { return r.n; })), left = Math.min(b.w * .46, Math.max.apply(null, rows.map(function (r) { return wide(r.name, f); }))) + f * .8;
        var right = wide(num(top), f, true) + f * .8, row = Math.min(b.h / rows.length, f * 3.4), bar = Math.min(row * .55, f * 1.5), out = '', y = b.y;
        rows.forEach(function (r) {
          var w = Math.max(2, (b.w - left - right) * r.n / top), q = Math.min(4 * f / 12, w, bar / 2), x = b.x + left, t = y + (row - bar) / 2;
          out += '<g data-t="' + esc(r.name + ' \u00b7 ' + num(r.n)) + '"><rect class="hit" x="' + b.x + '" y="' + r1(y) + '" width="' + b.w + '" height="' + r1(row) + '" fill="none" pointer-events="all"/>'
            + text(x - f * .8, y + row / 2 + f * .35, fit(r.name, f, left - f * .8), f, c.ink, 'end')
            + '<path fill="' + c.bar + '" d="M' + r1(x) + ' ' + r1(t) + 'h' + r1(w - q) + 'q' + r1(q) + ' 0 ' + r1(q) + ' ' + r1(q) + 'v' + r1(bar - 2 * q) + 'q0 ' + r1(q) + ' ' + -r1(q) + ' ' + r1(q) + 'h' + -r1(w - q) + 'z"/>'
            + text(x + w + f * .5, y + row / 2 + f * .35, num(r.n), f, c.ink, '', true) + '</g>';
          y += row;
        });
        return out;
      } };
  }

  // 1 January 2024 was a Monday
  var dayName = D.week.map(function (x, i) { return new Intl.DateTimeFormat(locale, { weekday: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, 1 + i))); });
  function hour(h) { return (h < 10 ? '0' : '') + h + ':00'; }
  var week = { rows: function () {
      var out = [];
      D.week.forEach(function (d, i) { d.forEach(function (n, h) { out.push([dayName[i] + ' ' + hour(h), num(n)]); }); });
      return out;
    },
    draw: function (b, f, c) {
      var top = Math.max.apply(null, D.week.map(function (d) { return Math.max.apply(null, d); })) || 1, left = Math.max.apply(null, dayName.map(function (n) { return wide(n, f); })) + f * .8;
      var w = (b.w - left) / 24, h = (b.h - f * 4) / 7, gap = f / 6, out = '', x, i;
      D.week.forEach(function (d, i) {
        out += text(b.x + left - f * .6, b.y + (i + .5) * h + f * .35, dayName[i], f, c.dim, 'end');
        d.forEach(function (n, k) {
          var at = '" x="' + r1(b.x + left + k * w) + '" y="' + r1(b.y + i * h) + '" width="' + r1(w - gap) + '" height="' + r1(h - gap) + '" rx="' + r1(f / 5) + '"';
          out += '<g data-t="' + esc(dayName[i] + ' ' + hour(k) + ' \u00b7 ' + num(n)) + '"><rect fill="' + c.track + at + '/><rect fill="' + c.bar + '" fill-opacity="' + (n ? Math.round((.08 + .92 * n / top) * 100) / 100 : 0) + at + '/></g>';
        });
      });
      for (i = 0; i < 24; i += 3) { out += text(b.x + left + (i + .5) * w - gap / 2, b.y + 7 * h + f * 1.2, (i < 10 ? '0' : '') + i, f, c.dim, 'middle'); }
      // what the shades mean
      x = b.x + b.w - wide(num(top), f) - f * .5;
      out += text(b.x + b.w, b.y + b.h - f * .2, num(top), f, c.dim, 'end');
      for (i = 5; i >= 0; i--) { x -= f * 1.6; out += '<rect x="' + r1(x) + '" y="' + r1(b.y + b.h - f * 1.05) + '" width="' + r1(f * 1.5) + '" height="' + f + '" fill="' + c.track + '"/><rect x="' + r1(x) + '" y="' + r1(b.y + b.h - f * 1.05) + '" width="' + r1(f * 1.5) + '" height="' + f + '" fill="' + c.bar + '" fill-opacity="' + (i ? .08 + .92 * i / 5 : 0) + '"/>'; }
      return out + text(x - f * .5, b.y + b.h - f * .2, '0', f, c.dim, 'end');
    } };

  var cover = { empty: !D.cover, rows: function () { return D.cover.wedges.map(function (w) { return [w.dir + '\u00b0', w.km + ' km']; }); },
    draw: function (b, f, c) {
      var R = Math.min(b.w / 2 - f * 2, b.h / 2 - f * 1.5), k = R / 200, x = b.x + b.w / 2, y = b.y + b.h / 2, out = '<g transform="translate(' + r1(x) + ' ' + r1(y) + ')">';
      D.cover.wedges.forEach(function (w) { out += '<g data-t="' + w.dir + '\u00b0 \u00b7 ' + w.km + ' km"><path transform="scale(' + k + ')" fill="' + c.bar + '" fill-opacity=".75" d="' + esc(w.d) + '"/></g>'; });
      D.cover.rings.forEach(function (r) { out += '<circle r="' + r1(r.r * k) + '" fill="none" stroke="' + c.low + '" stroke-opacity=".7" pointer-events="none"/>'; });
      D.cover.rings.forEach(function (r) {
        var s = r.km + ' km', w = wide(s, f * .9) + f * .6;
        out += '<rect x="' + r1(-w / 2) + '" y="' + r1(-r.r * k - f * .65) + '" width="' + r1(w) + '" height="' + r1(f * 1.3) + '" rx="' + r1(f * .3) + '" fill="' + c.card + '" fill-opacity=".85" pointer-events="none"/>' + text(0, -r.r * k + f * .32, s, r1(f * .9), c.dim, 'middle');
      });
      return out + text(R + f * .8, f * .35, tr('dir_e', 'E'), f, c.dim, 'start') + text(0, R + f * 1.3, tr('dir_s', 'S'), f, c.dim, 'middle') + text(-R - f * .8, f * .35, tr('dir_w', 'W'), f, c.dim, 'end') + text(0, -R - f * .8, tr('dir_n', 'N'), f, c.dim, 'middle') + '</g>';
    } };

  function named(rows, more) { return rows.map(function (r) { var m = more(r).filter(Boolean); return { name: r.name + (m.length ? ' \u00b7 ' + m.join(' \u00b7 ') : ''), n: r.n }; }); }
  var per = tr('h_by_' + D.by, 'per ' + D.by), flights = tr('nav_flights', 'Flights'), LIST = [
    { id: 'flights', title: flights, sub: per, by: columns('flights') },
    { id: 'messages', title: tr('nav_messages', 'Messages'), sub: per, by: columns('messages') },
    { id: 'aircraft', title: tr('h_growth', 'Different aircraft heard so far'), by: growth },
    { id: 'week', title: tr('h_week', 'The busiest hours of the week'), sub: tr('h_week_sub', 'messages per hour, on average'), by: week },
    { id: 'airlines', title: tr('s_operators', 'Flights by operator'), by: lying(D.operators, D.filtered) },
    { id: 'types', title: tr('s_types', 'Flights by aircraft type'), by: lying(named(D.top_types, function (r) { return [r.model]; }), D.filtered) },
    { id: 'destinations', title: tr('s_dests', 'Most common destinations'), sub: flights, by: lying(D.dests, D.filtered) },
    { id: 'regulars', title: tr('s_regulars', 'Aircraft on the most flights'), sub: flights, by: lying(named(D.regulars, function (r) { return [r.type, r.operator]; })) },
    { id: 'kinds', title: tr('h_kinds', 'Kinds of aircraft'), sub: tr('h_craft', 'Different aircraft'), by: lying(D.kinds.map(function (k) { return { name: tr('ak_' + (k.kind || 'unknown'), k.kind), n: k.n }; }), D.filtered) },
    { id: 'coverage', title: tr('s_cover', 'Coverage'), sub: tr('s_far', 'Farthest') + (D.far ? ': ' + D.far.km + ' km' : ''), by: cover },
    { id: 'channels', title: tr('s_channels', 'Messages per channel'), by: lying(D.channels.map(function (c) { return { name: (c.freq / 1e6).toFixed(3) + ' MHz \u00b7 ' + (c.freq < 135e6 ? 'ACARS' : 'VDL2'), n: c.n }; })) }
  ].filter(function (g) { return !g.by.empty; });

  // the title slide: the station and its numbers
  function first(c) {
    var out = text(100, 190, D.station, 58, c.ink, '', true) + text(100, 250, D.from + ' \u2013 ' + D.to, 30, c.dim) + (D.filter ? text(100, 305, fit(D.filter, 30, 1400), 30, c.ink) : ''), big = [
      [num(D.flights), flights], [num(D.messages), tr('nav_messages', 'Messages')], [num(D.aircraft), tr('h_craft', 'Different aircraft')], [num(D.airlines), tr('h_airlines', 'Airlines and operators')],
      [num(D.types), tr('h_types', 'Aircraft types')], [num(D.places), tr('h_places', 'Destinations')], [num(Math.floor(D.listening / 3600)), tr('h_hours', 'Hours of listening')]];
    if (D.far) { big.push([D.far.km + ' km', tr('s_far', 'Farthest')]); }
    big.forEach(function (k, i) { var x = 100 + (i % 4) * 360, y = 440 + Math.floor(i / 4) * 210; out += text(x, y, k[0], 70, c.bar, '', true) + text(x, y + 42, fit(k[1], 25, 335), 25, c.dim); });
    return out;
  }
  function slide(g, w) {
    var c = colours(), out = '<rect width="1600" height="900" fill="' + c.card + '"/>';
    if (!g) { out += first(c); } else {
      out += text(80, 100, g.title, 44, c.ink, '', true) + (g.sub ? text(80, 144, g.sub, 26, c.dim) : '') + g.by.draw({ x: 80, y: 190, w: 1440, h: 610 }, 24, c) + text(80, 862, fit(D.station + ' \u00b7 ' + D.from + ' \u2013 ' + D.to + (D.filter ? ' \u00b7 ' + D.filter : ''), 20, 1150), 20, c.dim);
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1600 900" width="' + (w || 1600) + '" height="' + (w || 1600) * 9 / 16 + '" role="img" direction="ltr" font-family="' + esc(FONT) + '"><title>' + esc(g ? g.title : D.station) + '</title>' + out + '</svg>';
  }
  function save(g) {
    var img = new Image();
    img.onload = function () {
      var v = document.createElement('canvas');
      v.width = 1920; v.height = 1080;
      v.getContext('2d').drawImage(img, 0, 0, 1920, 1080);
      v.toBlob(function (blob) {
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob); a.download = 'aerolink-' + (g ? g.id : 'summary') + (D.filtered ? '-filtered-' : '-') + D.file + '.png';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 10000);
      }, 'image/png');
    };
    img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(slide(g, 1920));
  }

  function button(icon, name, act) {
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'ch-b'; b.title = name; b.setAttribute('aria-label', name);
    b.innerHTML = '<i class="fas fa-' + icon + '" aria-hidden="true"></i>';
    b.addEventListener('click', act);
    return b;
  }
  LIST.forEach(function (g) {
    var box = document.createElement('section'), head = document.createElement('div');
    box.className = 'panel chart'; box.id = 'chart-' + g.id; head.className = 'ch-head';
    head.innerHTML = '<h2>' + esc(g.title) + (g.sub ? ' <small class="dim">' + esc(g.sub) + '</small>' : '') + '</h2>';
    g.box = document.createElement('div');
    var nums = button('table', tr('h_numbers', 'Show the numbers'), function () { g.table = !g.table; nums.setAttribute('aria-pressed', g.table); paint(g); });
    nums.setAttribute('aria-pressed', 'false');
    head.appendChild(nums);
    head.appendChild(button('download', tr('h_save', 'Save as a picture'), function () { save(g); }));
    box.appendChild(head); box.appendChild(g.box); home.appendChild(box);
  });
  function paint(g) {
    if (g.table) {
      g.box.innerHTML = '<div class="ch-table" tabindex="0"><table>' + g.by.rows().map(function (r) { return '<tr><th scope="row">' + esc(r[0]) + '</th><td>' + esc(r[1]) + '</td></tr>'; }).join('') + '</table></div>';
      return;
    }
    var w = Math.max(240, g.box.clientWidth), h = 290;
    g.box.innerHTML = '<svg width="' + w + '" height="' + h + '" viewBox="0 0 ' + w + ' ' + h + '" role="img" direction="ltr" aria-label="' + esc(g.title) + '">' + g.by.draw({ x: 0, y: 2, w: w, h: h - 4 }, 12, colours()) + '</svg>';
  }
  function all() { LIST.forEach(paint); if (show && !show.hidden) { turn(0); } }

  // the value under the pointer or the finger
  var tip = document.createElement('div');
  tip.className = 'ch-tip'; tip.hidden = true;
  document.body.appendChild(tip);
  document.addEventListener('pointermove', hint); document.addEventListener('pointerdown', hint);
  document.addEventListener('scroll', function () { tip.hidden = true; }, true);
  function hint(e) {
    var g = e.target.closest ? e.target.closest('[data-t]') : null;
    tip.hidden = !g;
    if (!g) { return; }
    tip.textContent = g.getAttribute('data-t');
    var w = tip.offsetWidth;
    tip.style.left = Math.max(4, Math.min(window.innerWidth - w - 4, e.clientX - w / 2)) + 'px';
    tip.style.top = Math.max(4, e.clientY - 38) + 'px';
  }

  // the presentation: one slide at a time over the page; arrows, space, a click or a swipe turn it, Esc ends it
  var start = document.getElementById('present'), show = null, at = 0, count = LIST.length + 1, place;
  function turn(d) {
    at = Math.max(0, Math.min(count - 1, at + d));
    var g = at ? LIST[at - 1] : null;
    place.innerHTML = slide(g);
    show.querySelector('.sl-n').textContent = (at + 1) + ' / ' + count;
    tip.hidden = true;
  }
  function end() {
    if (!show || show.hidden) { return; }
    show.hidden = true; tip.hidden = true;
    document.documentElement.classList.remove('is-presenting');
    if (document.fullscreenElement) { document.exitFullscreen(); }
    start.focus();
  }
  function begin() {
    if (!show) {
      show = document.createElement('div');
      show.className = 'slides'; show.setAttribute('role', 'dialog'); show.setAttribute('aria-modal', 'true'); show.setAttribute('aria-label', tr('h_present', 'Present')); show.tabIndex = -1;
      place = document.createElement('div'); place.className = 'sl-page';
      var bar = document.createElement('div'), n = document.createElement('span');
      bar.className = 'sl-bar'; bar.dir = 'ltr'; n.className = 'sl-n';
      bar.appendChild(button('chevron-left', tr('h_prev', 'Previous'), function () { turn(-1); })); bar.appendChild(n);
      bar.appendChild(button('chevron-right', tr('h_next', 'Next'), function () { turn(1); }));
      bar.appendChild(button('download', tr('h_save', 'Save as a picture'), function () { save(at ? LIST[at - 1] : null); }));
      bar.appendChild(button('times', tr('h_close', 'Close'), end));
      show.appendChild(place); show.appendChild(bar); document.body.appendChild(show);
      var from = null;
      place.addEventListener('pointerdown', function (e) { from = e.clientX; });
      place.addEventListener('pointerup', function (e) {
        if (from === null) { return; }
        var d = e.clientX - from; from = null;
        turn(Math.abs(d) > 40 ? (d < 0 ? 1 : -1) : (e.clientX < window.innerWidth / 4 ? -1 : 1));
      });
      show.addEventListener('keydown', function (e) {
        if (e.key === 'Tab') {
          var b = bar.querySelectorAll('button'), last = b[b.length - 1];
          if (e.shiftKey && (document.activeElement === b[0] || document.activeElement === show)) { e.preventDefault(); last.focus(); }
          else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); b[0].focus(); }
          return;
        }
        var d = { ArrowRight: 1, ArrowDown: 1, PageDown: 1, ' ': 1, ArrowLeft: -1, ArrowUp: -1, PageUp: -1, Home: -count, End: count }[e.key];
        if (e.key === ' ' && e.target.tagName === 'BUTTON') { return; }
        if (d) { e.preventDefault(); turn(d); } else if (e.key === 'Escape') { end(); }
      });
      document.addEventListener('fullscreenchange', function () { if (!document.fullscreenElement) { end(); } });
    }
    show.hidden = false; at = 0; turn(0); show.focus();
    document.documentElement.classList.add('is-presenting');
    if (show.requestFullscreen) { show.requestFullscreen().catch(function () {}); }
  }
  start.hidden = false;
  start.addEventListener('click', begin);

  all();
  var width = home.clientWidth, wait;
  window.addEventListener('resize', function () { clearTimeout(wait); wait = setTimeout(function () { if (home.clientWidth !== width) { width = home.clientWidth; all(); } }, 120); });
  new MutationObserver(all).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme', 'data-palette'] });
})();
