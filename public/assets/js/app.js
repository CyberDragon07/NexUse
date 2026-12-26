/* ==========================================================================
   NexUse — application script

   Vanilla JavaScript, no libraries, per the project proposal.
   Progressive enhancement only: every feature below still works server-side
   with JavaScript disabled.
   ========================================================================== */

(function () {
  'use strict';

  /* The path the site is served from ('' at the root, '/nexuse' under XAMPP),
     for the few requests scripts make themselves. */
  var BASE = document.documentElement.getAttribute('data-base') || '';

  /* Tells the stylesheet that JavaScript is running — see the dialogs. */
  document.documentElement.classList.add('js');

  /* ----------------------------------------------- dropdown menus ------- */
  /* Used by the account menu. */
  function initDropdowns() {
    var toggles = document.querySelectorAll('[data-dropdown]');

    toggles.forEach(function (toggle) {
      var menu = document.getElementById(toggle.getAttribute('data-dropdown'));
      if (!menu) return;

      toggle.setAttribute('aria-expanded', 'false');

      toggle.addEventListener('click', function (event) {
        event.stopPropagation();
        var isOpen = menu.classList.contains('open');

        closeAllMenus();

        if (!isOpen) {
          menu.classList.add('open');
          toggle.setAttribute('aria-expanded', 'true');
        }
      });

      menu.addEventListener('click', function (event) {
        event.stopPropagation();
      });
    });

    document.addEventListener('click', closeAllMenus);

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeAllMenus();
    });
  }

  function closeAllMenus() {
    document.querySelectorAll('.menu.open').forEach(function (menu) {
      menu.classList.remove('open');
    });
    document.querySelectorAll('[data-dropdown]').forEach(function (toggle) {
      toggle.setAttribute('aria-expanded', 'false');
    });
  }

  /* ------------------------------------------------ mobile navigation --- */
  function initNavToggle() {
    var toggle = document.querySelector('.nav-toggle');
    var nav = document.querySelector('.main-nav');
    if (!toggle || !nav) return;

    toggle.addEventListener('click', function (event) {
      event.stopPropagation();
      nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', nav.classList.contains('open') ? 'true' : 'false');
    });
  }

  /* -------------------------------------------- destructive confirms ---- */
  /* Any form or link with data-confirm asks before proceeding. */
  function initConfirms() {
    var modal = document.getElementById('confirm');

    /* No dialog on the page — fall back to the browser's own box rather than
       letting a delete go through unquestioned. */
    if (!modal) {
      document.querySelectorAll('[data-confirm]').forEach(function (element) {
        element.addEventListener('submit', nativeConfirm);

        if (element.tagName === 'A' || element.tagName === 'BUTTON') {
          element.addEventListener('click', nativeConfirm);
        }
      });

      return;
    }

    var question = modal.querySelector('[data-confirm-question]');
    var go       = modal.querySelector('[data-confirm-go]');
    var dismiss  = modal.querySelector('.confirm-actions [data-modal-close]');
    var dismissDefault = dismiss ? dismiss.textContent : '';
    var title    = modal.querySelector('#confirm-title');
    var titleDefault = title ? title.textContent : '';
    var pending  = null;      /* what asked, waiting on the answer */

    function ask(event) {
      var element = event.currentTarget;

      /* A button that was just confirmed clicks itself again: let it through. */
      if (element.nexuseConfirmed) {
        element.nexuseConfirmed = false;
        return;
      }

      /* A form with an empty required field: let the browser say so first,
         rather than ask about something that cannot be sent yet. */
      if (element.tagName === 'BUTTON' && element.form && !element.form.checkValidity()) {
        return;
      }

      event.preventDefault();
      pending = element;

      question.textContent = element.getAttribute('data-confirm');

      /* "Cancel" beside "Cancel my request" would be ambiguous, so the
         control can name the way back out: "Keep my request". */
      if (dismiss) {
        dismiss.textContent = element.getAttribute('data-confirm-dismiss') || dismissDefault;
      }
      if (title) {
        title.textContent = element.getAttribute('data-confirm-title') || titleDefault;
      }

      /* The button says what it will do — "Withdraw", "Delete" — taken from
         the control that was clicked, so the dialog never asks a vague
         question and answers it with a vague word. */
      var label = element.getAttribute('data-confirm-label');

      if (!label && element.tagName === 'FORM') {
        var submit = element.querySelector('button[type="submit"], button:not([type])');
        label = submit ? submit.textContent.trim() : '';
      }
      if (!label && (element.tagName === 'A' || element.tagName === 'BUTTON')) {
        label = element.textContent.trim();
      }

      go.textContent = label || 'Yes, continue';

      modal.nexuseOpen(element);
    }

    go.addEventListener('click', function () {
      var element = pending;

      pending = null;
      modal.nexuseClose();

      if (!element) return;

      if (element.tagName === 'FORM') {
        /* submit() skips this handler, which is what we want — the question
           has already been answered. */
        element.submit();
      } else if (element.tagName === 'BUTTON') {
        /* Click it for real, so the form is sent with this button's own
           name and value (decision=reject, say). */
        element.nexuseConfirmed = true;
        element.click();
      } else {
        window.location.href = element.getAttribute('href');
      }
    });

    modal.addEventListener('nexuse:closed', function () { pending = null; });

    document.querySelectorAll('[data-confirm]').forEach(function (element) {
      element.addEventListener('submit', ask);

      if (element.tagName === 'A' || element.tagName === 'BUTTON') {
        element.addEventListener('click', ask);
      }
    });
  }

  function nativeConfirm(event) {
    if (!window.confirm(event.currentTarget.getAttribute('data-confirm'))) {
      event.preventDefault();
    }
  }

  /* ---------------------------------------------- image preview --------- */
  /* Shows chosen images before the form is submitted. */
  function initImagePreview() {
    var input = document.querySelector('[data-preview-input]');
    var target = document.getElementById('image-preview');
    if (!input || !target) return;

    input.addEventListener('change', function () {
      target.innerHTML = '';

      Array.prototype.slice.call(input.files, 0, 5).forEach(function (file) {
        if (!file.type.startsWith('image/')) return;

        var img = document.createElement('img');
        img.src = URL.createObjectURL(file);
        img.alt = file.name;
        img.style.width = '84px';
        img.style.height = '64px';
        img.style.objectFit = 'cover';
        img.style.borderRadius = '5px';
        img.style.border = '1px solid var(--border)';
        img.onload = function () { URL.revokeObjectURL(img.src); };

        target.appendChild(img);
      });
    });
  }

  /* ------------------------------------------- listing form checks ----- */
  /* The same rules the server applies, run before the upload starts, so a
     member is not made to wait for five photos to send only to be told the
     defects box was empty. The server still checks everything: this is a
     convenience, not the guard. */
  function initListingFormChecks() {
    var form = document.querySelector('[data-listing-form]');
    if (!form) return;

    var box = form.querySelector('[data-form-problems]');

    function val(name) {
      var field = form.elements[name];
      return field ? String(field.value || '').trim() : '';
    }

    form.addEventListener('submit', function (event) {
      /* Remove-photo, make-main and remove-proof buttons skip the checks. */
      var submitter = event.submitter;
      if (submitter && submitter.hasAttribute('formnovalidate')) return;

      var problems = [];
      var existing = parseInt(form.getAttribute('data-existing-images') || '0', 10);
      var input = form.querySelector('input[name="images[]"]');
      var chosen = input && input.files ? input.files.length : 0;
      var condition = val('item_condition');
      var defects = val('defects');
      var saysNone = /^\s*(none|no|nil|n\/a|na|nothing|no defects?|no faults?|none that i know of)\s*[.!]?\s*$/i;

      if (val('title') === '') problems.push('Give the item a title.');
      if (val('description').length < 20) problems.push('Describe the item in at least 20 characters.');
      if (existing + chosen < 1) problems.push('Add at least one photo of the item.');
      if (defects === '') {
        problems.push('Describe any defects, or write "None that I know of".');
      } else if ((condition === 'fair' || condition === 'poor') && (defects.length < 10 || saysNone.test(defects))) {
        problems.push('You graded it ' + condition + ', so say what the faults are.');
      }
      if (val('item_age') === '') problems.push('Say roughly how old the item is.');
      if (val('usage_level') === '') {
        problems.push('Say how much the item has been used.');
      } else if (condition === 'new' && val('usage_level') !== 'unused') {
        problems.push('A New item has never been used. Choose "Never used", or grade it Like new.');
      }

      if (problems.length === 0) {
        if (box) box.hidden = true;
        return;
      }

      event.preventDefault();

      if (box) {
        box.innerHTML = '';
        box.className = 'alert alert-error';
        var list = document.createElement('ul');
        list.style.margin = '0';
        problems.forEach(function (text) {
          var item = document.createElement('li');
          item.textContent = text;
          list.appendChild(item);
        });
        var lead = document.createElement('strong');
        lead.textContent = 'Not published yet. Please fix:';
        box.appendChild(lead);
        box.appendChild(list);
        box.hidden = false;
        box.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  }

  /* ------------------------------------------- availability calendar -- */
  /* Draws a month at a time from the listing's periods and bookings, lets a
     member click a start and an end day, and asks the server whether those
     dates are free — the same check the request is validated with — so the
     answer while choosing is the answer on sending. */
  function initAvailabilityCalendar() {
    var box = document.querySelector('[data-calendar]');
    var dataEl = document.querySelector('[data-calendar-data]');
    if (!box || !dataEl) return;

    var data;
    try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }

    var form = document.querySelector('[data-request-dates]');
    var startIn = form ? form.querySelector('[data-cal-start]') : null;
    var endIn = form ? form.querySelector('[data-cal-end]') : null;
    var result = form ? form.querySelector('[data-cal-result]') : null;
    var submit = form ? form.querySelector('[data-request-submit]') : null;

    var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July',
                  'August', 'September', 'October', 'November', 'December'];

    function iso(d) {
      var m = d.getMonth() + 1, day = d.getDate();
      return d.getFullYear() + '-' + (m < 10 ? '0' : '') + m + '-' + (day < 10 ? '0' : '') + day;
    }
    function inRange(day, ranges) {
      for (var i = 0; i < ranges.length; i++) {
        if (day >= ranges[i].start && day <= ranges[i].end) return true;
      }
      return false;
    }
    function stateOf(day) {
      if (day < data.today) return 'past';
      if (inRange(day, data.booked)) return 'booked';
      if (data.periods.length && !inRange(day, data.periods)) return 'off';
      return 'free';
    }

    /* Open on the month of the first offered day, or this month. */
    var first = data.periods.length && data.periods[0].start > data.today ? data.periods[0].start : data.today;
    var view = new Date(first + 'T00:00:00');
    view.setDate(1);

    function draw() {
      var y = view.getFullYear(), m = view.getMonth();
      var start = startIn ? startIn.value : '';
      var end = endIn ? endIn.value : '';
      var html = '<div class="cal-head">' +
        '<button type="button" class="btn btn-ghost btn-sm" data-cal-prev aria-label="Previous month">‹</button>' +
        '<strong>' + MONTHS[m] + ' ' + y + '</strong>' +
        '<button type="button" class="btn btn-ghost btn-sm" data-cal-next aria-label="Next month">›</button></div>' +
        '<div class="cal-grid">';
      ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'].forEach(function (d) { html += '<span class="cal-dow">' + d + '</span>'; });

      var lead = (new Date(y, m, 1).getDay() + 6) % 7;
      for (var i = 0; i < lead; i++) html += '<span></span>';

      var days = new Date(y, m + 1, 0).getDate();
      for (var d = 1; d <= days; d++) {
        var day = iso(new Date(y, m, d));
        var st = stateOf(day);
        var picked = start && day >= start && day <= (end || start);
        html += '<button type="button" class="cal-day cal-' + st + (picked ? ' cal-pick' : '') + '"' +
          (st === 'free' && form ? '' : ' disabled') + ' data-day="' + day + '" title="' +
          ({ free: 'Available', booked: 'Booked', off: 'Not offered', past: 'Past' })[st] + '">' + d + '</button>';
      }
      box.innerHTML = html + '</div>';
    }

    box.addEventListener('click', function (event) {
      var t = event.target;
      if (t.hasAttribute('data-cal-prev')) { view.setMonth(view.getMonth() - 1); draw(); return; }
      if (t.hasAttribute('data-cal-next')) { view.setMonth(view.getMonth() + 1); draw(); return; }
      var day = t.getAttribute('data-day');
      if (!day || !startIn || !endIn) return;

      /* First click picks the start; the second the end. A click before the
         start begins again. */
      if (!startIn.value || endIn.value || day < startIn.value) {
        startIn.value = day;
        endIn.value = '';
      } else {
        endIn.value = day;
      }
      endIn.min = startIn.value;
      draw();
      check();
      /* Setting .value fires no change event: tell the rental total. */
      form.dispatchEvent(new CustomEvent('nexuse:dates'));
    });

    var timer = null;
    function check() {
      if (!form || !result) return;
      if (!startIn.value || !endIn.value) {
        result.className = 'small cal-result';
        result.textContent = startIn.value ? 'Now pick the return date.' : 'Pick dates here or on the calendar to check they are free.';
        if (submit) submit.disabled = false;
        return;
      }
      clearTimeout(timer);
      timer = setTimeout(function () {
        var url = form.getAttribute('data-check-url') + '?start=' + encodeURIComponent(startIn.value) +
                  '&end=' + encodeURIComponent(endIn.value);
        fetch(url, { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            if (json.calendar) { data = json.calendar; draw(); }
            result.className = 'small cal-result ' + (json.ok ? 'is-ok' : 'is-bad');
            result.textContent = (json.ok ? '✓ ' : '✗ ') + json.reason;
            if (submit) submit.disabled = !json.ok;
          })
          .catch(function () { if (submit) submit.disabled = false; });
      }, 200);
    }

    if (startIn && endIn) {
      startIn.addEventListener('change', function () { endIn.min = startIn.value; draw(); check(); });
      endIn.addEventListener('change', function () { draw(); check(); });
    }

    draw();
    if (startIn && startIn.value && endIn.value) check();
  }

  /* ------------------------------------------------ search suggestions -- */
  /* A dropdown under every search box marked data-suggest: your recent
     searches, matching categories and matching listing titles. Arrow keys move
     through it, Enter opens one, Escape closes it. Without JavaScript the box
     is an ordinary search field. */
  function initSearchSuggest() {
    document.querySelectorAll('[data-suggest]').forEach(function (input) {
      var list = document.createElement('ul');
      list.className = 'suggest-list';
      list.setAttribute('role', 'listbox');
      list.hidden = true;
      input.parentNode.classList.add('suggest-host');
      input.parentNode.appendChild(list);
      input.setAttribute('aria-autocomplete', 'list');

      var items = [], active = -1, timer = null, seq = 0;
      var KIND = { recent: 'Recent', category: 'Category', listing: '' };

      function close() { list.hidden = true; active = -1; }

      function render() {
        list.innerHTML = '';
        if (!items.length) { close(); return; }
        items.forEach(function (item, i) {
          var li = document.createElement('li');
          li.setAttribute('role', 'option');
          li.className = 'suggest-' + item.kind + (i === active ? ' is-active' : '');
          var a = document.createElement('a');
          a.href = item.url;
          a.textContent = item.label;
          li.appendChild(a);
          if (KIND[item.kind]) {
            var tag = document.createElement('span');
            tag.className = 'suggest-kind';
            tag.textContent = KIND[item.kind];
            li.appendChild(tag);
          }
          list.appendChild(li);
        });
        list.hidden = false;
      }

      function load() {
        var mine = ++seq;
        fetch(BASE + '/search/suggest?q=' + encodeURIComponent(input.value.trim()), { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            if (mine !== seq) return;            /* an older answer arriving late */
            items = json.suggestions || [];
            active = -1;
            render();
          })
          .catch(close);
      }

      input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 180); });
      input.addEventListener('focus', function () { if (!input.value.trim()) load(); });
      input.addEventListener('keydown', function (event) {
        if (list.hidden) return;
        if (event.key === 'ArrowDown') { active = Math.min(items.length - 1, active + 1); render(); event.preventDefault(); }
        else if (event.key === 'ArrowUp') { active = Math.max(-1, active - 1); render(); event.preventDefault(); }
        else if (event.key === 'Escape') { close(); }
        else if (event.key === 'Enter' && active >= 0) { event.preventDefault(); window.location.href = items[active].url; }
      });
      document.addEventListener('click', function (event) { if (!input.parentNode.contains(event.target)) close(); });
    });
  }

  /* ------------------------------------------------- category guessing -- */
  /* While a member writes a new listing's title, suggest its category. The
     guess only fills an empty choice — it never overrides one they made. */
  function initCategoryGuess() {
    var select = document.querySelector('[data-category-guess]');
    if (!select) return;
    var form = select.form;
    var title = form.elements.title, desc = form.elements.description;
    var hint = form.querySelector('[data-category-hint]');
    var chosenByHand = select.value !== '', filledByGuess = false, timer = null;

    select.addEventListener('change', function () { chosenByHand = select.value !== ''; filledByGuess = false; if (hint) hint.hidden = true; });

    function guess() {
      if (chosenByHand || !title || title.value.trim().length < 3) return;
      var url = select.getAttribute('data-guess-url') + '?title=' + encodeURIComponent(title.value) +
                '&description=' + encodeURIComponent(desc ? desc.value.slice(0, 500) : '');
      fetch(url, { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          if (chosenByHand || !json.guess) return;
          select.value = String(json.guess.category_id);
          filledByGuess = true;
          if (hint) {
            hint.hidden = false;
            hint.textContent = 'Suggested from your title: ' + json.guess.name + '. Change it if it is wrong.';
          }
        })
        .catch(function () {});
    }

    [title, desc].forEach(function (field) {
      if (field) field.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(guess, 450); });
    });
  }

  /* ------------------------------------------------- password reveal ---- */
  /* Every password box gets a Show/Hide button. Built in JavaScript on purpose:
     if scripting is off there is no dead control left sitting in the form. */
  /* An open eye while the password is hidden, a crossed-out one while it shows.
     The button carries an aria-label, so the icon is decoration to a reader. */
  var EYE = '<svg viewBox="0 0 16 16" aria-hidden="true" fill="none" stroke="currentColor"' +
            ' stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' +
            '<path d="M1.5 8S3.9 3.6 8 3.6 14.5 8 14.5 8 12.1 12.4 8 12.4 1.5 8 1.5 8z"/>' +
            '<circle cx="8" cy="8" r="2.1"/></svg>';

  var EYE_OFF = '<svg viewBox="0 0 16 16" aria-hidden="true" fill="none" stroke="currentColor"' +
                ' stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' +
                '<path d="M6.3 3.9A6.7 6.7 0 0 1 8 3.6C12.1 3.6 14.5 8 14.5 8a12 12 0 0 1-2.2 2.7"/>' +
                '<path d="M4.2 4.9A12 12 0 0 0 1.5 8S3.9 12.4 8 12.4c1 0 1.9-.2 2.6-.6"/>' +
                '<path d="M2.6 2.6l10.8 10.8"/></svg>';

  function initPasswordToggles() {
    document.querySelectorAll('input[type="password"]').forEach(function (input) {
      if (input.closest('.password-field')) return;      /* already wrapped */

      var wrap = document.createElement('span');
      wrap.className = 'password-field';
      input.parentNode.insertBefore(wrap, input);
      wrap.appendChild(input);

      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'password-toggle';
      button.innerHTML = EYE;
      button.setAttribute('aria-pressed', 'false');
      button.setAttribute('aria-label', 'Show password');
      /* Tabbing through a form should reach the next field, not this button. */
      button.tabIndex = -1;

      button.addEventListener('click', function () {
        var hidden = input.type === 'password';

        input.type = hidden ? 'text' : 'password';
        button.innerHTML = hidden ? EYE_OFF : EYE;
        button.setAttribute('aria-pressed', hidden ? 'true' : 'false');
        button.setAttribute('aria-label', (hidden ? 'Hide' : 'Show') + ' password');

        /* Keep the caret where the user left it. */
        input.focus();
        var end = input.value.length;
        try { input.setSelectionRange(end, end); } catch (error) { /* type=text only */ }
      });

      wrap.appendChild(button);
    });
  }

  /* -------------------------------------------- profile picture preview - */
  /* Shows the chosen picture in the avatar circle before the form is saved. */
  function initAvatarPreview() {
    var input = document.querySelector('[data-avatar-input]');
    if (!input) return;

    var circle = input.closest('.avatar-edit');
    circle = circle ? circle.querySelector('.avatar') : null;
    if (!circle) return;

    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file || !file.type.startsWith('image/')) return;

      var img = document.createElement('img');
      img.src = URL.createObjectURL(file);
      img.alt = 'Your new profile picture';
      img.onload = function () { URL.revokeObjectURL(img.src); };

      circle.textContent = '';
      circle.classList.add('avatar-photo');
      circle.appendChild(img);

      /* Choosing a new picture contradicts asking to remove the old one. */
      var remove = document.querySelector('input[name="remove_avatar"]');
      if (remove) remove.checked = false;
    });
  }

  /* ----------------------------------------------------------- dialogs -- */
  /* The donation dialog and the notifications dialog. Each already opens
     without JavaScript, through a link to its #id and CSS :target. This
     upgrades them: Escape closes, focus stays inside while open and goes back
     to the button afterwards, the page behind stops scrolling, and the address
     bar is left clean. A button names its dialog with data-modal-open="id". */
  function initModals() {
    document.querySelectorAll('.modal[id]').forEach(initModal);
  }

  function initModal(modal) {
    var id = modal.id;
    var panel = modal.querySelector('.modal-panel');
    var lastTrigger = null;

    function focusables() {
      return Array.prototype.filter.call(
        panel.querySelectorAll('a[href], button:not([disabled])'),
        function (element) { return element.offsetParent !== null; }
      );
    }

    function open(trigger) {
      closeAllMenus();
      lastTrigger = trigger || null;
      modal.classList.add('open');
      document.body.classList.add('modal-open');

      /* Deferred a tick, so the browser's own handling of a #id link cannot
         take focus back after this runs. */
      setTimeout(function () {
        var closeLink = modal.querySelector('.modal-close');
        if (closeLink) closeLink.focus();
      }, 0);
    }

    function close() {
      modal.classList.remove('open');
      document.body.classList.remove('modal-open');

      if (window.location.hash === '#' + id) {
        history.replaceState(null, '', window.location.pathname + window.location.search);
      }
      if (lastTrigger) lastTrigger.focus();

      modal.dispatchEvent(new CustomEvent('nexuse:closed'));
    }

    /* Other features open this one themselves — the confirmation dialog is
       driven by whatever was clicked rather than by a link to #id. */
    modal.nexuseOpen  = open;
    modal.nexuseClose = close;

    document.querySelectorAll('[data-modal-open="' + id + '"]').forEach(function (trigger) {
      trigger.addEventListener('click', function (event) {
        event.preventDefault();
        open(trigger);
      });
    });

    modal.querySelectorAll('[data-modal-close]').forEach(function (element) {
      element.addEventListener('click', function (event) {
        event.preventDefault();
        close();
      });
    });

    modal.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        event.preventDefault();
        close();
        return;
      }
      if (event.key !== 'Tab') return;

      /* Keep Tab cycling inside the dialog rather than wandering off behind it. */
      var items = focusables();
      if (!items.length) return;

      var first = items[0];
      var last = items[items.length - 1];

      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    });

    /* Arriving on a link that ends in #id opens it the upgraded way. */
    if (window.location.hash === '#' + id) open(null);
  }

  /* ------------------------------------------------ category dialogs -- */
  /* Admin › Categories. Rename fills one shared dialog from the JSON the page
     carries, so no reload; both dialogs preview the slug and say at once when
     a name is already taken — the same rules the server applies. */
  function initCategoryDialogs() {
    var dataEl = document.getElementById('category-data');
    var edit   = document.getElementById('category-edit');
    var add    = document.getElementById('category-add');
    if (!dataEl || !edit || !add || !edit.nexuseOpen) return;

    var categories = JSON.parse(dataEl.textContent).categories || {};
    var editingId  = null;

    function slugify(value) {
      return value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    }

    function takenBy(slug, ignoreId) {
      for (var id in categories) {
        if (Object.prototype.hasOwnProperty.call(categories, id)
            && categories[id].slug === slug && Number(id) !== ignoreId) {
          return categories[id];
        }
      }
      return null;
    }

    function focusName(modal) {
      setTimeout(function () {
        var input = modal.querySelector('[data-cat-name]');
        if (input) { input.focus(); input.select(); }
      }, 30);
    }

    /* Checks the name while typing. isEdit: compare with the current name. */
    function wire(modal, isEdit) {
      var input   = modal.querySelector('[data-cat-name]');
      var warning = modal.querySelector('[data-cat-warning]');
      var preview = modal.querySelector('[data-cat-slug-new]');
      var submit  = modal.querySelector('[type="submit"]');

      function check() {
        var name = input.value.trim();
        var slug = slugify(name);
        var message = '';
        var current = isEdit && editingId !== null ? categories[editingId] : null;
        var clash = slug ? takenBy(slug, isEdit ? editingId : -1) : null;

        if (name !== '' && slug === '') {
          message = 'Use at least one letter or number.';
        } else if (clash) {
          message = '“' + clash.name + '” already uses that name.';
        }

        preview.textContent = slug || '—';
        warning.textContent = message;
        warning.hidden = message === '';
        input.classList.toggle('has-error', message !== '');
        submit.disabled = message !== '' || name === '' || (current !== null && name === current.name);
      }

      input.addEventListener('input', check);
      modal.nexuseCheck = check;
      return check;
    }

    var checkAdd  = wire(add, false);
    var checkEdit = wire(edit, true);

    function fill(id) {
      var c = categories[id];
      if (!c) return false;
      editingId = Number(id);

      edit.querySelectorAll('[data-cat]').forEach(function (element) {
        element.textContent = c[element.getAttribute('data-cat')];
      });
      edit.querySelectorAll('[data-cat-href]').forEach(function (element) {
        element.setAttribute('href', c[element.getAttribute('data-cat-href')] || '#');
      });
      edit.querySelectorAll('[data-cat-when-set]').forEach(function (element) {
        element.hidden = !c[element.getAttribute('data-cat-when-set')];
      });
      edit.querySelectorAll('[data-cat-when-empty]').forEach(function (element) {
        element.hidden = !!c[element.getAttribute('data-cat-when-empty')];
      });

      edit.querySelector('[data-cat-form]').setAttribute('action', c.update_url);
      edit.querySelector('[data-cat-name]').value = c.name;
      checkEdit();
      return true;
    }

    document.querySelectorAll('[data-category-edit]').forEach(function (trigger) {
      trigger.addEventListener('click', function (event) {
        if (!fill(trigger.getAttribute('data-category-edit'))) return;
        event.preventDefault();
        edit.nexuseOpen(trigger);
        focusName(edit);
      });
    });

    document.querySelectorAll('[data-modal-open="category-add"]').forEach(function (trigger) {
      trigger.addEventListener('click', function () {
        checkAdd();
        focusName(add);
      });
    });

    /* Back from the server with an error: the dialog opened itself from the
       #hash. Keep the server's message, and put the cursor in the field. */
    var editMatch = /[?&]edit=(\d+)/.exec(window.location.search);
    if (editMatch && categories[editMatch[1]]) {
      editingId = Number(editMatch[1]);
    }
    if (window.location.hash === '#category-edit' && editingId !== null) {
      var serverName = edit.querySelector('[data-cat-name]').value;
      fill(editingId);
      edit.querySelector('[data-cat-name]').value = serverName;
      var serverError = edit.querySelector('[data-cat-warning]').textContent;
      checkEdit();
      if (serverError && edit.querySelector('[data-cat-warning]').hidden) {
        edit.querySelector('[data-cat-warning]').textContent = serverError;
        edit.querySelector('[data-cat-warning]').hidden = false;
      }
      focusName(edit);
    } else if (window.location.hash === '#category-add') {
      var addError = add.querySelector('[data-cat-warning]').textContent;
      checkAdd();
      if (addError && add.querySelector('[data-cat-warning]').hidden) {
        add.querySelector('[data-cat-warning]').textContent = addError;
        add.querySelector('[data-cat-warning]').hidden = false;
        add.querySelector('[type="submit"]').disabled = false;
      }
      focusName(add);
    }

    /* Clear the ?edit= the no-JavaScript route left in the address. */
    edit.addEventListener('nexuse:closed', function () {
      if (/[?&]edit=/.test(window.location.search)) {
        history.replaceState(null, '', window.location.pathname);
      }
    });
  }

  /* ------------------------------------------------ browse filter row -- */
  /* Each filter button on Browse is a <details>, which already opens and
     closes on its own. This adds what a menu is expected to do: only one open
     at a time, a click elsewhere or Escape closes it, the page behind a phone
     bottom sheet stays still, and the address leaves out empty filters. */
  function initShopFilters() {
    var form = document.querySelector('[data-shop-filters]');
    if (!form) return;

    var pills = Array.prototype.slice.call(form.querySelectorAll('details.fpill'));
    var phone = window.matchMedia('(max-width: 720px)');

    function closeAll(except) {
      pills.forEach(function (pill) {
        if (pill !== except) pill.open = false;
      });
    }

    pills.forEach(function (pill) {
      pill.addEventListener('toggle', function () {
        if (pill.open) closeAll(pill);
        var anyOpen = pills.some(function (p) { return p.open; });
        document.body.classList.toggle('modal-open', anyOpen && phone.matches);
      });
    });

    document.addEventListener('click', function (event) {
      if (!event.target.closest('details.fpill')) closeAll(null);
    });

    document.addEventListener('keydown', function (event) {
      if (event.key !== 'Escape') return;
      var open = pills.filter(function (p) { return p.open; })[0];
      if (!open) return;
      open.open = false;
      open.querySelector('summary').focus();
    });

    /* /browse?category=3 rather than /browse?q=&category=3&min_price=&… */
    form.addEventListener('submit', function () {
      /* form.elements, not querySelectorAll: the search box lives outside
         the form element and joins it through form="shop-filters". */
      Array.prototype.forEach.call(form.elements, function (field) {
        if (!field.name) return;
        var empty = field.value === '' && (field.type !== 'radio' || field.checked);
        if (empty) field.disabled = true;
      });
      /* Newest first is the default when nothing is searched for. */
      var sort = form.querySelector('input[name="sort"]:checked');
      var q = form.elements.namedItem('q');
      if (sort && sort.value === 'newest' && q && q.value === '') sort.disabled = true;
    });

    /* Back from the results: the browser may restore this page as it was
       left, with those fields still switched off. */
    window.addEventListener('pageshow', function (event) {
      if (!event.persisted) return;
      Array.prototype.forEach.call(form.elements, function (field) { field.disabled = false; });
      closeAll(null);
    });
  }

  /* A Copy button beside each bank detail in the donation dialog. Built here,
     not in the HTML, so there is no dead button when scripting is off. */
  function initCopyButtons() {
    document.querySelectorAll('[data-copy-value]').forEach(function (value) {
      var row = value.closest('.donate-row');
      var label = row ? row.querySelector('dt').textContent : 'detail';

      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'copy-btn';
      button.textContent = 'Copy';
      button.setAttribute('aria-label', 'Copy ' + label);
      button.setAttribute('aria-live', 'polite');

      button.addEventListener('click', function () {
        copyText(value.textContent.trim()).then(function () {
          button.textContent = 'Copied';
        }, function () {
          button.textContent = 'Press Ctrl+C';
          var range = document.createRange();
          range.selectNodeContents(value);
          window.getSelection().removeAllRanges();
          window.getSelection().addRange(range);
        });

        setTimeout(function () { button.textContent = 'Copy'; }, 1800);
      });

      value.parentNode.appendChild(button);
    });
  }

  /* Clipboard write, with the older fallback for browsers or pages where the
     Clipboard API is unavailable. */
  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }

    return new Promise(function (resolve, reject) {
      var area = document.createElement('textarea');
      area.value = text;
      area.setAttribute('readonly', '');
      area.style.position = 'fixed';
      area.style.opacity = '0';
      document.body.appendChild(area);
      area.select();

      try {
        if (document.execCommand('copy')) { resolve(); } else { reject(); }
      } catch (error) {
        reject(error);
      }

      document.body.removeChild(area);
    });
  }

  /* ------------------------------------------------- listing gallery ---- */
  function initGallery() {
    var main = document.getElementById('gallery-main-image');
    if (!main) return;

    document.querySelectorAll('[data-gallery-thumb]').forEach(function (button) {
      button.addEventListener('click', function () {
        main.src = button.getAttribute('data-gallery-thumb');

        document.querySelectorAll('[data-gallery-thumb]').forEach(function (other) {
          other.classList.remove('active');
        });
        button.classList.add('active');
      });
    });
  }

  /* ------------------------------------- price field follows the type --- */
  /* "For sale" wants a price, "Donation" and "To borrow" do not. */
  function initListingTypeFields() {
    var typeInputs = document.querySelectorAll('input[name="listing_type"]');
    var priceGroup = document.getElementById('price-group');
    if (!typeInputs.length || !priceGroup) return;

    var label = priceGroup.querySelector('label');
    var input = priceGroup.querySelector('input');

    function sync() {
      var selected = document.querySelector('input[name="listing_type"]:checked');
      if (!selected) return;

      var type = selected.value;
      var needsPrice = type === 'sell' || type === 'rent';

      priceGroup.style.display = needsPrice ? '' : 'none';

      /* How many: sales and donations; a rental or loan is one item. */
      document.querySelectorAll('[data-quantity-only]').forEach(function (el) {
        el.style.display = (type === 'sell' || type === 'donate') ? '' : 'none';
      });

      /* Available-from/until only means something for rentals and loans. */
      document.querySelectorAll('[data-returnable-only]').forEach(function (el) {
        el.style.display = (type === 'rent' || type === 'share') ? '' : 'none';
      });

      if (label) {
        label.textContent = type === 'rent' ? 'Rent per day (Rs)' : 'Price each (Rs)';
      }
      if (input && !needsPrice) {
        input.value = '';
      }
    }

    typeInputs.forEach(function (radio) {
      radio.addEventListener('change', sync);
    });

    sync();
  }

  /* ------------------------------------------ rental date validation ---- */
  /* Keeps the return date at or after the start date. */
  function initDateRange() {
    var start = document.querySelector('input[name="start_date"]');
    var end = document.querySelector('input[name="return_date"]');
    if (!start || !end) return;

    function sync() {
      if (start.value) {
        end.min = start.value;

        if (end.value && end.value < start.value) {
          end.value = start.value;
        }
      }
    }

    start.addEventListener('change', sync);
    sync();
  }

  /* --------------------------------------------------- admin tabs ------ */
  /* The dashboard's newest listings, requests and complaints: one panel at a
     time, and a box that filters the rows of the one showing. Without
     JavaScript all three panels simply show, one under another. */
  function initAdminTabs() {
    document.querySelectorAll('[data-adm-tabs]').forEach(function (box) {
      var tabs = box.querySelectorAll('[data-tab]');
      var filter = box.querySelector('[data-adm-filter]');
      var empty = box.querySelector('[data-adm-empty]');
      var current = null;

      function apply() {
        var words = filter ? filter.value.trim().toLowerCase() : '';
        var shown = 0;
        var rows = current ? current.querySelectorAll('tbody tr:not(.adm-none)') : [];
        Array.prototype.forEach.call(rows, function (row) {
          var match = !words || row.textContent.toLowerCase().indexOf(words) !== -1;
          row.hidden = !match;
          if (match) shown++;
        });
        var none = current ? current.querySelector('.adm-none') : null;
        if (none) none.hidden = words !== '';
        if (empty) empty.hidden = !(words && shown === 0);
      }

      function select(tab) {
        tabs.forEach(function (t) {
          var on = t === tab;
          t.classList.toggle('is-active', on);
          t.setAttribute('aria-selected', on ? 'true' : 'false');
          t.tabIndex = on ? 0 : -1;
          var panel = document.getElementById(t.getAttribute('data-tab'));
          if (panel) panel.hidden = !on;
          if (on) current = panel;
        });
        apply();
      }

      tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { select(tab); });
        /* Arrow keys move between tabs, as a tab list should. */
        tab.addEventListener('keydown', function (event) {
          var step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
          if (!step) return;
          var next = tabs[(i + step + tabs.length) % tabs.length];
          select(next);
          next.focus();
        });
      });
      if (filter) filter.addEventListener('input', apply);

      /* Arriving with #complaints in the address opens that tab. */
      var wanted = window.location.hash === '#complaints' ? box.querySelector('[data-tab="tab-complaints"]') : null;
      select(wanted || tabs[0]);
    });
  }

  /* ----------------------------------------------------- rental total --- */
  /* Under a rental's dates: "Rs 800.00 × 9 days  Rs 7,200.00". Both the
     first and the return day count, as rental_days() counts them in PHP. */
  function initRentTotal() {
    document.querySelectorAll('[data-rent-total]').forEach(function (box) {
      var form = box.closest('form');
      if (!form) return;
      var start = form.querySelector('input[name="start_date"]');
      var end = form.querySelector('input[name="return_date"]');
      var sum = box.querySelector('[data-rent-total-sum]');
      var amount = box.querySelector('[data-rent-total-amount]');
      var rate = parseFloat(box.getAttribute('data-rate'));
      if (!start || !end || !sum || !amount || !(rate >= 0)) return;

      function money(n) {
        return 'Rs ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      }
      function dayNumber(value) {
        var t = Date.parse(value + 'T00:00:00Z');   /* UTC: no daylight-saving gaps */
        return isNaN(t) ? null : Math.round(t / 86400000);
      }
      function update() {
        var a = dayNumber(start.value), b = dayNumber(end.value);
        if (a === null || b === null || b < a) { box.hidden = true; return; }
        var days = b - a + 1;
        sum.textContent = money(rate) + ' × ' + days + (days === 1 ? ' day' : ' days');
        amount.textContent = money(rate * days);
        box.hidden = false;
      }
      /* After the other date handlers, which may move the return date. */
      function later() { setTimeout(update, 0); }

      ['input', 'change'].forEach(function (type) {
        start.addEventListener(type, later);
        end.addEventListener(type, later);
      });
      form.addEventListener('nexuse:dates', later);
      update();
    });
  }

  /* ------------------------------------------------------- sale total --- */
  /* Price × how many, under the quantity field of a request to buy. */
  function initSaleTotal() {
    document.querySelectorAll('[data-sale-total]').forEach(function (box) {
      var form = box.closest('form');
      var input = form && form.querySelector('input[name="quantity"]');
      var sum = box.querySelector('[data-sale-total-sum]');
      var amount = box.querySelector('[data-sale-total-amount]');
      var price = parseFloat(box.getAttribute('data-price'));
      if (!input || !sum || !amount || !(price >= 0)) return;

      function money(n) {
        return 'Rs ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      }
      function update() {
        var n = parseInt(input.value, 10);
        var max = parseInt(input.getAttribute('max'), 10);
        if (!(n >= 1) || (max && n > max)) { box.hidden = true; return; }
        sum.textContent = money(price) + ' × ' + n;
        amount.textContent = money(price * n);
        box.hidden = false;
      }
      input.addEventListener('input', update);
      input.addEventListener('change', update);
      update();
    });
  }

  /* ------------------------------------------------------ auto-submit --- */
  /* Filter selects re-run the search on change. */
  function initAutoSubmit() {
    document.querySelectorAll('[data-auto-submit]').forEach(function (element) {
      element.addEventListener('change', function () {
        if (!element.form) return;
        /* requestSubmit() runs the form's submit handlers, as a button would;
           submit() skips them. */
        if (element.form.requestSubmit) element.form.requestSubmit();
        else element.form.submit();
      });
    });
  }

  /* ---------------------------------------------------- chat scroll ----- */
  /* Open a conversation at the newest message, the way a chat should. */
  function initChatScroll() {
    var chat = document.getElementById('chat-scroll');
    if (!chat) return;

    chat.scrollTop = chat.scrollHeight;
  }

  /* ------------------------------------------------- sign in artwork ---- */
  /* The panel beside the sign in and create account forms shows one
     illustration at a time and moves on to the next every five seconds. The
     first one is already marked active in the markup, so the panel still
     shows something if this never runs. */
  function initAuthArt() {
    var panel = document.querySelector('.auth-art');
    if (!panel) return;

    var slides = panel.querySelectorAll('.auth-art-slide');
    var dots   = panel.querySelectorAll('.auth-art-dots span');
    if (slides.length < 2) return;

    var shown = 0;

    setInterval(function () {
      slides[shown].classList.remove('is-active');
      if (dots[shown]) dots[shown].classList.remove('is-active');

      shown = (shown + 1) % slides.length;

      slides[shown].classList.add('is-active');
      if (dots[shown]) dots[shown].classList.add('is-active');
    }, 5000);
  }

  /* ------------------------------------------------ browse layout ------- */
  /* Grid or rows on Browse. The choice is kept per browser, so a member who
     prefers rows does not have to ask for them again on every visit. Storage
     can throw in a private window, hence the guards. */
  function initViewToggle() {
    var toggle = document.querySelector('.view-toggle');
    var grid   = document.querySelector('[data-listing-grid]');
    if (!toggle || !grid) return;

    var buttons = toggle.querySelectorAll('button[data-view]');

    function apply(view) {
      grid.classList.toggle('is-list', view === 'list');

      buttons.forEach(function (button) {
        var on = button.getAttribute('data-view') === view;
        button.classList.toggle('is-on', on);
        button.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    }

    var saved = null;
    try { saved = window.localStorage.getItem('nexuse-browse-view'); } catch (error) { /* blocked */ }
    if (saved === 'list' || saved === 'grid') apply(saved);

    buttons.forEach(function (button) {
      button.addEventListener('click', function () {
        var view = button.getAttribute('data-view');
        apply(view);
        try { window.localStorage.setItem('nexuse-browse-view', view); } catch (error) { /* blocked */ }
      });
    });
  }

  /* ------------------------------------------------ browse filters ------ */
  /* On a narrow screen the filter panel folds behind its button. Opening it
     after a search has been applied is the common case, so it starts open when
     filters are already on. */
  function initFilterToggle() {
    var button = document.querySelector('[data-filter-toggle]');
    if (!button) return;

    var aside = button.closest('.filter-aside');
    if (!aside) return;

    if (button.querySelector('.filter-count')) {
      aside.classList.add('is-open');
      button.setAttribute('aria-expanded', 'true');
    }

    button.addEventListener('click', function () {
      var open = aside.classList.toggle('is-open');
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  /* ------------------------------------------------- phone fields ------- */
  /* A phone number is digits. The field keeps the characters people paste from
     a contact card — spaces, hyphens, brackets — out of the stored value, and
     refuses letters outright. The server checks the same thing, so this only
     saves the person a round trip. */
  function initDigitFields() {
    document.querySelectorAll('input[data-digits]').forEach(function (input) {
      function clean() {
        var before = input.value;
        var plus   = before.trim().charAt(0) === '+' ? '+' : '';
        var after  = plus + before.replace(/[^0-9]/g, '');

        if (after !== before) {
          var at = input.selectionStart;
          input.value = after;

          /* Keep the caret where it was, less whatever was dropped. */
          try { input.setSelectionRange(at - (before.length - after.length), at - (before.length - after.length)); }
          catch (error) { /* not supported on this input type */ }
        }
      }

      input.addEventListener('input', clean);
      input.addEventListener('blur', clean);
    });
  }

  /* --------------------------------------------------------- start ------ */
  document.addEventListener('DOMContentLoaded', function () {
    initChatScroll();
    initDropdowns();
    initNavToggle();
    initImagePreview();
    initListingFormChecks();
    initAvailabilityCalendar();
    initSearchSuggest();
    initCategoryGuess();
    initPasswordToggles();
    initAvatarPreview();
    initModals();
    initConfirms();          /* after initModals(): it drives one of them */
    initCategoryDialogs();   /* after initModals(): it opens the rename one */
    initShopFilters();
    initCopyButtons();
    initGallery();
    initListingTypeFields();
    initDateRange();
    initRentTotal();
    initSaleTotal();
    initAdminTabs();
    initAutoSubmit();
    initAuthArt();
    initViewToggle();
    initFilterToggle();
    initDigitFields();
  });
})();
