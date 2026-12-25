// The phone app: the service worker, the install button and the notifications (About > Phone app). They
// come from the open panel, a tab or the app, which asks /about/news every few minutes: waking a closed
// phone would need a push server outside the station. localStorage: al1-notify, the choices; al1-news,
// what was seen last.
(function () {
  'use strict';
  var EVERY = 3 * 60 * 1000, ICON = '/assets/web_img/icon-192.png';
  function load(k) { try { return JSON.parse(localStorage.getItem(k)) || {}; } catch (e) { return {}; } }
  function save(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private window */ } }
  var tr = window.tr, cfg = Object.assign({ on: false, first: true, trouble: true }, load('al1-notify'));
  var worker = window.isSecureContext && 'serviceWorker' in navigator, can = worker && 'Notification' in window;
  if (worker) { navigator.serviceWorker.register('/sw.js').catch(function () { /* a private window */ }); }

  function granted() { return can && cfg.on && Notification.permission === 'granted'; }
  function show(title, body, url, tag) {
    navigator.serviceWorker.ready.then(function (r) { return r.showNotification(title, { body: body, tag: tag, icon: ICON, badge: ICON, data: { url: url } }); })
      .catch(function () { /* blocked meanwhile */ });
  }

  function ask() {
    if (!granted()) { return; }
    fetch('/about/news', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (d) {
      var seen = load('al1-news'), bad = d.state === 'fault' || d.state === 'off';
      // the first look only notes how things are; every tab reads the same notes, so one of them speaks
      var id = d.first ? d.first.id : 0, known = 'state' in seen;
      save('al1-news', { state: d.state, id: Math.max(id, seen.id || 0) });
      if (!known) { return; }
      if (cfg.first && id > (seen.id || 0)) {
        show(tr('nt_first') + ': ' + d.first.name, [d.first.flight, d.first.type, d.first.operator].filter(Boolean).join(' · '), '/flights/show?id=' + id, 'al1-first');
      }
      var was = seen.state === 'fault' || seen.state === 'off';
      if (cfg.trouble && bad !== was) { show(tr(bad ? 'nt_bad' : 'nt_good'), bad ? tr('st_' + d.state) : '', '/live', 'al1-state'); }
    }).catch(function () { /* offline: next time */ });
  }
  ask();
  setInterval(ask, EVERY);

  // About > Phone app
  var $ = function (id) { return document.getElementById(id); };
  if (!$('pwa-card')) { return; }
  var installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone, offer = null;
  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); offer = e; $('pwa-install').hidden = false; });
  $('pwa-install').addEventListener('click', function () {
    offer.prompt();
    offer.userChoice.then(function () { offer = null; $('pwa-install').hidden = true; });
  });
  $('pwa-installed').hidden = !installed;
  $('pwa-ios').hidden = installed || !/iphone|ipad|ipod/i.test(navigator.userAgent);
  $('pwa-insecure').hidden = window.isSecureContext;
  $('pwa-notify').hidden = !can;
  if (!can) { return; }
  function paint() {
    $('nt-on').checked = granted();
    $('nt-denied').hidden = Notification.permission !== 'denied';
    ['first', 'trouble'].forEach(function (k) { $('nt-' + k).checked = cfg[k]; $('nt-' + k).disabled = !granted(); });
  }
  $('nt-on').addEventListener('change', function () {
    cfg.on = this.checked;
    if (!cfg.on) { save('al1-notify', cfg); paint(); return; }
    Notification.requestPermission().then(function (p) {
      cfg.on = p === 'granted';
      save('al1-notify', cfg);
      paint();
      if (cfg.on) { show(tr('nt_test'), '', '/about', 'al1-test'); ask(); }
    });
  });
  ['first', 'trouble'].forEach(function (k) {
    $('nt-' + k).addEventListener('change', function () { cfg[k] = this.checked; save('al1-notify', cfg); });
  });
  paint();
})();
