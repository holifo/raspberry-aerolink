// Screenshots of the test server: node shots.js PORT COOKIE OUT CHROME
const [port, cookie, out, chrome] = process.argv.slice(2);
const { chromium } = require(process.env.XDG_CACHE_HOME ? process.env.XDG_CACHE_HOME + '/al1-webtest/node_modules/playwright-core'
  : require('os').homedir() + '/.cache/al1-webtest/node_modules/playwright-core');
const pages = { flights: '/flights', filtered: '/flights?ac=narrow&sort=operator&dir=asc', flight: '/flights/show?id=3', messages: '/messages', live: '/live', map: '/map', statistics: '/statistics', all: '/statistics/all', aircraft: '/statistics/aircraft', about: '/about',
  settings: '/admin/settings', security: '/admin/security', analytics: '/admin/analytics', log: '/admin/log' };
// what a person would see as broken: a page wider than the screen, text that runs off its edge, a button's text in its own colour
function faults() {
  const out = [], W = innerWidth;
  const rgb = v => { const n = v.match(/[\d.]+/g).map(Number); if (v.startsWith('color(srgb')) { [0, 1, 2].forEach(i => { n[i] *= 255; }); } return n.length < 4 ? [...n, 1] : n; };
  const over = (a, b) => [0, 1, 2].map(i => a[i] * a[3] + b[i] * (1 - a[3])).concat(1);
  const light = c => { const [r, g, b] = c.map(v => (v /= 255) <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * r + .7152 * g + .0722 * b; };
  const ratio = (a, b) => { const x = light(a), y = light(b); return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); };
  // what is behind it, or null where it is faded on purpose or lies on a picture
  const behind = e => {
    const all = [];
    for (let q = e; q; q = q.parentElement) { const s = getComputedStyle(q); if (+s.opacity < 1 || s.backgroundImage !== 'none' || q.matches('.sr-only, #map, .spec-wrap, .sl-console, [disabled]')) { return null; } all.push(rgb(s.backgroundColor)); if (all[all.length - 1][3] === 1) { break; } }
    return all.reverse().reduce((b, a) => over(a, b), [255, 255, 255, 1]);
  };
  if (document.documentElement.scrollWidth > W + 1) { out.push(document.documentElement.scrollWidth - W + ' px too wide'); }
  const nav = document.querySelector('header .navbar-nav');
  if (nav && nav.scrollWidth > nav.clientWidth + 1) { out.push('the menu is cut'); }
  for (const e of document.querySelectorAll('body *')) {
    const r = e.getBoundingClientRect(), s = getComputedStyle(e);
    if (!r.width || !r.height || s.visibility === 'hidden' || ![...e.childNodes].some(x => x.nodeType === 3 && x.data.trim())) { continue; }
    const b = e.namespaceURI.endsWith('svg') ? null : behind(e);
    if (b) { const c = ratio(over(rgb(s.color), b), b); if (c < 4.5) { out.push('hard to read, ' + c.toFixed(1) + ' ' + s.color + ' on ' + b.slice(0, 3).map(Math.round) + ': ' + e.tagName + '.' + e.className + ' ' + e.textContent.trim().slice(0, 20)); } }
    let q = e, shut = false;
    while ((q = q.parentElement)) { if (getComputedStyle(q).overflowX !== 'visible') { shut = true; break; } }
    if (!shut && (r.right > W + 1 || r.left < -1)) { out.push('off the edge: ' + e.textContent.trim().slice(0, 30)); }
  }
  return [...new Set(out)].slice(0, 12);
}
// what the sample data doesn't have: long names, a pause with its reason, a setting that waits for the install
function lengthen() {
  document.querySelectorAll('.fl-table .op').forEach((x, i) => { x.textContent = ['Middle East Airlines', 'Royal Jordanian Airlines', 'Southwind Airlines'][i % 3]; });
  document.querySelectorAll('.fl-table .fl-no a').forEach(x => { x.textContent = x.textContent.length > 5 ? 'TC-LGHX' : 'MEA0242'; });
  document.querySelectorAll('#receivers .st-pill span:last-child').forEach(x => { x.textContent = 'VDL2: ' + tr('st_paused') + ' · ' + tr('st_meteor') + ' · ' + tr('st_until').replace('{t}', '19:49'); });
  const at = document.querySelector('.set-intro + .set-tools');
  if (at) { at.insertAdjacentHTML('beforebegin', '<div class="alert alert-info set-pending-note">' + tr('set_pending_cmd', '') + ' <code class="set-cmd">cd ~/raspberry-aerolink &amp;&amp; ./install_and_upgrade.sh</code></div>'); }
}
(async () => {
  const b = await chromium.launch({ executablePath: chrome });
  let bad = 0;
  const look = async (p, what) => { for (const f of await p.evaluate(faults)) { bad++; console.log('  FAIL  ' + what + ': ' + f); } };
  for (const scheme of ['light', 'dark']) for (const width of [1000, 390]) {
    const c = await b.newContext({ colorScheme: scheme, viewport: { width, height: 800 } });
    await c.addCookies([{ name: cookie.split('=')[0], value: cookie.slice(cookie.indexOf('=') + 1), url: 'http://127.0.0.1:' + port }]);
    for (const [name, path] of Object.entries(pages)) {
      const p = await c.newPage();
      p.on('pageerror', e => { bad++; console.log('  FAIL  script error on ' + path + ': ' + e.message); });
      await p.goto('http://127.0.0.1:' + port + path, { waitUntil: 'load' });
      await p.waitForTimeout(name === 'map' || name === 'flight' || name === 'live' || name === 'analytics' || name === 'log' ? 900 : 150);
      await look(p, `${path} at ${width}, ${scheme}`);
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
  // every language on a small phone and a tablet, with the longest things that come
  await Promise.all(['en', 'gr', 'de', 'fr', 'it', 'es', 'cn', 'hi', 'ar'].map(async lang => {
    const x = await b.newContext();
    await x.addCookies([{ name: 'al1-lang', value: lang }, { name: cookie.split('=')[0], value: cookie.slice(cookie.indexOf('=') + 1) }].map(k => ({ ...k, url: 'http://127.0.0.1:' + port })));
    const t = await x.newPage();
    for (const path of ['/flights', '/flights/show?id=3', '/live', '/map', '/statistics', '/statistics/all', '/statistics/aircraft', '/messages', '/about', '/admin/settings', '/admin/security', '/admin/log', '/admin/analytics']) {
      await t.goto('http://127.0.0.1:' + port + path, { waitUntil: 'load' });
      if (path === '/live') { await t.waitForSelector('#receivers .st-pill'); }
      await t.evaluate(lengthen);
      for (const width of [360, 768]) { await t.setViewportSize({ width, height: 800 }); await look(t, `${path} at ${width} in ${lang}`); }
      if (['/flights', '/live', '/admin/settings'].includes(path) && ['ar', 'gr'].includes(lang)) { await t.screenshot({ path: `${out}/tablet_${lang}_${path.replace(/\W/g, '')}.png` }); await t.setViewportSize({ width: 360, height: 800 }); await t.screenshot({ path: `${out}/small_${lang}_${path.replace(/\W/g, '')}.png` }); }
    }
    await x.close();
  }));
  // the five themes: every page, on a computer, a tablet and two phones, signed in and out
  const site = 'http://127.0.0.1:' + port, seen = new Set();
  await Promise.all(['solarized', 'nord', 'dracula', 'gruvbox', 'neon'].map(async id => {
    for (const mine of [true, false]) {
      const x = await b.newContext({ viewport: { width: 1000, height: 800 } }), t = await x.newPage();
      if (mine) { await x.addCookies([{ name: cookie.split('=')[0], value: cookie.slice(cookie.indexOf('=') + 1), url: site }]); }
      t.on('pageerror', e => { bad++; console.log('  FAIL  script error in ' + id + ': ' + e.message); });
      // chosen once in the menu, it stays on every page
      await t.goto(site + '/about', { waitUntil: 'load' });
      await t.click('#theme-toggle');
      await t.click(`[data-set-theme="${id}"]`);
      for (const [name, path] of mine ? Object.entries(pages) : [['v-live', '/live'], ['v-flight', '/flights/show?id=3'], ['v-login', '/admin/login'], ['v-messages', '/messages']]) {
        await t.goto(site + path, { waitUntil: 'load' });
        await t.waitForTimeout(/map|flight|live|analytics|log/.test(name) ? 700 : 100);
        if (await t.evaluate(() => document.documentElement.dataset.palette) !== id) { bad++; console.log(`  FAIL  ${id} is not kept on ${path}`); }
        seen.add(await t.evaluate(() => getComputedStyle(document.body).backgroundColor));
        await t.screenshot({ path: `${out}/${id}_${name}_1000.png`, fullPage: true });
        await t.evaluate(lengthen);
        for (const width of [1000, 768, 390, 360]) { await t.setViewportSize({ width, height: 800 }); await look(t, `${path} in ${id} at ${width}`); if (width === 390) { await t.screenshot({ path: `${out}/${id}_${name}_390.png`, fullPage: true }); } }
        await t.setViewportSize({ width: 1000, height: 800 });
      }
      if (mine) {                        // open graphs and the menu itself follow a change at once; back to the device's choice
        await t.goto(site + '/statistics/all', { waitUntil: 'load' });
        const bars = () => t.$eval('#chart-flights svg', g => g.outerHTML), was = await bars();
        await t.click('#theme-toggle');
        await look(t, 'the theme menu in ' + id);
        await t.screenshot({ path: `${out}/${id}_menu.png` });
        await t.click('[data-set-theme="auto"]');
        await t.waitForTimeout(100);
        if (await bars() === was || await t.evaluate(() => document.documentElement.dataset.palette || localStorage.getItem('al1-theme'))) { bad++; console.log('  FAIL  back from ' + id); }
      }
      await x.close();
    }
  }));
  if (seen.size !== 5 || !seen.has('rgb(0, 0, 0)')) { bad++; console.log('  FAIL  the themes look alike, or none is true black: ' + [...seen]); }
  // what only a visitor sees
  for (const colorScheme of ['light', 'dark']) {
    const v = await b.newContext({ colorScheme, viewport: { width: 360, height: 800 } }), t = await v.newPage();
    for (const path of ['/live', '/flights/show?id=3', '/messages', '/admin/login']) { await t.goto('http://127.0.0.1:' + port + path, { waitUntil: 'load' }); await look(t, `${path} signed out, ${colorScheme}`); await t.screenshot({ path: `${out}/visitor_${path.replace(/\W/g, '')}_${colorScheme}.png` }); }
    await v.close();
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
