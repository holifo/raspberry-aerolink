// The map page (/map/data) and one flight's track (#track). Exact positions are dots; a log-on's
// position is good to 0.1 degree, so it is a circle of 11 km, never a dot.
(function () {
  var el = document.getElementById('map');
  if (!el || !window.L) { return; }
  var css = getComputedStyle(el);
  var bar = css.getPropertyValue('--bar').trim(), red = css.getPropertyValue('--rec').trim();
  var home = [parseFloat(el.dataset.lat), parseFloat(el.dataset.lon)];
  var map = L.map(el, { worldCopyJump: true }).setView(home, 7);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 14, referrerPolicy: 'strict-origin-when-cross-origin',
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map);
  L.circleMarker(home, { radius: 6, color: '#fff', weight: 2, fillColor: red, fillOpacity: 1 }).addTo(map).bindTooltip(tr('map_station', 'Station'));
  var layer = L.featureGroup().addTo(map);

  function label(f, p) {                       // built as text: a flight's name comes from the air
    var d = document.createElement('div'), name = f.flight || f.reg || '';
    if (f.id) {
      var a = document.createElement('a');
      a.href = '/flights/show?id=' + encodeURIComponent(f.id);
      a.textContent = name || '?';
      a.style.fontWeight = '700';
      d.appendChild(a);
    }
    var more = [f.type, p[2] !== null ? p[2].toLocaleString(window.AL1_LOCALE) + ' ft' : '',
      new Date(p[3] * 1000).toLocaleString(window.AL1_LOCALE, { timeZone: document.getElementById('clocks').dataset.tz })];
    more.filter(Boolean).forEach(function (t) {
      var s = document.createElement('div');
      s.textContent = t;
      d.appendChild(s);
    });
    return d;
  }
  // the way it flies, from its last two exact positions; null when they don't say
  function heading(at) {
    if (at.length < 2) { return null; }
    var a = at[at.length - 2], b = at[at.length - 1], r = Math.PI / 180;
    if (Math.abs(a[0] - b[0]) + Math.abs(a[1] - b[1]) < 0.01) { return null; }
    var dl = (b[1] - a[1]) * r, y = Math.sin(dl) * Math.cos(b[0] * r);
    var x = Math.cos(a[0] * r) * Math.sin(b[0] * r) - Math.sin(a[0] * r) * Math.cos(b[0] * r) * Math.cos(dl);
    return (Math.atan2(y, x) / r + 360) % 360;
  }
  function plane(f, p, way) {                  // shape: digits, M, L and Z only, from Lib\\Silhouette
    return L.marker([p[0], p[1]], { icon: L.divIcon({ className: 'ac-mark', iconSize: [40, 40],
      html: '<svg viewBox="0 0 100 100" style="transform: rotate(' + Math.round(way) + 'deg)"><path d="' + f.shape + '"/></svg>' }) });
  }
  function draw(flights, all) {
    layer.clearLayers();
    flights.forEach(function (f) {
      var exact = f.at.filter(function (p) { return !p[4]; });
      if (exact.length > 1) { L.polyline(exact.map(function (p) { return [p[0], p[1]]; }), { color: bar, weight: 2, opacity: .7 }).addTo(layer); }
      var last = f.at[f.at.length - 1];
      (all ? f.at : exact.concat(last[4] ? [last] : [])).forEach(function (p) {
        var way = p === exact[exact.length - 1] && f.shape ? heading(exact) : null;
        var m = way !== null ? plane(f, p, way) : p[4] ? L.circle([p[0], p[1]], { radius: 5600, color: bar, weight: 2, dashArray: '4 4', fillOpacity: .08 })
                     : L.circleMarker([p[0], p[1]], { radius: p === last ? 6 : 4, color: '#fff', weight: 1.5, fillColor: bar, fillOpacity: 1 });
        m.bindPopup(label(f, p)).addTo(layer);
      });
    });
    if (flights.length) { map.fitBounds(layer.getBounds().extend(home), { padding: [30, 30], maxZoom: 9 }); }
  }

  var track = document.getElementById('track');
  if (track) {
    draw([{ shape: el.dataset.shape, at: JSON.parse(track.textContent).map(function (p) { return [p.lat, p.lon, p.alt, p.ts, p.coarse]; }) }], true);
    return;
  }
  var hours = 6, chips = document.querySelectorAll('#hours .chip'), moved = false;
  map.on('dragstart zoomstart', function (e) { if (e.originalEvent) { moved = true; } });
  function load() {
    fetch('/map/data?hours=' + hours).then(function (r) { return r.json(); }).then(function (d) {
      var c = map.getCenter(), z = map.getZoom();
      draw(d.flights, false);
      if (moved) { map.setView(c, z, { animate: false }); }
      document.getElementById('map-n').textContent = d.flights.length ? tr('map_n', '{n}').replace('{n}', d.flights.length) : tr('map_none', '');
    }).catch(function () {});
  }
  chips.forEach(function (b) {
    b.addEventListener('click', function () {
      hours = b.dataset.h; moved = false;
      chips.forEach(function (x) { x.classList.toggle('is-on', x === b); x.setAttribute('aria-pressed', String(x === b)); });
      load();
    });
  });
  load();
  setInterval(function () { if (!document.hidden && !document.querySelector('.leaflet-popup')) { load(); } }, 30000);
})();
