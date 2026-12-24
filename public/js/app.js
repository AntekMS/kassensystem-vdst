/**
 * VDSt Kassensystem - gemeinsames JavaScript
 *
 * Wird in layouts/main.php eingebunden und stellt die Funktionen bereit,
 * die vorher in mehreren Views dupliziert waren.
 */

// Bestätigungsdialog für Lösch-Aktionen
function confirmDelete(message) {
    return confirm(message || 'Sind Sie sicher, dass Sie diesen Eintrag löschen möchten?');
}

// Banner-Meldung oberhalb des Inhalts anzeigen (type: 'success' | 'error' | 'info')
function showMessage(message, type) {
    const cssType = type === 'error' ? 'danger' : (type || 'info');
    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-' + cssType + ' alert-dismissible fade show';
    alertDiv.textContent = message;

    const closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'btn-close';
    closeButton.setAttribute('data-bs-dismiss', 'alert');
    alertDiv.appendChild(closeButton);

    const mainContent = document.querySelector('.main-content');
    mainContent.insertBefore(alertDiv, mainContent.firstChild);

    setTimeout(function () {
        if (alertDiv.parentNode) {
            alertDiv.remove();
        }
    }, 4000);
}

// ===== Toasts für Export-Feedback =====

function showLoadingToast(title, message) {
    const toastHtml = '<div class="toast-container position-fixed top-0 end-0 p-3">'
        + '<div id="loadingToast" class="toast show" role="alert">'
        + '<div class="toast-header bg-info text-white">'
        + '<div class="spinner-border spinner-border-sm me-2" role="status"></div>'
        + '<strong class="me-auto">' + title + '</strong>'
        + '</div>'
        + '<div class="toast-body">' + message + '</div>'
        + '</div></div>';

    document.body.insertAdjacentHTML('beforeend', toastHtml);
}

function hideLoadingToast() {
    const loadingToast = document.getElementById('loadingToast');
    if (loadingToast) {
        loadingToast.remove();
    }
}

function showSuccessToast(title, message) {
    const toastHtml = '<div class="toast-container position-fixed top-0 end-0 p-3">'
        + '<div class="toast show" role="alert" data-bs-autohide="true" data-bs-delay="3000">'
        + '<div class="toast-header bg-success text-white">'
        + '<strong class="me-auto">' + title + '</strong>'
        + '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>'
        + '</div>'
        + '<div class="toast-body">' + message + '</div>'
        + '</div></div>';

    document.body.insertAdjacentHTML('beforeend', toastHtml);
}

// Hängt Export-Feedback an alle ZIP-/Excel-Export-Links
function initializeExportFeedback() {
    document.querySelectorAll('a[href*="/downloadZip/"], a[href*="/export/zip"]').forEach(function (link) {
        link.addEventListener('click', function () {
            showLoadingToast('ZIP-Archiv wird erstellt...', 'Das kann einen Moment dauern.');

            setTimeout(function () {
                hideLoadingToast();
                showSuccessToast('ZIP-Download gestartet!', 'Das Archiv wurde erstellt und der Download gestartet.');
            }, 2000);
        });
    });

    document.querySelectorAll('a[href*="/exportExcel"], a[href*="/export/excel"]').forEach(function (link) {
        link.addEventListener('click', function () {
            showSuccessToast('Excel-Export gestartet!', 'Die Datei wird heruntergeladen.');
        });
    });
}

// Formatiert eine Betrag-Eingabe beim Verlassen auf 2 Dezimalstellen
function bindBetragFormat(input) {
    input.addEventListener('blur', function () {
        const value = parseFloat(this.value);
        if (!isNaN(value)) {
            this.value = value.toFixed(2);
        }
    });
}

// Sendet das umgebende Formular automatisch ab, sobald sich das Select ändert
function bindAutoSubmit(select) {
    select.addEventListener('change', function () {
        this.form.submit();
    });
}

// Blendet die AH²-Ausgabenkategorie (Issue #109) nur bei „AH² berechtigt" ein.
// Das Kategorie-Select trägt data-ziel (id des Wrappers); mit data-pflicht="nein"
// wird das Feld nicht HTML-required (z.B. im optional ausgeblendeten Beleg-Block
// der Buchung — dort prüft nur der Server).
function bindAhKategorieSchalter(schalter) {
    const ziel = document.getElementById(schalter.dataset.ziel);
    if (!ziel) {
        return;
    }
    const feld = ziel.querySelector('select');
    const sync = function () {
        const aktiv = schalter.value === 'ah_berechtigt';
        ziel.style.display = aktiv ? '' : 'none';
        if (feld && schalter.dataset.pflicht !== 'nein') {
            feld.required = aktiv;
        }
    };
    schalter.addEventListener('change', sync);
    sync();
}

// Markdown-Editor mit Werkzeugleiste fürs Handbuch (Issue #117).
// EasyMDE wird nur auf der Bearbeiten-Seite per CDN geladen; fehlt es (offline,
// CDN blockiert), bleibt das normale Textfeld — Speichern geht trotzdem.
// Bewusst: keine Rechtschreib-Wörterbücher und kein Font Awesome nachladen
// (Icons = Bootstrap Icons, Rechtschreibprüfung = die des Browsers).
function bindMarkdownEditor(textarea) {
    if (typeof window.EasyMDE !== 'function') {
        return;
    }
    const E = window.EasyMDE;
    // noDisable: in der Vorschau sperrt EasyMDE alle Knöpfe ohne dieses Flag —
    // der Vorschau-Knopf selbst muss klickbar bleiben, sonst kommt man nicht zurück
    const knopf = function (name, action, icon, title, noDisable) {
        return { name: name, action: action, className: 'bi ' + icon, title: title, noDisable: !!noDisable };
    };
    // Macht die markierten Zeilen zu Checklisten-Punkten. Eine Markierung, die am
    // Anfang der Folgezeile endet (ganze Zeilen markiert), schließt diese nicht ein;
    // vorhandene Aufzählungszeichen werden ersetzt statt verdoppelt.
    const checkliste = function (editor) {
        const cm = editor.codemirror;
        const von = cm.getCursor('from');
        const bis = cm.getCursor('to');
        const letzte = (bis.ch === 0 && bis.line > von.line) ? bis.line - 1 : bis.line;
        cm.operation(function () {
            for (let zeile = von.line; zeile <= letzte; zeile++) {
                const text = cm.getLine(zeile);
                const praefix = text.match(/^(\s*)(?:[-*+]\s+(?:\[([ xX])\]\s+)?)?/);
                const haken = (praefix[2] || ' ').trim() === '' ? ' ' : 'x';
                cm.replaceRange(praefix[1] + '- [' + haken + '] ',
                    { line: zeile, ch: 0 }, { line: zeile, ch: praefix[0].length });
            }
        });
        cm.focus();
    };
    // Vorschau wie der Server rendern (HandbuchMarkdown: html_input = escape):
    // rohes HTML erscheint als Text, wird nie ausgeführt.
    const escapeHtml = function (text) {
        return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    };

    new E({
        element: textarea,
        forceSync: true,
        spellChecker: false,
        nativeSpellcheck: true,
        inputStyle: 'contenteditable',
        autoDownloadFontAwesome: false,
        status: false,
        minHeight: '360px',
        previewClass: ['editor-preview', 'handbuch-text'],
        renderingConfig: {
            singleLineBreaks: false, // wie CommonMark: einfacher Zeilenumbruch = Leerzeichen
            markedOptions: {
                walkTokens: function (token) {
                    if (token.type === 'html') {
                        token.text = escapeHtml(token.text);
                    }
                }
            }
        },
        toolbar: [
            knopf('bold', E.toggleBold, 'bi-type-bold', 'Fett'),
            knopf('italic', E.toggleItalic, 'bi-type-italic', 'Kursiv'),
            knopf('heading', E.toggleHeading3, 'bi-type-h3', 'Zwischenüberschrift'),
            '|',
            knopf('unordered-list', E.toggleUnorderedList, 'bi-list-ul', 'Liste'),
            knopf('ordered-list', E.toggleOrderedList, 'bi-list-ol', 'Nummerierte Liste'),
            knopf('checklist', checkliste, 'bi-check2-square', 'Checkliste'),
            '|',
            knopf('link', E.drawLink, 'bi-link-45deg', 'Link'),
            // Name wird zur CSS-Klasse des Knopfs — "table" kollidiert mit Bootstraps .table
            knopf('tabelle', E.drawTable, 'bi-table', 'Tabelle'),
            '|',
            knopf('preview', E.togglePreview, 'bi-eye', 'Vorschau', true)
        ]
    });
}

// ===== Darkmode-Umschalter =====

// Icon/aria-pressed aller .js-theme-toggle-Buttons an den aktuellen Theme-Wert angleichen
// (main.php hat zwei Instanzen: Sidebar + mobile Topbar)
function syncThemeToggleIcons(theme) {
    document.querySelectorAll('.js-theme-toggle').forEach(function (button) {
        const icon = button.querySelector('.bi');
        icon.classList.toggle('bi-moon-stars', theme !== 'dark');
        icon.classList.toggle('bi-sun', theme === 'dark');
        button.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
    });
}

function setTheme(theme) {
    document.documentElement.setAttribute('data-bs-theme', theme);
    localStorage.setItem('vdst-theme', theme);
    syncThemeToggleIcons(theme);
}

function bindThemeToggle(button) {
    button.addEventListener('click', function () {
        const current = document.documentElement.getAttribute('data-bs-theme');
        setTheme(current === 'dark' ? 'light' : 'dark');
    });
}

document.addEventListener('DOMContentLoaded', function () {
    // Flash-Messages nach 5 Sekunden automatisch ausblenden.
    // Opt-IN über .js-auto-dismiss (gesetzt an den Flash-Bannern in
    // layouts/main.php) — vorher war es ein Opt-out, das auch die statischen
    // Info-/Hilfe-Boxen der Views erwischte: die sind ebenfalls .alert und
    // dürfen NICHT verschwinden (Issue #103).
    document.querySelectorAll('.alert.js-auto-dismiss').forEach(function (alert) {
        setTimeout(function () {
            if (alert && alert.parentNode && window.bootstrap) {
                new bootstrap.Alert(alert).close();
            }
        }, 5000);
    });

    // Gemeinsame Verhaltensweisen per Klasse binden (vorher pro View dupliziert)
    document.querySelectorAll('input.js-betrag-format').forEach(bindBetragFormat);
    document.querySelectorAll('select.js-autosubmit').forEach(bindAutoSubmit);
    document.querySelectorAll('select.js-ah-kategorie-schalter').forEach(bindAhKategorieSchalter);
    document.querySelectorAll('textarea.js-markdown-editor').forEach(bindMarkdownEditor);
    document.querySelectorAll('.js-drucken').forEach(function (button) {
        button.addEventListener('click', function () { window.print(); });
    });
    document.querySelectorAll('.js-theme-toggle').forEach(bindThemeToggle);
    syncThemeToggleIcons(document.documentElement.getAttribute('data-bs-theme'));

    initializeExportFeedback();
});
