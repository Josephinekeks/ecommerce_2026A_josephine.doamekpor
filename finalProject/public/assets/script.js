/* script.js: the small amount of JavaScript the site needs. No libraries.
   1. header menu and dropdown   2. scroll-reveal animation   3. share button on product pages */
(function () {
  'use strict';                                              // strict mode makes JavaScript report mistakes instead of ignoring them
  document.documentElement.classList.add('js');              // I tell the CSS that JavaScript is running; without it the content simply stays visible

  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches; // did the visitor ask for less motion?

  /* ---------- 1. Header: mobile menu button and dropdowns ---------- */
  function initHeader() {
    var navButton = document.querySelector('[data-nav-toggle]');   // the menu button (small screens)
    var nav = document.getElementById('site-nav');                 // the menu it opens
    var menus = [].slice.call(document.querySelectorAll('[data-menu]')); // every dropdown (here: Categories)

    // I open or close an element and keep aria-expanded in step, so screen readers know the state
    function setOpen(element, button, open) {
      element.classList.toggle('is-open', open);
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    // I close every dropdown except the one I name
    function closeMenus(except) {
      menus.forEach(function (menu) {
        if (menu !== except) { setOpen(menu, menu.querySelector('.menu-btn'), false); }
      });
    }

    if (navButton && nav) {                                        // menu button toggles the whole menu
      navButton.addEventListener('click', function () {
        setOpen(nav, navButton, !nav.classList.contains('is-open'));
      });
    }
    menus.forEach(function (menu) {                                // each dropdown button toggles its own list
      var button = menu.querySelector('.menu-btn');
      button.addEventListener('click', function () {
        var open = !menu.classList.contains('is-open');
        closeMenus(menu);                                          // only one dropdown open at a time
        setOpen(menu, button, open);
      });
    });
    document.addEventListener('click', function (event) {          // clicking anywhere else closes the dropdown
      if (!event.target.closest('[data-menu]')) { closeMenus(null); }
    });
    document.addEventListener('keydown', function (event) {        // Escape closes dropdowns and the mobile menu
      if (event.key !== 'Escape') { return; }
      closeMenus(null);
      if (nav && navButton && nav.classList.contains('is-open')) { setOpen(nav, navButton, false); }
    });
  }

  /* ---------- 2. Scroll reveal: elements marked data-reveal fade in when they scroll into view ---------- */
  function initReveal() {
    var elements = [].slice.call(document.querySelectorAll('[data-reveal]'));
    if (!elements.length) { return; }                              // nothing to animate on this page
    if (reduceMotion || !('IntersectionObserver' in window)) {     // no animation for reduced motion or old browsers
      elements.forEach(function (el) { el.classList.add('is-visible'); });
      return;
    }
    [].forEach.call(document.querySelectorAll('[data-reveal-group]'), function (group) { // items in one row get a small delay each
      [].forEach.call(group.querySelectorAll('[data-reveal]'), function (el, i) {
        el.style.setProperty('--i', String(i % 4));                // the CSS multiplies --i by 80ms
      });
    });
    var observer = new IntersectionObserver(function (entries) {   // the browser tells me when an element enters the screen
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');                // the CSS then fades it in
          observer.unobserve(entry.target);                        // each element animates only once
        }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.12 });        // trigger when 12% is visible, a little above the bottom edge
    elements.forEach(function (el) { observer.observe(el); });
  }

  /* ---------- 3. Share button on product pages ---------- */
  function initShare() {
    [].forEach.call(document.querySelectorAll('[data-share]'), function (button) {
      button.addEventListener('click', function () {
        var url = button.getAttribute('data-url');                 // the product link
        var title = button.getAttribute('data-title');             // the product name
        var status = document.querySelector('[data-share-status]'); // where I show "Link copied."
        function say(message) { if (status) { status.textContent = message; } }

        if (navigator.share) {                                     // phones: open the share sheet (Snapchat, WhatsApp, and so on)
          navigator.share({ title: title, url: url }).catch(function () {}); // ignore it if the visitor cancels
        } else if (navigator.clipboard && navigator.clipboard.writeText) { // computers: copy the link
          navigator.clipboard.writeText(url).then(function () { say('Link copied.'); }, function () { say('Copy this link: ' + url); });
        } else {
          say('Copy this link: ' + url);                           // last resort: show the link to copy by hand
        }
      });
    });
  }

  /* ---------- 4. Checkout: toggle delivery address fields when pickup is chosen ---------- */
  function initCheckout() {
    var form = document.querySelector('[data-checkout-form]');
    if (!form) { return; }
    var box = form.querySelector('[data-delivery-fields]');
    if (!box) { return; }
    var requiredInputs = [].slice.call(box.querySelectorAll('#f-region, #f-city, #f-address_line'));
    function sync() {
      var selected = form.querySelector('input[name="fulfilment_method"]:checked');
      var isDelivery = !selected || selected.value === 'delivery';
      box.hidden = !isDelivery;
      requiredInputs.forEach(function (el) { el.required = isDelivery; });
    }
    [].forEach.call(form.querySelectorAll('input[name="fulfilment_method"]'), function (radio) {
      radio.addEventListener('change', sync);
    });
    sync();
  }

  function init() { initHeader(); initReveal(); initShare(); initCheckout(); }
  if (document.readyState === 'loading') {                         // run once the page is ready
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
