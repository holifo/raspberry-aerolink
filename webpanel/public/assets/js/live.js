// Flights, Messages and Live: every 10 s (or data-every) the page is fetched again and its list (#live) replaced, so
// the server draws it in one place only. Not while text in it is selected or it has the focus (a
// message's "original" may have it: what was opened or closed stays so).
(function () {
  function details(box) {
    var out = {};
    box.querySelectorAll('.msg').forEach(function (m) { out[m.dataset.id] = m.querySelector('details'); });
    return out;
  }
  function swap(box, fresh) {
    var old = details(box), now = details(fresh), at = document.activeElement, id = null;
    Object.keys(now).forEach(function (k) {
      if (!old[k]) { return; }
      now[k].open = old[k].open;
      if (old[k].contains(at)) { id = k; }
    });
    if (fresh.innerHTML === box.innerHTML) { return; }
    box.innerHTML = fresh.innerHTML;
    if (id) { details(box)[id].querySelector('summary').focus({ preventScroll: true }); }
  }
  var first = document.getElementById('live');
  setInterval(function () {
    var box = document.getElementById('live'), sel = window.getSelection(), at = document.activeElement;
    if (document.hidden || (sel && !sel.isCollapsed && box.contains(sel.anchorNode)) || (box.contains(at) && at.tagName !== 'SUMMARY')) { return; }
    fetch(location.href, { credentials: 'same-origin' }).then(function (r) {
      if (r.redirected || !r.ok) { throw 0; }
      return r.text();
    }).then(function (html) {
      var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('live');
      if (fresh) { swap(box, fresh); }
    }).catch(function () {});
  }, (first.dataset.every || 10) * 1000);
})();
