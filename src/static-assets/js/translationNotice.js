/**
 * Notice shown after saving an asset type, category or group when translations are missing or out of
 * date. One shared copy for asset.twig, newAsset.twig and customCategories.twig. Needs jQuery and
 * SweetAlert2 8 (both loaded by the page template).
 *
 *   warnings            lines from the server, e.g. "Missing translation for FR, DE"
 *   descriptionWarnings format problems of the English description (shown as a count, details on hover)
 *   onClosed            called when the notice is closed (the pages reload then)
 *
 * Layout: a yellow strip on the left holds the warning icon, the text is a small table
 * (label, languages) and the close button sits at the right.
 */
(function () {
    var STYLE_ID = 'tr-notice-style';

    function addStyle() {
        if (document.getElementById(STYLE_ID)) return;
        var style = document.createElement('style');
        style.id = STYLE_ID;
        style.textContent =
            '.tr-notice.swal2-popup.swal2-toast{display:flex!important;flex-direction:row!important;align-items:stretch!important;padding:0!important;overflow:hidden;position:relative;width:auto!important;max-width:30rem}' +
            '.tr-notice .tr-notice-icon{flex:0 0 3rem;display:flex;align-items:center;justify-content:center;background:#f8bb86;color:#fff;font-size:1.4rem}' +
            '.tr-notice .swal2-content{margin:0!important;padding:.75rem 2.5rem .75rem .9rem!important;text-align:left!important;justify-content:flex-start!important}' +
            '.tr-notice .swal2-close{position:absolute!important;top:.15rem!important;right:.3rem!important;margin:0!important;font-size:1.6rem}' +
            '.tr-notice .tr-notice-title{font-weight:600;margin-bottom:.3rem}' +
            '.tr-notice table{border-collapse:collapse}' +
            '.tr-notice td{padding:0 .8rem 0 0;vertical-align:top;text-align:left}' +
            '.tr-notice td.tr-notice-label{white-space:nowrap;color:#555}';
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
        var $body = $('<div></div>')
            .append($('<div class="tr-notice-title"></div>').text('Saved!'))
            .append($table);
        Swal.fire({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            showCloseButton: true,
            customClass: 'tr-notice',
            html: $('<div></div>').append($body),
            //Below the navbar; the icon strip is added as a sibling of the content
            onBeforeOpen: function (popup) {
                if (popup.parentNode) popup.parentNode.style.marginTop = '60px';
                var icon = document.createElement('div');
                icon.className = 'tr-notice-icon';
                icon.innerHTML = '<i class="fas fa-exclamation"></i>';
                popup.insertBefore(icon, popup.firstChild);
            }
        }).then(function () { if (onClosed) onClosed(); });
    };
})();
