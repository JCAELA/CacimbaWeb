/* =====================================================================
   ui_tweaks.js — sidebar housekeeping. Does not change any existing logic.
   Add as the LAST script in the page, after the main <script> block:
     <script src="ui_tweaks.js"></script>
   ===================================================================== */
(function () {

    var MESSAGE_MS = 6000;    // status / error bars disappear after 6 s
    var RESULT_MS  = 20000;   // a search result disappears after 20 s
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // one entry per sidebar pane
    var PANES = [
        { name: '#nome_nascente', info: '#informacao_nascente', err: '#erro_nascentes',
          status: '#status_nascente', form: '#informacao_nova_nascente',
          openBtn: '#btn_nascente_form', refreshBtn: '#btn_nascente_refresh' },
        { name: '#nome_rio',      info: '#informacao_rio',      err: '#erro_rios',
          status: '#status_rio',      form: '#informacao_novo_rio',
          openBtn: '#btn_rio_form',      refreshBtn: '#btn_rio_refresh' },
        { name: '#nome_lago',     info: '#informacao_lago',     err: '#erro_lagos',
          status: '#status_lago',     form: '#informacao_novo_lago',
          openBtn: '#btn_lago_form',     refreshBtn: '#btn_lago_refresh' }
    ];

    // removes the search result, its error and the red highlight on the map
    function clearSearch(p) {
        if (typeof lyrSearch !== 'undefined' && lyrSearch) {
            lyrSearch.remove();
            lyrSearch = null;
        }
        $(p.info).empty();
        $(p.err).empty();
    }

    // runs `onText` when the element receives text, then empties it after `ms`
    function watch(sel, ms, onText, onExpire) {
        var el = document.querySelector(sel);
        if (!el) return;
        var timer;

        new MutationObserver(function () {
            clearTimeout(timer);
            var text = el.textContent.trim();
            if (text === '') return;                       // already empty: nothing to do

            if (onText) onText(el, text);
            timer = setTimeout(function () {
                if (onExpire) onExpire(); else el.innerHTML = '';
            }, ms);
        }).observe(el, { childList: true, characterData: true, subtree: true });
    }

    PANES.forEach(function (p) {

        // start with a truly empty result box (the HTML has stray whitespace in it),
        // so the CSS rule that adds space under a result only applies when there is one
        $(p.info).empty();

        // 1) Search result: disappears after 20 s, together with the map highlight
        watch(p.info, RESULT_MS, null, function () { clearSearch(p); });

        // 2) Error bar of the search: disappears after 6 s
        watch(p.err, MESSAGE_MS);

        // 3) Status bar of the insert form:
        //    - red style when it carries an error
        //    - on success the form closes, so the message is visible right under the buttons
        //      (delete the next "if" if you prefer the form to stay open)
        //    - scrolls into view if it sits below the visible area
        watch(p.status, MESSAGE_MS, function (el, text) {
            el.classList.toggle('is-error', /^(ERROR|Por favor)/i.test(text));
            if (/sucesso/i.test(text)) { $(p.form).hide(); }
            el.scrollIntoView({ block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' });
        });

        // 4) Starting something new clears the old result
        $(p.name).on('input', function () { clearSearch(p); });
        $(p.openBtn).on('click', function () { clearSearch(p); });
        $(p.refreshBtn).on('click', function () { clearSearch(p); });
    });


    // 5) Home tab: the three shortcuts open the matching tab
    $('.home-link').on('click', function (e) {
        e.preventDefault();
        if (typeof sidebar !== 'undefined') {
            sidebar.open(this.getAttribute('href').slice(1));
        }
    });

})();
