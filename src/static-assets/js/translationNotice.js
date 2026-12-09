/**
 * Notice shown after saving an asset type, category or group when translations are missing or out of
 * date. One shared copy for asset.twig, newAsset.twig and customCategories.twig. Needs jQuery and
 * SweetAlert2 8 (both loaded by the page template).
 *
 *   warnings            lines from the server, e.g. "Missing translation for FR, DE"
 *   descriptionWarnings format problems of the English description (shown as a count, details on hover)
 *   onClosed            called when the notice closes, by itself after 4 seconds or by its cross
 *
 * showTranslationWarningAfterReload(warnings, descriptionWarnings) is for pages that reload after saving: it
 * keeps the notice in sessionStorage, reloads the page at once (the form disappears as it always did) and the
 * notice appears on the fresh page. Stored notices older than one minute are dropped.
 *
 * Layout, like a small window: a white title bar ("Saved!", the close cross at its right end), then a
 * yellow area with the circled exclamation mark on the left and a table (label, languages) on the right.
 * Every line stays on one line.
 */
(function () {
    var STYLE_ID = 'tr-notice-style';
    var DURATION = 4000;

    function addStyle() {
        if (document.getElementById(STYLE_ID)) return;
        var style = document.createElement('style');
        style.id = STYLE_ID;
        style.textContent =
            '.tr-notice.swal2-popup.swal2-toast{display:block!important;padding:0!important;overflow:hidden;width:auto!important;min-width:22rem;max-width:36rem;text-align:left}' +
            '.tr-notice .swal2-content{margin:0!important;padding:0!important;display:block!important;text-align:left!important}' +
            '.tr-notice .tr-notice-bar{display:flex;align-items:center;justify-content:space-between;background:#fff;border-bottom:1px solid #e3e3e3;padding:.35rem .5rem .35rem .9rem;font-weight:600}' +
            '.tr-notice .tr-notice-close{border:0;background:none;color:#888;font-size:1.5rem;line-height:1;padding:0 .3rem;cursor:pointer}' +
            '.tr-notice .tr-notice-close:hover{color:#333}' +
            '.tr-notice .tr-notice-body{display:flex;align-items:center;background:#fdf1d4;padding:.7rem .9rem}' +
            '.tr-notice .tr-notice-icon{flex:0 0 2.2rem;width:2.2rem;height:2.2rem;border:.15rem solid #d39200;border-radius:50%;color:#d39200;display:flex;align-items:center;justify-content:center;font-size:1.1rem;margin-right:.9rem}' +
            '.tr-notice table{border-collapse:collapse}' +
            '.tr-notice td{padding:0 .8rem 0 0;vertical-align:top;text-align:left;white-space:nowrap}' +
            '.tr-notice td.tr-notice-label{color:#5a4a1a}';
        document.head.appendChild(style);
    }

    // "Missing translation for FR, DE" -> ["Missing translation", "FR, DE"]
    function splitLine(line) {
        var at = String(line).lastIndexOf(' for ');
        if (at === -1) return [String(line), ''];
        return [line.slice(0, at), line.slice(at + 5)];
    }

    function row(label, value, title) {
        var $tr = $('<tr></tr>');
        $tr.append($('<td class="tr-notice-label"></td>').text(label + ':'));
        $tr.append($('<td></td>').text(value));
        if (title) $tr.attr('title', title);
        return $tr;
    }

    window.showTranslationWarning = function (warnings, descriptionWarnings, onClosed) {
        addStyle();
        var $table = $('<table></table>');
        (warnings || []).forEach(function (line) {
            var parts = splitLine(line);
            $table.append(row(parts[0], parts[1]));
        });
        if (descriptionWarnings && descriptionWarnings.length) {
            //Never blocks the save; the full list is in the tooltip
            var count = descriptionWarnings.length;
            $table.append(row('Description format', count + (count === 1 ? ' problem' : ' problems') + ' (hover for details)', descriptionWarnings.join('\n')));
        }
        var $close = $('<button type="button" class="tr-notice-close" aria-label="Close">&times;</button>').on('click', function () { Swal.close(); });
        var $html = $('<div></div>')
            .append($('<div class="tr-notice-bar"></div>').append($('<span></span>').text('Saved!'), $close))
            .append($('<div class="tr-notice-body"></div>')
                .append($('<div class="tr-notice-icon"><i class="fas fa-exclamation"></i></div>'), $table));
        Swal.fire({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: DURATION,
            customClass: 'tr-notice',
            html: $html,
            //Below the navbar
            onBeforeOpen: function (popup) { if (popup.parentNode) popup.parentNode.style.marginTop = '60px'; }
        }).then(function () { if (onClosed) onClosed(); });
    };

    var STORAGE_KEY = 'adamrms-translation-notice';

    window.showTranslationWarningAfterReload = function (warnings, descriptionWarnings) {
        try {
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify({at: Date.now(), warnings: warnings || [], descriptionWarnings: descriptionWarnings || []}));
        } catch (e) {
            //No storage: show it first and reload when it closes
            window.showTranslationWarning(warnings, descriptionWarnings, function () { location.reload(); });
            return;
        }
        location.reload();
    };

    $(function () {
        var stored = null;
        try {
            stored = JSON.parse(sessionStorage.getItem(STORAGE_KEY));
            sessionStorage.removeItem(STORAGE_KEY);
        } catch (e) { stored = null; }
        if (stored && Date.now() - stored.at < 60000) window.showTranslationWarning(stored.warnings, stored.descriptionWarnings);
    });
})();
