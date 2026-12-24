# Handbuch im System (Issue #117) – Design

## Intent
Jeder künftige Kassenwart soll im Kassensystem selbst nachlesen können, **welche Aufgaben
das Amt hat** und **wie er sie mit dem System erledigt** – ohne Vorwissen, ohne Entwickler.
Das Amt wechselt; das Handbuch ist das Gedächtnis zwischen den Amtsinhabern. Deshalb muss
der Kassenwart es **im System bearbeiten** können (ergänzen, korrigieren, eigene Kapitel
wie „Amtsübergabe" anlegen).

## Ziele
- Neuer Navigationspunkt „Handbuch" (Sidebar, Icon `bi-book`, nach „Muster & Vorlagen").
- Lesen: eine Seite `/handbuch` mit allen Kapiteln untereinander, Inhaltsverzeichnis oben,
  Anker je Kapitel (`#<slug>`). Druckbar über den Browser („Drucken / als PDF speichern"-
  Button → `window.print()`, Print-CSS blendet Sidebar/Topbar/Bearbeiten-Knöpfe aus) –
  damit gibt es die Übergabe-Version ohne eigenes PDF-Template.
- Bearbeiten: je Kapitel „Bearbeiten" → Markdown-Editor mit Werkzeugleiste (Fett,
  Überschrift, Liste, Checkliste, Link, Tabelle) und Vorschau. Kapitel anlegen, löschen
  (POST + JS-Confirm), nach oben/unten verschieben.
- Versionen: jedes Speichern legt den vorherigen Stand ab; je Kapitel die Liste der
  letzten Stände mit Datum, Ansicht und „Wiederherstellen".
- Startinhalt (von uns geschrieben, einmalig per Migration eingespielt), entlang des
  Kassenwart-Monats:
  1. **Einstieg** – wofür das System da ist, die drei Konten, Anmeldung, einmalige
     Einrichtung (Personen-Register mit E-Mail-Adressen).
  2. **Monatsablauf auf einen Blick** – Checkliste (GFM-Tasklist).
  3. **Zu jedem Convent** (kein fester Termin) – Kassenstände und Inventur vorlegen
     (Inventur-Seite, PDF/Excel). Die Inventur hat keinen Stichtag, sie zeigt den Stand
     am Convent-Tag → vorher alles eingeben, am Convent-Tag als PDF sichern und aufheben.
  4. **Laufend: Belege & Kassenbuch** – Beleg erfassen, Kategorie AH²/HV, AH²-
     Ausgabenkategorie, „Erstattung an", Buchung anlegen.
  5. **AH²- und HV-Abrechnung** – Belege zuordnen, exportieren (PDF/Excel/„ZIP für
     E-Mail"), einreichen, Status eingereicht → bezahlt; automatische Forderung gegen
     AH²-Bund/Heimverein.
  6. **Getränkerechnung** – sobald der Getränkewart die Liste schickt: Import, Namen
     zuordnen, Rechnungen als PDF verteilen (E-Mail-Versand aus dem System
     funktioniert derzeit nicht → PDF je Person herunterladen und selbst schicken), Aushang-Übersicht, Zahlungen „Beglichen", Getränkestopp.
  7. **Nachschlagen** – Schuldenliste, allgemeine Rechnung, Muster & Vorlagen, häufige
     Fragen („Beleg lässt sich nicht bearbeiten" → steckt in einer Abrechnung).
  Jeder Schritt verlinkt direkt auf die passende Seite im System.

## Nicht-Ziele
- Kontext-Links von jeder Seite ins passende Kapitel (möglicher Folgeschritt).
- Stichtags-Inventur (die Inventur wird zu jedem Convent mit dem Tagesstand vorgelegt).
- Admin-/Server-Themen (Deploy, Backup, `.env`) – bleiben in `README.md`/`docs/`.
- Bilder/Screenshots-Upload im Handbuch.
- Mehrbenutzer-Bearbeitung, Konfliktbehandlung, Rechte (ein Kassenwart, ein Passwort).

## Anti-Ziele
- **Kein XSS-Einfallstor**: eingegebenes HTML wird nie roh ausgegeben.
- Keine Abhängigkeit von Diensten außerhalb der bestehenden CDN-Praxis
  (Editor darf keine Wörterbücher/Font-Awesome nachladen).
- Kein Entwickler-Update, das Kassenwart-Änderungen stillschweigend überschreibt.

## Constraints
- CodeIgniter 4 / MySQL 8, alles im Container; Design-System `app.css` als einzige
  Theme-Quelle (keine `<style>`-Blöcke; Editor-CSS per `<link>` in `renderSection('styles')`),
  Darkmode muss funktionieren, eine rote Primäraktion pro Seite, `esc()` überall,
  destruktive Aktionen nur per POST mit `csrf_field()`.
- Links im Markdown werden als App-Pfade geschrieben (`/belege/create`) und müssen auch
  im Non-Rewrite-Betrieb (`/index.php/…`) funktionieren.
- Migrationen nicht an lebenden App-Code koppeln: Startinhalt steht eingefroren in der
  Migration selbst.
- Datenbank wird von `backup.sh` komplett gedumpt → Handbuch ist automatisch gesichert.

## Approaches
- **A) Kapitel in der DB, Markdown + Werkzeugleisten-Editor** – gewählt. Laienfreundlich
  durch Toolbar/Vorschau, sicher durch serverseitiges Markdown-Rendering mit
  escaptem HTML, eine neue PHP-Abhängigkeit (`league/commonmark`) + EasyMDE per CDN.
  Nachteil: nach dem Einspielen gehört der Text dem Kassenwart; spätere
  Funktionsänderungen aktualisieren ihn nicht automatisch.
- B) WYSIWYG-Editor (HTML speichern) – verworfen: braucht HTML-Sanitizer (HTMLPurifier),
  mehr Angriffsfläche, kaum Mehrwert gegenüber A mit Toolbar.
- C) Grundtext im Repo + DB-Überlagerung mit „Auf Standard zurücksetzen" – verworfen:
  löst das Veralten, ist für die Vereinsgröße aber zu komplex.
- Antek hat **A** gewählt. Gegen das Veralten: Regel in `CLAUDE.md` – wer eine sichtbare
  Funktion ändert, nennt im Changelog-Eintrag das betroffene Handbuch-Kapitel, damit der
  Kassenwart es nachziehen kann.

## Datenmodell (Entscheidung)
- `handbuch_kapitel`: `id`, `slug` (VARCHAR 80, UNIQUE, beim Anlegen aus dem Titel
  erzeugt, danach fest – Anker bleiben stabil), `titel` (VARCHAR 150, Pflicht),
  `inhalt` (MEDIUMTEXT, Markdown), `sortierung` (INT), `created_at`, `updated_at`.
- `handbuch_versionen`: `id`, `kapitel_id` (FK, ON DELETE CASCADE), `titel`, `inhalt`,
  `created_at` (= Zeitpunkt, an dem dieser Stand abgelöst wurde). Pro Kapitel werden die
  letzten 20 Versionen behalten, ältere beim Speichern entfernt.
- Wiederherstellen = alter Stand wird als neuer aktueller Stand gespeichert (der bisherige
  landet dabei selbst in den Versionen – nichts geht verloren).
- Speichern ohne Änderung legt keine Version an.

## Rendering (Entscheidung)
- Eigene Library (z.B. `App\Libraries\HandbuchMarkdown::render(string, callable $url)`),
  pure und DB-los testbar: `league/commonmark` `GithubFlavoredMarkdownConverter`
  (Tabellen, Tasklisten) mit `html_input => 'escape'`, `allow_unsafe_links => false`.
- App-Pfade (`href` beginnt mit genau einem `/`) werden über `site_url()` aufgelöst;
  externe Links bekommen `rel="noopener"` + `target="_blank"`.
- Überschriften im Kapitel beginnen bei `###` (Kapiteltitel ist `h2` der Seite) – der
  Renderer verschiebt Ebenen nicht, der Startinhalt hält sich daran.

## Editor (Entscheidung)
- EasyMDE (feste Version per jsDelivr, z.B. 2.18.0) auf der Bearbeiten-Seite, Konfig:
  `spellChecker: false`, `nativeSpellcheck: true`, `autoDownloadFontAwesome: false`,
  Toolbar-Icons als Bootstrap-Icons-Klassen, `status: false`. Vorschau clientseitig
  (EasyMDE/marked) – kleine Abweichungen zum Server-Rendering sind akzeptiert.
- Ohne JS bleibt ein normales Textfeld (progressive enhancement).
- Darkmode-Overrides für EasyMDE/CodeMirror in `app.css` über bestehende Tokens.
- Ein-/Ausbindung über eine CSS-Klasse (`js-markdown-editor`) in `app.js`, nicht inline;
  Cache-Buster von `app.css`/`app.js` hochzählen.

## Routen (Vorschlag)
`GET handbuch`, `GET handbuch/create`, `POST handbuch/store`, `GET handbuch/edit/{id}`,
`POST handbuch/update/{id}`, `POST handbuch/delete/{id}`, `POST handbuch/move/{id}`
(`richtung=hoch|runter`), `GET handbuch/versionen/{id}`, `POST handbuch/restore/{versionId}`.
Alle hinter dem bestehenden Auth-Filter. Controller `HandbuchController`, Models
`HandbuchKapitelModel`, `HandbuchVersionModel`.

## Pflege & Doku
- `CHANGELOG.md` `[Unreleased]` → `### Added`.
- `CLAUDE.md`: Architektur-Abschnitt „Handbuch", Testliste, Regel „betroffenes
  Handbuch-Kapitel im Changelog nennen"; `README.md` Funktionsliste.
- Tests: Rendering (XSS: `<script>` escaped, `javascript:`-Link entfernt, App-Pfad
  → `site_url`, Taskliste), Slug-Erzeugung inkl. Kollision (`-2`), Versions-Pruning
  und Verschiebe-Logik als pure Seams.

## Dem Builder überlassen
- Genaue Formulierung des Startinhalts (Inhalt aus dem Code ableiten, Monatsablauf wie
  oben; Unsicheres knapp halten – der Kassenwart korrigiert im Editor).
- Layout-Details der Seiten (Inhaltsverzeichnis als Liste oder Sticky-Spalte ab lg).
- Ob der Migration-Seed nur bei leerer Tabelle einfügt (empfohlen: ja).

## Meine Annahmen (bitte prüfen)
- „Abrechnen" von AH²/HV = Abrechnung exportieren und an Bund bzw. Heimverein schicken,
  Status auf eingereicht; bei Zahlungseingang bezahlt. Kann im Editor korrigiert werden.
- Themen außerhalb des Monats (Amtsübergabe, Kassenprüfung, Bank/Lastschrift) schreiben wir
  nicht vor – der Kassenwart legt sie bei Bedarf als eigene Kapitel an.
