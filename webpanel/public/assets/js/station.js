// The header's Listening / Paused / Fault, kept current.
(function () {
  var pill = document.getElementById('station');
  if (!pill) { return; }
  var text = pill.querySelector('.st-text');
  function show(s) {
    pill.className = 'st-pill st-' + s.state;
    var t = tr('st_' + s.state, s.state);
    if (s.reason) { t += ': ' + tr('st_' + s.reason, s.reason); }
    if (s.until) { t += ' · ' + tr('st_until', '{t}').replace('{t}', s.until); }
    if (text.textContent !== t) { text.textContent = t; }
    pill.title = t;
  }
  pill.title = text.textContent;
  setInterval(function () {
    if (document.hidden) { return; }
    fetch('/flights/status').then(function (r) { return r.json(); }).then(show).catch(function () {});
  }, 10000);
})();
