// The filters above the flights and above one flight's messages (#filters): a choice applies at once,
// and what is empty stays out of the address.
(function () {
  var form = document.getElementById('filters');
  if (!form) { return; }
  function go() {
    Array.prototype.forEach.call(form.elements, function (e) { if (e.name && !e.value) { e.disabled = true; } });
    form.submit();
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); go(); });
  form.addEventListener('change', function (e) { if (e.target.type !== 'search') { go(); } });
  // back from the next page: the browser may keep the fields switched off
  window.addEventListener('pageshow', function () { Array.prototype.forEach.call(form.elements, function (e) { e.disabled = false; }); });
})();
