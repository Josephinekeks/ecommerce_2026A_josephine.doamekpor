/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Front controller and route map, styling and small client-side scripts.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Look and feel choices (colours, branding), testing on different screen sizes.
 */

/* script.js: the small amount of JavaScript the site needs. No libraries.
   1. header menu and dropdown   2. scroll-reveal animation   3. share button on product pages
   4. checkout delivery fields   5. bag quantity check   6. password rules check   7. trim spaces in every form
   8. skin quiz: one question at a time
   The server checks everything again; these checks only give a faster, clearer message. */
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

  /* ---------- 5. Bag quantities: trim spaces, whole numbers only, never more than can be sold ---------- */
  function initQuantities() {
    [].forEach.call(document.querySelectorAll('.qty-form'), function (form) {
      var input = form.querySelector('input[name="qty"]');
      if (!input) { return; }
      form.noValidate = true;                                      // I show my own clear message instead of the browser's
      var message = document.createElement('p');                   // where the problem is explained, read out by screen readers
      message.className = 'error qty-error';
      message.setAttribute('role', 'alert');
      message.hidden = true;
      form.appendChild(message);

      form.addEventListener('submit', function (event) {
        var value = input.value.trim();                            // " 3 " becomes "3"
        input.value = value;
        var max = parseInt(input.getAttribute('data-max'), 10) || 1;
        var problem = '';
        if (value === '') {
          problem = 'Enter a quantity. Spaces alone are not a number.';
        } else if (!/^[1-9][0-9]*$/.test(value)) {
          problem = 'Enter a whole number, like 1 or 2.';
        } else if (parseInt(value, 10) > max) {
          problem = 'Only ' + max + ' can be added.';
        }
        message.textContent = problem;
        message.hidden = problem === '';
        input.setAttribute('aria-invalid', problem ? 'true' : 'false');
        if (problem) {
          event.preventDefault();                                  // the form is not sent until the number is fixed
          input.focus();
        }
      });
    });
  }

  /* ---------- 6. New passwords: the same rules as Validator::password() on the server ---------- */
  function passwordProblem(value) {
    var length = Array.from(value).length;                         // counts letters like é once, as the server does
    if (value.trim() === '') { return 'Enter a password. Spaces alone are not a password.'; }
    if (value !== value.trim()) { return 'Do not start or end the password with a space.'; }
    if (length < 12) { return 'Use at least 12 characters.'; }
    if (length > 64) { return 'Use 64 characters or fewer.'; }
    if (!/[a-z]/.test(value) || !/[A-Z]/.test(value) || !/[0-9]/.test(value) || !/[^A-Za-z0-9]/.test(value)) {
      return 'Use an uppercase letter, a lowercase letter, a number and a symbol.';
    }
    return '';
  }

  function initPasswords() {
    [].forEach.call(document.querySelectorAll('input[data-password-rules]'), function (input) {
      var confirm = input.form ? input.form.querySelector('input[name="' + input.name + '_confirm"]') : null;
      function check() {
        input.setCustomValidity(input.value === '' ? '' : passwordProblem(input.value)); // empty is left to "required"
        if (confirm) {
          confirm.setCustomValidity(confirm.value !== '' && confirm.value !== input.value ? 'The two passwords do not match.' : '');
        }
      }
      input.addEventListener('input', check);
      if (confirm) { confirm.addEventListener('input', check); }
    });
  }

  /* ---------- 7. Every form: remove spaces at the start and end before sending ----------
     A field that only had spaces becomes empty, so "required" catches it here, with the same rule as the server. */
  function initTrim() {
    [].forEach.call(document.querySelectorAll('form'), function (form) {
      if (form.classList.contains('qty-form')) { return; }       // quantity forms have their own check (section 5)
      form.addEventListener('submit', function (event) {
        var fields = form.querySelectorAll('input[type="text"], input[type="email"], input[type="tel"], input[type="search"], input:not([type]), textarea');
        [].forEach.call(fields, function (field) {
          var trimmed = field.value.replace(/\s+/g, ' ').trim(); // repeated spaces become one, as Validator::cleanText() does
          if (trimmed !== field.value) { field.value = trimmed; }
        });
        if (!form.noValidate && !form.checkValidity()) {
          event.preventDefault();                                  // stop, and show which field is now empty
          form.reportValidity();
        }
      });
    });
  }

  /* ---------- 8. Skin quiz: one question at a time ----------
     Without JavaScript all questions show at once. With it, I hide all but one, show a progress bar,
     and only let the customer continue when the question is answered properly. The server checks the answers again. */
  function initQuiz() {
    var form = document.querySelector('form[data-quiz]');
    if (!form) { return; }                                         // not the quiz page, or the result is already shown
    var steps = [].slice.call(form.querySelectorAll('[data-quiz-step]'));
    var back = form.querySelector('[data-quiz-back]');
    var next = form.querySelector('[data-quiz-next]');
    var submit = form.querySelector('[data-quiz-submit]');
    var bar = form.querySelector('[data-quiz-bar]');
    var now = form.querySelector('[data-quiz-now]');
    var error = form.querySelector('[data-quiz-error]');
    var current = 0;

    function showError(message) {
      error.textContent = message;
      error.hidden = message === '';
    }
    // I check the question on screen. Returns an error message, or '' when it is fine.
    function problem(step) {
      var required = step.getAttribute('data-quiz-required');      // a question that must be answered
      if (required && !step.querySelector('input[name="' + required + '"]:checked')) {
        return 'Please choose one answer to continue.';
      }
      var max = parseInt(step.getAttribute('data-quiz-max') || '0', 10); // a question with a limit on ticks
      if (max && step.querySelectorAll('input:checked').length > max) {
        return 'Please choose no more than ' + max + '.';
      }
      return '';
    }
    function show(index) {
      current = index;
      steps.forEach(function (step, i) { step.hidden = i !== index; }); // only the current question is visible
      back.hidden = index === 0;
      next.hidden = index === steps.length - 1;                    // the last question shows "Show my routine" instead
      submit.hidden = index !== steps.length - 1;
      bar.value = index + 1;
      bar.textContent = 'Question ' + (index + 1) + ' of ' + steps.length;
      now.textContent = String(index + 1);
      showError('');
    }

    form.querySelector('[data-quiz-progress]').hidden = false;
    next.addEventListener('click', function () {
      var message = problem(steps[current]);
      if (message) { showError(message); return; }
      show(current + 1);
      steps[current].querySelector('legend').focus();              // keyboard and screen reader users start at the new question
    });
    back.addEventListener('click', function () { show(current - 1); });
    form.addEventListener('submit', function (event) {             // last check before sending, in case of a skipped step
      for (var i = 0; i < steps.length; i++) {
        var message = problem(steps[i]);
        if (message) { event.preventDefault(); show(i); showError(message); return; }
      }
    });
    form.addEventListener('change', function () { showError(''); }); // the message goes once they pick something
    steps.forEach(function (step) { step.querySelector('legend').setAttribute('tabindex', '-1'); }); // lets focus() land on the question
    show(0);
  }

  function init() { initHeader(); initReveal(); initShare(); initCheckout(); initQuantities(); initPasswords(); initTrim(); initQuiz(); }
  if (document.readyState === 'loading') {                         // run once the page is ready
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
