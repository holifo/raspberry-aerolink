// Screenshots of the test server: node shots.js PORT COOKIE OUT CHROME
const [port, cookie, out, chrome] = process.argv.slice(2);
const { chromium } = require(process.env.XDG_CACHE_HOME ? process.env.XDG_CACHE_HOME + '/al1-webtest/node_modules/playwright-core'
  : require('os').homedir() + '/.cache/al1-webtest/node_modules/playwright-core');
const pages = { flights: '/flights', filtered: '/flights?ac=narrow&sort=operator&dir=asc', flight: '/flights/show?id=3', messages: '/messages', live: '/live', map: '/map', statistics: '/statistics', all: '/statistics/all', aircraft: '/statistics/aircraft', about: '/about',
  settings: '/admin/settings', security: '/admin/security', analytics: '/admin/analytics', log: '/admin/log' };
(async () => {
  const b = await chromium.launch({ executablePath: chrome });
  let bad = 0;
  for (const scheme of ['light', 'dark']) for (const width of [1000, 390]) {
    const c = await b.newContext({ colorScheme: scheme, viewport: { width, height: 800 } });
    await c.addCookies([{ name: cookie.split('=')[0], value: cookie.slice(cookie.indexOf('=') + 1), url: 'http://127.0.0.1:' + port }]);
    for (const [name, path] of Object.entries(pages)) {
      const p = await c.newPage();
      p.on('pageerror', e => { bad++; console.log('  FAIL  script error on ' + path + ': ' + e.message); });
      await p.goto('http://127.0.0.1:' + port + path, { waitUntil: 'load' });
      await p.waitForTimeout(name === 'map' || name === 'flight' || name === 'live' || name === 'analytics' || name === 'log' ? 900 : 150);
      const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      if (over > 1) { bad++; console.log('  FAIL  ' + path + ' is ' + over + ' px too wide at ' + width); }
      await p.screenshot({ path: `${out}/${name}_${width}_${scheme}.png`, fullPage: true });
      await p.close();
    }
    await c.close();
  }
  // an original that was opened stays open, and one that was closed stays closed, when the list is fetched again
  const c = await b.newContext();
  await c.addCookies([{ name: cookie.split('=')[0], value: cookie.slice(cookie.indexOf('=') + 1), url: 'http://127.0.0.1:' + port }]);
  const p = await c.newPage();
  await p.goto('http://127.0.0.1:' + port + '/live');
  const id = await p.evaluate(() => {
    const d = [...document.querySelectorAll('#live details')], shut = d.find(x => !x.open), open = d.find(x => x.open);
    shut.querySelector('summary').click(); open.querySelector('summary').click(); shut.querySelector('summary').focus();
    document.querySelector('#live .msg').dataset.old = '1'; document.querySelector('#live .msg-say').textContent = 'old';
    return [shut, open].map(x => x.closest('.msg').dataset.id);
  });
  await p.waitForFunction(() => !document.querySelector('#live [data-old]'), null, { timeout: 9000 }).catch(() => { bad++; console.log('  FAIL  the live list is not fetched again'); });
  const kept = await p.evaluate(([a, z]) => [a, z].map(i => document.querySelector('.msg[data-id="' + i + '"] details').open).join() + ',' + document.activeElement.tagName, id);
  if (kept !== 'true,false,SUMMARY') { bad++; console.log('  FAIL  opened originals: ' + kept); }
  if (await p.locator('.sig-row').count() !== 6) { bad++; console.log('  FAIL  the signal rows'); }
  // a filter applies at once, keeps the order and leaves what is empty out of the address
  // everything since the start: the graphs, their numbers, the presentation and a saved picture
  const g = await b.newPage({ viewport: { width: 1280, height: 720 }, acceptDownloads: true });
  await g.goto(`http://127.0.0.1:${port}/statistics/all`, { waitUntil: 'load' });
  const drawn = await g.$$eval('#charts .chart svg', s => s.length), bad_ = await g.$$eval('#charts svg', s => s.filter(x => /NaN|undefined|Infinity/.test(x.outerHTML)).length);
  await g.click('#chart-flights .ch-b');
  const rows = await g.$$eval('#chart-flights tr', t => t.length);
  await g.hover('#chart-messages g[data-t]:last-of-type');
  const tipped = await g.textContent('.ch-tip:not([hidden])');
  const got = g.waitForEvent('download');
  await g.click('#chart-week .ch-b:last-of-type');
  const png = require('fs').readFileSync(await (await got).path());
  await g.click('#present');
  for (let i = 0; i < 20; i++) { await g.keyboard.press('ArrowRight'); }
  const end = await g.textContent('.sl-n'), slides = await g.$$eval('.sl-page svg', s => s.length);
  await g.keyboard.press('Home');
  if (out) { await g.waitForTimeout(300); await g.screenshot({ path: out + '/slide-first.png' }); await g.keyboard.press('ArrowRight'); await g.screenshot({ path: out + '/slide-flights.png' }); require('fs').writeFileSync(out + '/saved-week.png', png); }
  await g.keyboard.press('Escape');
  const shut = await g.$eval('.slides', s => s.hidden);
  const okay = drawn === 11 && !bad_ && rows >= 8 && /·/.test(tipped) && png.readUInt32BE(16) === 1920 && png.readUInt32BE(20) === 1080 && end === '12 / 12' && slides === 1 && shut;
  if (!okay) { bad++; }
  console.log((okay ? '  ok    ' : '  FAIL  ') + 'the graphs since the start, their numbers, slides and pictures ' + [drawn, bad_, rows, tipped, png.length, end, shut].join());
  await g.close();
  const f = await b.newPage();
  await f.goto('http://127.0.0.1:' + port + '/flights?sort=reg&dir=asc');
  await Promise.all([f.waitForNavigation(), f.selectOption('select[name=ac]', 'wide')]);
  const q = new URL(f.url()).search, kinds = await f.$$eval('.fl-table tbody tr td:nth-child(4)', t => t.map(x => x.textContent));
  if (q !== '?ac=wide&sort=reg&dir=asc' || !kinds.length || kinds.some(k => k !== 'B77W')) { bad++; console.log('  FAIL  the filter: ' + q + ' ' + kinds); }
  // the menu in its longest language at the widths between a phone and a computer
  const w = await b.newContext();
  await w.addCookies([{ name: 'al1-lang', value: 'gr', url: 'http://127.0.0.1:' + port }]);
  const m = await w.newPage();
  for (const width of [340, 576, 700, 820, 1000, 1100]) {
    await m.setViewportSize({ width, height: 700 });
    await m.goto('http://127.0.0.1:' + port + '/about');
    const over = await m.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    if (over > 1) { bad++; console.log('  FAIL  the Greek menu is ' + over + ' px too wide at ' + width); }
  }
  // the notifications: the first look says nothing, then a new aircraft, a stop and the return, each once
  const n = await b.newContext({ permissions: ['notifications'] });
  const t = await n.newPage();
  await t.addInitScript(() => {
    localStorage.setItem('al1-notify', '{"on":true}');
    ServiceWorkerRegistration.prototype.showNotification = (title, o) => { (window.said = window.said || []).push(title + '|' + o.data.url); return Promise.resolve(); };
    const real = window.fetch;
    window.fetch = (u, o) => u === '/about/news' ? Promise.resolve(new Response(localStorage.getItem('news'))) : real(u, o);
  });
  const said = [];
  await t.goto('http://127.0.0.1:' + port + '/about');
  for (const [state, id] of [['listening', 5], ['paused', 5], ['listening', 6], ['off', 6], ['fault', 6], ['listening', 6]]) {
    await t.evaluate(x => localStorage.setItem('news', x), JSON.stringify({ state, first: { id, name: 'SX-NEW', type: 'A320' } }));
    await t.reload();
    await t.waitForTimeout(300);
    said.push(((await t.evaluate(() => window.said)) || []).join());
  }
  const want = '//New aircraft: SX-NEW|/flights/show?id=6/The station has stopped receiving|/live//The station is receiving again|/live';
  if (said.join('/') !== want) { bad++; console.log('  FAIL  the notifications: ' + said.join('/')); }
  // the app: what was opened shows again without the station, but nothing that holds a message or needs the sign-in
  // (the station behind a relay that can be switched off: the browser's own offline mode doesn't reach the worker)
  const http = require('http'), relay = http.createServer((q, r) => {
    q.pipe(http.request({ port, host: '127.0.0.1', path: q.url, method: q.method, headers: q.headers }, x => { r.writeHead(x.statusCode, x.headers); x.pipe(r); }));
  });
  await new Promise(r => relay.listen(0, '127.0.0.1', r));
  const base = 'http://127.0.0.1:' + relay.address().port;
  const a = await b.newContext();
  await a.addCookies([{ name: cookie.split('=')[0], value: cookie.slice(cookie.indexOf('=') + 1), url: base }]);
  const o = await a.newPage(), go = path => o.goto(base + path, { waitUntil: 'load' });
  await go('/about');
  await o.evaluate(() => navigator.serviceWorker.ready.then(() => navigator.serviceWorker.controller || new Promise(r => navigator.serviceWorker.addEventListener('controllerchange', r))));
  for (const path of ['/about', '/flights', '/flights/show?id=3', '/live', '/messages', '/admin/settings', '/admin/log', '/statistics']) { await go(path); await o.waitForTimeout(150); }
  const cached = await o.evaluate(async () => {
    const out = [];
    for (const k of await caches.keys()) { const c = await caches.open(k); for (const r of await c.keys()) { out.push([new URL(r.url).pathname, await (await c.match(r)).text()]); } }
    return out;
  });
  const names = cached.map(x => x[0]).filter(x => !x.startsWith('/assets/')).sort().join();
  if (names !== '/about,/flights,/offline.html,/statistics') { bad++; console.log('  FAIL  the app keeps ' + names); }
  if (cached.some(x => x[1].includes('SECRETTEXT'))) { bad++; console.log("  FAIL  the app keeps a message's text"); }
  relay.close();
  relay.closeAllConnections();
  await go('/about');
  if (!(await o.title()).includes('AeroLink ·') || !await o.locator('#pwa-card').count()) { bad++; console.log('  FAIL  a page opened before does not show offline'); }
  await go('/messages');
  if (!await o.locator('#offline').count()) { bad++; console.log('  FAIL  no offline page'); }
  await b.close();
  process.exit(bad ? 1 : 0);
})();
