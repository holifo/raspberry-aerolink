// The phone app's service worker: the site's look is kept for quick starts, the last copy of a few
// public pages is shown when the station can't be reached, and a tapped notification opens its page.
// Only KEEP is ever kept: a page that could hold a message's text or needs the sign-in never is.
const CACHE = 'al1-v2';
const OFFLINE = '/offline.html';
const KEEP = ['/', '/flights', '/statistics', '/about'];

self.addEventListener('install', (e) => {
  self.skipWaiting();
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll([OFFLINE, '/assets/web_img/icon-192.png'])));
});

self.addEventListener('activate', (e) => {
  // other caches of this address are not ours to delete: a sibling project may run on it
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k.startsWith('al1-') && k !== CACHE).map((k) => caches.delete(k))))
    .then(() => self.clients.claim()));
});

// keep a copy; an older version of the same file (?v=) goes
async function keep(req, res) {
  const c = await caches.open(CACHE), path = new URL(req.url).pathname;
  for (const old of await c.keys()) { if (old.url !== req.url && new URL(old.url).pathname === path) await c.delete(old); }
  await c.put(req, res);
}

self.addEventListener('fetch', (e) => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== self.location.origin) return;
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).then((res) => {
      if (res.ok && !res.redirected && !url.search && KEEP.includes(url.pathname) && !/no-store/.test(res.headers.get('Cache-Control') || '')) {
        e.waitUntil(keep(req, res.clone()));
      }
      return res;
    }).catch(async () => (KEEP.includes(url.pathname) && await caches.match(url.pathname)) || caches.match(OFFLINE)));
  } else if (url.pathname.startsWith('/assets/')) {
    e.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
      if (res.ok) e.waitUntil(keep(req, res.clone()));
      return res;
    })));
  }
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const target = new URL((e.notification.data && e.notification.data.url) || '/flights', self.location.origin).href;
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    const w = list.find((x) => x.url === target);
    return w ? w.focus() : self.clients.openWindow(target);
  }));
});
