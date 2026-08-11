/* =============================================================================
   Fathia Events — front-end helpers (jQuery)
   Loaded on every screen inside the app shell. Handles: the request bootstrap
   (window.APP / url()), sidebar drawer, flash dismissal, generic modal
   open/close, AJAX form submission, confirm dialogs, and the shared widgets
   (Select2 / Pikaday).

   Anything specific to one module lives in its own file — customers.js,
   items.js, users.js, roles.js, document.js — which the view asks for by setting
   $page_scripts before including the header. No view file holds JavaScript.
   ========================================================================== */
(function ($) {
    'use strict';

    /* ---- Request bootstrap ----------------------------------------------
       footer.php prints the request's server-side data into a JSON island
       (<script type="application/json" id="appConfig">) instead of inline
       JavaScript. Parse it first — everything below assumes window.APP. */
    var cfgEl = document.getElementById('appConfig');
    window.APP = cfgEl ? JSON.parse(cfgEl.textContent) : {};
    window.APP.route = window.APP.route || {};
    window.APP.can   = window.APP.can   || {};

    // APP.allows('customers.delete') -> bool (super admins hold everything).
    window.APP.allows = function (code) {
        return !!(window.APP.user && window.APP.user.is_super) || !!window.APP.can[code];
    };

    // url('customers','view',2) -> matches PHP url() so JS can build links too.
    window.url = function (menu, action, id) {
        menu = menu || 'dashboard';
        if (window.APP.cleanUrls) {
            var p = '/' + encodeURIComponent(menu);
            if (action) p += '/' + encodeURIComponent(action);
            if (id !== undefined && id !== null && id !== '') p += '/' + encodeURIComponent(id);
            return window.APP.baseUrl + p;
        }
        var q = 'menu=' + encodeURIComponent(menu);
        if (action) q += '&action=' + encodeURIComponent(action);
        if (id !== undefined && id !== null && id !== '') q += '&id=' + encodeURIComponent(id);
        return window.APP.baseUrl + '/index.php?' + q;
    };

    /* ---- Confirmations (SweetAlert2) ------------------------------------
       The app NEVER uses the browser's window.confirm — every confirmation is
       a branded SweetAlert. Registered first so that when a confirm is pending
       it can suppress every other handler for that click.

       Declarative:  <button data-confirm="Delete “Amina”? This cannot be undone."
                             data-confirm-title="Delete customer?"
                             data-confirm-ok="Delete"
                             data-confirm-style="danger">      (danger | primary)
                             data-confirm-icon="warning">      (warning|question|error|info)
       Programmatic: confirmDialog({ text: '…' }).then(function (ok) { … });

       Both return/expect a promise resolving to true|false. If SweetAlert did
       not load (offline), it degrades to window.confirm rather than letting a
       destructive click through unchallenged. */
    window.confirmDialog = function (opts) {
        opts = opts || {};
        var title  = opts.title || 'Are you sure?',
            text   = opts.text  || '',
            ok     = opts.confirmText || 'Yes, continue',
            cancel = opts.cancelText || 'Cancel',
            danger = opts.style !== 'primary';

        if (!window.Swal) {
            return $.Deferred().resolve(window.confirm(text || title)).promise();
        }

        return Swal.fire({
            title: title,
            text: text,
            icon: opts.icon || 'warning',
            // heightAuto would force `body { height: auto !important }` while the
            // dialog is open, collapsing our full-height shell (h-full) to the
            // height of its content — the sidebar would shrink and leave a white
            // band underneath. scrollbarPadding is pointless here for the same
            // reason: the body itself never scrolls, #pageScroll does.
            heightAuto: false,
            scrollbarPadding: false,
            showCancelButton: true,
            confirmButtonText: ok,
            cancelButtonText: cancel,
            reverseButtons: true,
            focusCancel: danger,
            buttonsStyling: false,
            customClass: {
                popup: 'swal-brand',
                confirmButton: 'btn ' + (danger ? 'btn-danger' : 'btn-primary'),
                cancelButton: 'btn btn-secondary'
            }
        }).then(function (res) { return !!res.isConfirmed; });
    };

    // Delegated trigger. The click is always cancelled first (the dialog is
    // async); on confirm the element is clicked again, flagged so this handler
    // steps aside and the real action — submit, navigate, open a modal — runs.
    $(document).on('click', '[data-confirm]', function (e) {
        var el = this, $el = $(el);

        if ($el.data('confirmPassed')) { $el.removeData('confirmPassed'); return; }

        e.preventDefault();
        e.stopImmediatePropagation();

        window.confirmDialog({
            title: $el.attr('data-confirm-title'),
            text: $el.attr('data-confirm'),
            confirmText: $el.attr('data-confirm-ok'),
            icon: $el.attr('data-confirm-icon'),
            style: $el.attr('data-confirm-style')
        }).then(function (ok) {
            if (!ok) return;
            $el.data('confirmPassed', true);
            el.click();
        });
    });

    /* ---- Sidebar drawer (mobile) --------------------------------------- */
    var $sidebar = $('#sidebar'), $backdrop = $('#sidebarBackdrop');
    function openSidebar()  { $sidebar.removeClass('-translate-x-full'); $backdrop.removeClass('hidden'); }
    function closeSidebar() { $sidebar.addClass('-translate-x-full');    $backdrop.addClass('hidden'); }
    $('#sidebarToggle').on('click', openSidebar);
    $backdrop.on('click', closeSidebar);

    /* ---- Flash auto-dismiss -------------------------------------------- */
    $(document).on('click', '.flash-close', function () { $(this).closest('.flash').slideUp(150, function () { $(this).remove(); }); });
    setTimeout(function () { $('.flash-success, .flash-info').fadeOut(400, function () { $(this).remove(); }); }, 5000);

    /* ---- Small declarative helpers --------------------------------------
       These replace the on* attributes the pages used to carry, so no markup
       file has to hold a line of JavaScript.

       <select data-autosubmit>  – re-runs its filter form as soon as it changes */
    $(document).on('change', '[data-autosubmit]', function () {
        var form = this.form || $(this).closest('form')[0];
        if (form) form.submit();          // native: skips jQuery submit handlers
    });

    /* ---- Dropdowns ------------------------------------------------------ */
    // <div class="dropdown"><button data-dropdown-toggle>…</button>
    //   <div class="dropdown-menu">…</div></div>
    // Closes on outside click and Escape; only one open at a time.
    function closeDropdowns($except) {
        $('.dropdown.open').not($except).removeClass('open')
            .find('[data-dropdown-toggle]').attr('aria-expanded', 'false');
    }
    $(document).on('click', '[data-dropdown-toggle]', function (e) {
        e.preventDefault(); e.stopPropagation();
        var $d = $(this).closest('.dropdown');
        closeDropdowns($d);
        $(this).attr('aria-expanded', $d.toggleClass('open').hasClass('open') ? 'true' : 'false');
    });
    $(document).on('click', function () { closeDropdowns(); });
    $(document).on('click', '.dropdown-menu', function (e) { e.stopPropagation(); });
    $(document).on('keydown', function (e) { if (e.key === 'Escape') closeDropdowns(); });

    /* ---- Modals --------------------------------------------------------- */
    // Open a modal by id. Modals are markup already on the page (hidden), or
    // loaded via AJAX into #modalRoot (see loadModal()).
    window.openModal = function (id) {
        var $m = $('#' + id);
        if (!$m.length) return;
        $m.removeClass('hidden').addClass('flex');
        document.body.classList.add('modal-open');
        requestAnimationFrame(function () { $m.addClass('open'); });
        $m.find('[autofocus], input, select, textarea').filter(':visible').first().focus();
    };
    window.closeModal = function (el) {
        var $m = el ? $(el).closest('.modal-overlay') : $('.modal-overlay.open');
        $m.removeClass('open');
        setTimeout(function () { $m.addClass('hidden').removeClass('flex'); document.body.classList.remove('modal-open'); }, 150);
    };
    // Triggers: any element with data-modal="modalId" opens it.
    $(document).on('click', '[data-modal]', function (e) { e.preventDefault(); openModal($(this).data('modal')); });
    // Close on overlay click, [data-close], or Escape.
    $(document).on('click', '.modal-overlay', function (e) { if (e.target === this) closeModal(this); });
    $(document).on('click', '[data-close]', function (e) { e.preventDefault(); closeModal(this); });
    $(document).on('keydown', function (e) { if (e.key === 'Escape') closeModal(); });

    // Load a modal's HTML from the server (e.g. an edit form) into #modalRoot.
    window.loadModal = function (url) {
        return $.get(url).done(function (html) {
            $('#modalRoot').html(html);
            // Freshly injected markup may carry [data-search] / [data-datepicker].
            if (window.refreshWidgets) window.refreshWidgets('#modalRoot');
            var id = $('#modalRoot .modal-overlay').attr('id');
            if (id) openModal(id);
        }).fail(function () { toast('error', 'Could not load the form. Please try again.'); });
    };

    /* ---- Toast (lightweight, reuses flash styles) ---------------------- */
    window.toast = function (type, message) {
        var $host = $('#toastHost');
        if (!$host.length) { $host = $('<div id="toastHost" class="fixed top-4 right-4 z-[70] space-y-2 w-80"></div>').appendTo('body'); }
        var $t = $('<div class="flash flash-' + type + ' shadow-lg"><span>' + message + '</span><button class="flash-close">&times;</button></div>');
        $host.append($t);
        setTimeout(function () { $t.fadeOut(300, function () { $(this).remove(); }); }, 4000);
    };

    /* ---- Searchable selects (Select2) ------------------------------------
       <select data-search> becomes a type-to-filter dropdown. Add
       data-search-placeholder to override the prompt. Inside a modal the
       dropdown has to be parented to the modal, or it renders behind it. */
    window.initSearchSelects = function (root) {
        if (!$.fn.select2) return;
        $(root || document).find('select[data-search]').each(function () {
            var $s = $(this);
            if ($s.data('select2')) return;                 // already initialised
            var $modal = $s.closest('.modal-overlay');
            $s.select2({
                width: '100%',
                placeholder: $s.attr('data-search-placeholder')
                    || $s.find('option[value=""]').first().text()
                    || 'Search…',
                allowClear: !$s.prop('required'),
                dropdownParent: $modal.length ? $modal : $(document.body)
            });
        });
    };

    /* ---- Date pickers (Pikaday) ------------------------------------------
       <input data-datepicker> gets a calendar. The field carries an ISO date
       (YYYY-MM-DD) — what MySQL DATE columns and the PHP side expect — so the
       value is safe to post straight through. Use type="text", not
       type="date", or the browser's own picker fights Pikaday. */
    function isoDate(d) {
        return d.getFullYear() + '-' +
               ('0' + (d.getMonth() + 1)).slice(-2) + '-' +
               ('0' + d.getDate()).slice(-2);
    }
    window.initDatePickers = function (root) {
        if (typeof Pikaday === 'undefined') return;
        $(root || document).find('input[data-datepicker]').each(function () {
            if (this._pikaday) return;                      // already initialised
            var el = this, $el = $(el);
            el._pikaday = new Pikaday({
                field: el,
                format: 'YYYY-MM-DD',
                firstDay: 1,                                // weeks start Monday
                yearRange: [2000, new Date().getFullYear() + 10],
                toString: isoDate,
                parse: function (str) {
                    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(str || '');
                    return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
                },
                minDate: $el.attr('data-min-date') ? new Date($el.attr('data-min-date')) : null,
                onSelect: function () { $el.trigger('change'); }
            });
        });
    };

    // Wire up whatever is on the page now, and again whenever a modal's markup
    // is injected or a line-item row is cloned (see refreshWidgets below).
    window.refreshWidgets = function (root) {
        window.initSearchSelects(root);
        window.initDatePickers(root);
    };
    $(function () { window.refreshWidgets(document); });

    /* ---- AJAX forms ----------------------------------------------------- */
    // Any <form data-ajax> submits via fetch and expects JSON:
    //   { ok: bool, message: str, redirect?: str, errors?: {field: msg} }
    //
    // On success the form fires `ajax:success` with the response before the page
    // reloads. A module file can listen for it and call preventDefault() to keep
    // the page as it is and absorb the result itself — that is how the customer
    // modal can be used from the quotation/invoice editor without throwing away
    // a half-typed document. (`reload: false` in the response does the same from
    // the server's side.)
    $(document).on('submit', 'form[data-ajax]', function (e) {
        e.preventDefault();
        var $form = $(this), $btn = $form.find('[type=submit]').prop('disabled', true);
        $form.find('.form-error').remove();
        $form.find('.is-invalid').removeClass('is-invalid');

        $.ajax({
            url: $form.attr('action'),
            method: $form.attr('method') || 'POST',
            data: $form.serialize(),
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(function (res) {
            if (res.ok) {
                if (res.redirect) { window.location = res.redirect; return; }
                var ev = $.Event('ajax:success');
                $form.trigger(ev, [res]);
                toast('success', res.message || 'Saved.');
                closeModal();
                if (!ev.isDefaultPrevented() && res.reload !== false) {
                    setTimeout(function () { window.location.reload(); }, 600);
                }
            } else {
                // Errors keyed by a field name are shown against that field;
                // anything with no matching input (e.g. a whole-form problem
                // like "lines") would otherwise be invisible, so it goes to the
                // toast instead.
                var orphans = [];
                if (res.errors) {
                    $.each(res.errors, function (field, msg) {
                        var $f = $form.find('[name="' + field + '"]');
                        if (!$f.length) { orphans.push(msg); return; }
                        $f.addClass('is-invalid');
                        // A [data-search] select is hidden by Select2 — hang the
                        // message off the visible container that follows it, so
                        // it lands below the control and keeps the two adjacent
                        // (the .is-invalid border rule in app.css relies on it).
                        var $next = $f.next('.select2-container');
                        ($next.length ? $next : $f).after('<p class="form-error">' + msg + '</p>');
                    });
                }
                toast('error', res.message || orphans.join(' ') || 'Please fix the highlighted fields.');
            }
        }).fail(function () {
            toast('error', 'Something went wrong. Please try again.');
        }).always(function () { $btn.prop('disabled', false); });
    });

})(jQuery);
