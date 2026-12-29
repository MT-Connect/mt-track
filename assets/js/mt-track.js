(function (w, d) {
  var C = w.__mtk;
  if (!C || w.__mtkLoaded) return;
  w.__mtkLoaded = true;

  var AD_SELECTOR = [
    'iframe[id^="google_ads_iframe"]',   // Google Ad Manager
    'iframe[id^="aswift_"]',             // AdSense
    'ins.adsbygoogle iframe',            // AdSense (variants)
    '.groone iframe',                    // Groone
    '[data-google-query-id] iframe',     // any GPT slot
    '[id^="div-gpt-ad"] iframe'          // standard GPT slot ids
  ].join(', ');
  var SLOT_SELECTOR = '[data-google-query-id], [id^="div-gpt-ad"], ins.adsbygoogle, .groone';
  var VIEW_RATIO = 0.5;     // 50% of the ad visible...
  var VIEW_MS = 1000;       // ...for at least 1 second
  var VIEW_BATCH_MS = 2000; // views wait this long to share one server request
  var GEO_WAIT_MS = 1000;   // first page of a visit: max wait for the location before starting the pixel
  var DEBUG = /[?&]adclickdebug/.test(location.search);
  var STANDARD = ['AddPaymentInfo', 'AddToCart', 'AddToWishlist', 'CompleteRegistration', 'Contact', 'CustomizeProduct',
    'Donate', 'FindLocation', 'InitiateCheckout', 'Lead', 'PageView', 'Purchase', 'Schedule', 'Search', 'StartTrial',
    'SubmitApplication', 'Subscribe', 'ViewContent'];

  function log() {
    if (DEBUG) console.log.apply(console, ['[adtrack]'].concat([].slice.call(arguments)));
  }

  function randomHex(bytes) {
    var a = new Uint8Array(bytes);
    w.crypto.getRandomValues(a);
    return [].map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }

  function merge(a, b) {
    var out = {}, k;
    for (k in a) out[k] = a[k];
    for (k in b) out[k] = b[k];
    return out;
  }

  // ---- Visitor ids (_fbp, _fbc, external_id) ----
  function getCookie(name) {
    var m = d.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    return m ? m[1] : '';
  }

  // Widest domain that accepts cookies, so subdomains share the same ids
  var root = (function () {
    var parts = location.hostname.split('.');
    if (/^[\d.]+$/.test(location.hostname)) return '';
    for (var i = 2; i <= parts.length; i++) {
      var domain = parts.slice(-i).join('.');
      d.cookie = '_mtk_t=1; path=/; SameSite=Lax; domain=' + domain;
      if (getCookie('_mtk_t')) {
        d.cookie = '_mtk_t=; path=/; max-age=0; domain=' + domain;
        return domain;
      }
    }
    return '';
  })();

  function setCookie(name, value, days) {
    d.cookie = name + '=' + value + '; path=/; max-age=' + days * 86400 + '; SameSite=Lax' +
      (root ? '; domain=' + root : '') + (location.protocol === 'https:' ? '; Secure' : '');
  }

  // Same format as Meta's own script, which reuses the cookies when they exist
  function fbId(tail) {
    return 'fb.' + (root ? root.split('.').length - 1 : 0) + '.' + Date.now() + '.' + tail;
  }

  function prepareIds() {
    if (!getCookie('_fbp')) setCookie('_fbp', fbId(Math.floor(1e9 + Math.random() * 9e9)), 90);
    var m = location.search.match(/[?&]fbclid=([\w-]+)/);
    if (m && getCookie('_fbc').indexOf('.' + m[1]) === -1) setCookie('_fbc', fbId(m[1]), 90);
    var id = getCookie('_mtk_id');
    if (!/^[a-f0-9]{64}$/.test(id)) id = randomHex(32);
    setCookie('_mtk_id', id, 365);
    return id;
  }

  // ---- Browser (Meta Pixel) ----
  !function(f,b,e,v,n,t,s)
  {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
  n.callMethod.apply(n,arguments):n.queue.push(arguments)};
  if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
  n.queue=[];t=b.createElement(e);t.async=!0;
  t.src=v;s=b.getElementsByTagName(e)[0];
  s.parentNode.insertBefore(t,s)}(w, d,'script',
  'https://connect.facebook.net/en_US/fbevents.js');

  var externalId = '';
  var started = false;
  var waiting = [];

  // geo: ct, st, zp and country, already hashed by the server
  function startPixel(geo) {
    if (started) return;
    started = true;
    C.pixels.forEach(function (id) {
      w.fbq('init', id, merge(geo || {}, { external_id: externalId }));
    });
    log('pixel started', geo);
    waiting.splice(0).forEach(function (args) { toBrowser.apply(null, args); });
  }

  function toBrowser(name, data, id) {
    if (!started) { waiting.push([name, data, id]); return; }
    var method = STANDARD.indexOf(name) > -1 ? 'trackSingle' : 'trackSingleCustom';
    C.pixels.forEach(function (pixel) {
      w.fbq(method, pixel, name, merge(data, {}), { eventID: id });
    });
  }

  // ---- Server (Conversions API, through WordPress) ----
  var queue = [];
  var timer = null;

  function takeBody() {
    clearTimeout(timer);
    timer = null;
    var now = Date.now();
    return JSON.stringify({
      u: location.href,
      fbp: getCookie('_fbp'),
      fbc: getCookie('_fbc'),
      x: externalId,
      e: queue.splice(0, 30).map(function (e) { return { n: e.n, id: e.id, d: e.d, a: now - e.t }; })
    });
  }

  function flush() {
    while (queue.length) {
      var body = takeBody();
      if (!(navigator.sendBeacon && navigator.sendBeacon(C.endpoint, new Blob([body], { type: 'application/json' })))) {
        post(body).catch(function () {});
      }
    }
  }

  function post(body) {
    return fetch(C.endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      keepalive: true,
      body: body
    });
  }

  // The same event id goes both ways, so Meta counts the event once
  function track(names, extra) {
    var data = merge(C.page, extra);
    names.forEach(function (name) {
      var id = randomHex(16);
      log('track', name, id, data);
      toBrowser(name, data, id);
      if (C.server) queue.push({ n: name, id: id, d: data, t: Date.now() });
    });
  }

  // ---- Page view ----
  function savedGeo(value) {
    try {
      if (value) sessionStorage.setItem('_mtk_geo', JSON.stringify(value));
      return JSON.parse(sessionStorage.getItem('_mtk_geo'));
    } catch (e) { return null; }
  }

  function pageView() {
    externalId = prepareIds();
    var geo = savedGeo();
    if (geo) startPixel(geo);
    else setTimeout(startPixel, GEO_WAIT_MS);
    track(['PageView'], {});
    // Without tokens the request still runs once per visit, to get the location for the pixel
    if (!C.server && geo) return;
    post(takeBody())
      .then(function (r) { return r.ok ? r.json() : {}; })
      .then(function (r) { startPixel(savedGeo(r.geo) || r.geo); })
      .catch(function () { startPixel(); });
  }

  // ---- Ads ----
  function isAd(el) {
    return !!el && el.tagName === 'IFRAME' && el.matches(AD_SELECTOR);
  }

  function network(el) {
    if (el.closest('.groone')) return 'groone';
    if (/^google_ads_iframe/.test(el.id)) return 'gam';
    if (/^aswift_/.test(el.id) || el.closest('ins.adsbygoogle')) return 'adsense';
    return 'other';
  }

  function label(el) {
    var box = el.parentElement && el.parentElement.closest(SLOT_SELECTOR);
    // GPT slot divs carry the readable name (e.g. "Content1")
    while (box && !box.id && box.parentElement) {
      box = box.parentElement.closest(SLOT_SELECTOR);
    }
    return (box && box.id) || el.id || 'unknown';
  }

  function params(el) {
    return { slot: label(el), network: network(el), iframe: el.id || '' };
  }

  // Viewable impressions
  var io = null;
  var timers = new WeakMap();
  var watched = new WeakSet();

  if ('IntersectionObserver' in w) {
    io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        var el = e.target;
        if (e.isIntersecting && e.intersectionRatio >= VIEW_RATIO) {
          if (!timers.has(el)) {
            timers.set(el, setTimeout(function () {
              timers.delete(el);
              if (d.visibilityState !== 'visible') return;
              track(C.view, params(el));
              if (!timer) timer = setTimeout(flush, VIEW_BATCH_MS);
              io.unobserve(el);                    // count once per ad
            }, VIEW_MS));
          }
        } else if (timers.has(el)) {
          clearTimeout(timers.get(el));            // scrolled away too soon
          timers.delete(el);
        }
      });
    }, { threshold: [0, VIEW_RATIO] });
  }

  function watch(rootEl) {
    if (!io || !rootEl.querySelectorAll) return;
    var list = rootEl.matches && rootEl.matches(AD_SELECTOR) ? [rootEl] : [];
    list = list.concat([].slice.call(rootEl.querySelectorAll(AD_SELECTOR)));
    list.forEach(function (el) {
      if (!watched.has(el)) {
        watched.add(el);
        io.observe(el);
        log('watching', params(el));
      }
    });
  }

  // Clicks: the page loses focus to an ad iframe
  var clicked = new WeakSet();

  function checkClick(how) {
    var el = d.activeElement;
    if (!isAd(el)) return;                         // tab switch, other iframe, etc.
    if (!clicked.has(el)) {                        // count once per ad
      clicked.add(el);
      track(C.click, merge(params(el), { method: how }));
      flush();
    }
    el.blur();                                     // release focus so a click
    w.focus();                                     // on another ad is caught
  }

  function boot() {
    pageView();

    // Ads are injected after page load (and refreshed), so keep watching for new iframes
    new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        m.addedNodes.forEach(function (n) { if (n.nodeType === 1) watch(n); });
      });
    }).observe(d.documentElement, { childList: true, subtree: true });

    if (d.readyState === 'loading') {
      d.addEventListener('DOMContentLoaded', function () { watch(d); });
    } else {
      watch(d);
    }

    w.addEventListener('blur', function () {
      setTimeout(function () { checkClick('blur'); }, 0);
    });
    // Fallback: some browsers/ads don't fire a clean blur event
    setInterval(function () {
      if (d.visibilityState === 'visible') checkClick('poll');
    }, 500);

    // Leaving the page: nothing may stay behind
    function leave() { startPixel(); flush(); }
    w.addEventListener('pagehide', leave);
    d.addEventListener('visibilitychange', function () { if (d.visibilityState === 'hidden') leave(); });
  }

  // A prerendered page only counts when the visitor actually opens it
  if (d.prerendering) d.addEventListener('prerenderingchange', boot, { once: true });
  else boot();
})(window, document);
