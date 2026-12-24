// Screenshots of the test server: node shots.js PORT COOKIE OUT CHROME
const [port, cookie, out, chrome] = process.argv.slice(2);
const { chromium } = require(process.env.XDG_CACHE_HOME ? process.env.XDG_CACHE_HOME + '/al1-webtest/node_modules/playwright-core'
  : require('os').homedir() + '/.cache/al1-webtest/node_modules/playwright-core');
const pages = { flights: '/flights', filtered: '/flights?ac=narrow&sort=operator&dir=asc', flight: '/flights/show?id=3', messages: '/messages', live: '/live', map: '/map', statistics: '/statistics', about: '/about',
  settings: '/admin/settings', security: '/admin/security' };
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
      await p.waitForTimeout(name === 'map' || name === 'flight' || name === 'live' ? 900 : 150);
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
  const f = await b.newPage();
  await f.goto('http://127.0.0.1:' + port + '/flights?sort=reg&dir=asc');
  await Promise.all([f.waitForNavigation(), f.selectOption('select[name=ac]', 'wide')]);
  const q = new URL(f.url()).search, kinds = await f.$$eval('.fl-table tbody tr td:nth-child(4)', t => t.map(x => x.textContent));
  if (q !== '?ac=wide&sort=reg&dir=asc' || !kinds.length || kinds.some(k => k !== 'B77W')) { bad++; console.log('  FAIL  the filter: ' + q + ' ' + kinds); }
  await b.close();
  process.exit(bad ? 1 : 0);
})();
