/* Injected by router.php in the Arena preview only: carries the session id without cookies. */
(function () {
  var id = '__ID__';
  function add(url) {
    try {
      var u = new URL(url, document.baseURI);
      if (u.origin !== location.origin) return url;
      u.searchParams.set('_ps', id);
      return u.href;
    } catch (e) { return url; }
  }
  ['pushState', 'replaceState'].forEach(function (name) {
    var original = history[name];
    history[name] = function (state, title, url) {
      return original.call(this, state, title, url == null ? url : add(String(url)));
    };
  });
  history.replaceState(history.state, '', location.href);

  var open = XMLHttpRequest.prototype.open;
  XMLHttpRequest.prototype.open = function () {
    arguments[1] = add(String(arguments[1]));
    return open.apply(this, arguments);
  };
  var fetch = window.fetch;
  window.fetch = function (input, init) {
    return fetch.call(window, input instanceof Request ? new Request(add(input.url), input) : add(String(input)), init);
  };

  function prepareForm(form) {
    if (form.method === 'get') {
      if (form.querySelector('input[name="_ps"]')) return;
      var input = document.createElement('input');
      input.type = 'hidden'; input.name = '_ps'; input.value = id;
      form.appendChild(input);
    } else {
      form.setAttribute('action', add(form.getAttribute('action') || location.href));
    }
  }
  var submit = HTMLFormElement.prototype.submit;
  HTMLFormElement.prototype.submit = function () { prepareForm(this); return submit.call(this); };
  // Bubble phase on window: runs after the page's own handlers have set the final action.
  window.addEventListener('submit', function (e) { prepareForm(e.target); });
  ['mousedown', 'click', 'keydown'].forEach(function (type) {
    window.addEventListener(type, function (e) {
      var a = e.target.closest && e.target.closest('a[href]');
      if (a && !/^(#|javascript:|mailto:|tel:)/i.test(a.getAttribute('href'))) a.href = add(a.href);
    }, true);
  });
})();
