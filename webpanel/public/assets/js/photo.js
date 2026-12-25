// The aircraft's photo on a flight's page (Lib/Photo.php). It comes after the page, so a slow photo site
// holds nothing up; without a photo the page stays as it is.
(function () {
  var box = document.querySelector('[data-photo]');
  if (!box || !window.fetch) { return; }
  fetch('/flights/photo?id=' + encodeURIComponent(box.dataset.photo)).then(function (r) { return r.json(); }).then(function (p) {
    if (!p.image) { return; }
    var a = document.createElement('a');
    a.href = p.link; a.target = '_blank'; a.rel = 'noopener';
    var img = new Image();
    img.alt = box.dataset.name;
    img.onload = function () { box.hidden = false; };
    var by = document.createElement('figcaption');
    by.textContent = '\u00a9 ' + p.author + ' \u00b7 airport-data.com';
    a.appendChild(img); a.appendChild(by); box.appendChild(a);
    img.src = p.image;
  }).catch(function () {});
})();
