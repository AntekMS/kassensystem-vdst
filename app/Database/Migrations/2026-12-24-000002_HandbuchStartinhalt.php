<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Startinhalt des Kassenwart-Handbuchs (Issue #117)
 *
 * Spielt die ersten Kapitel EINMALIG ein — nur wenn handbuch_kapitel leer ist.
 * Danach gehört der Text dem Kassenwart (Bearbeitung im System); spätere
 * Migrationen dürfen ihn NICHT überschreiben. Inhalt bewusst eingefroren hier
 * in der Migration (nicht an lebenden App-Code gekoppelt).
 *
 * Konvention: Kapiteltitel = h2 der Handbuch-Seite, Zwischenüberschriften im
 * Text daher ab `###`. App-Links als `/pfad` (werden über site_url() aufgelöst).
 */
class HandbuchStartinhalt extends Migration
{
    public function up()
    {
        if ($this->db->table('handbuch_kapitel')->countAllResults() > 0) {
            return;
        }

        $jetzt = date('Y-m-d H:i:s');
        $zeilen = [];
        foreach (self::kapitel() as $index => [$slug, $titel, $inhalt]) {
            $zeilen[] = [
                'slug' => $slug,
                'titel' => $titel,
                'inhalt' => $inhalt,
                'sortierung' => ($index + 1) * 10,
                'created_at' => $jetzt,
                'updated_at' => $jetzt,
            ];
        }

        $this->db->table('handbuch_kapitel')->insertBatch($zeilen);
    }

    public function down()
    {
        // Nur die unveränderten Startkapitel wieder entfernen — Kassenwart-Änderungen bleiben
        foreach (self::kapitel() as [$slug, $titel, $inhalt]) {
            $this->db->table('handbuch_kapitel')
                ->where('slug', $slug)
                ->where('titel', $titel)
                ->where('inhalt', $inhalt)
                ->delete();
        }
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private static function kapitel(): array
    {
        return [
            ['einstieg', 'Einstieg: Wofür das Kassensystem da ist', <<<'MD'
Willkommen im Amt! Dieses Handbuch erklärt dir, **welche Aufgaben du als Kassenwart hast** und **wie du sie mit dem Kassensystem erledigst**. Es ist für dich und alle, die nach dir kommen – wenn du etwas Neues lernst oder etwas nicht mehr stimmt, ergänze es (siehe Kapitel [Dieses Handbuch bearbeiten](#handbuch-bearbeiten)).

### Was das System macht

- **Kassenbuch** mit drei Konten: *Aktivenkasse*, *Getränkekasse* und *Barkasse*. Jede Einnahme und Ausgabe ist eine Buchung.
- **Belege** sammeln: jede Rechnung/Quittung wird als Datei (Foto oder PDF) hochgeladen und bekommt automatisch eine Belegnummer (`JJJJ-MM-TT-NNN`, aus dem Rechnungsdatum).
- **Abrechnungen** an den **AH²-Bund** und den **Heimverein (HV)**: dort reichst du die Ausgaben ein, die sie dem Bund erstatten.
- **Schulden** der Aktiven nachhalten – vor allem die monatliche **Getränkerechnung**.
- **Inventur**: der aktuelle Bestand des Kassenwarts für den Convent.

### Anmelden

Es gibt **ein** Passwort für das System (du bekommst es von deinem Vorgänger). Die Anmeldung gilt 8 Stunden, danach musst du dich neu anmelden. Abmelden geht unten in der Seitenleiste.

### Einmalig zum Amtsantritt

1. Lass dir von deinem Vorgänger Passwort, Bankzugang und offene Punkte übergeben.
2. Prüfe das [Personen-Register](/schulden/personen): Sind alle Aktiven mit Vor-, Nachname und **E-Mail-Adresse** eingetragen? Die Adressen brauchst du, um Rechnungen zu verschicken.
3. Schau dir unter [Muster & Vorlagen](/muster) an, wie die Dokumente aussehen, die das System erzeugt.
4. Lies einmal das Kapitel [Der Monat auf einen Blick](#monatsablauf).
MD],
            ['monatsablauf', 'Der Monat auf einen Blick', <<<'MD'
Die meisten Aufgaben folgen dem Monat; dazu kommt die Inventur zu jedem Convent. Diese Checkliste kannst du ausdrucken (Knopf *Drucken / als PDF* oben auf der Handbuch-Seite).

### Zu jedem Convent

- [ ] Bis zum Convent-Tag alle Belege und Kontobewegungen eingeben
- [ ] Am Convent-Tag die [Inventur](/inventur) als PDF herunterladen
- [ ] Auf dem Convent die Kassenstände und die Inventur vorlegen

### Laufend im Monat

- [ ] Jeden Beleg sofort [erfassen](/belege/create) (Foto/PDF hochladen, Kategorie wählen)
- [ ] Jede Kontobewegung im [Kassenbuch](/buchungen) buchen
- [ ] Belege den offenen Abrechnungen zuordnen ([AH²](/abrechnungen/ah), [HV](/abrechnungen/hv))

### Zum Monatsende

- [ ] AH²- und HV-Abrechnung des Monats prüfen, exportieren und einreichen
- [ ] Status der Abrechnungen pflegen (eingereicht → bezahlt, sobald das Geld da ist)

### Sobald die Getränkeliste kommt

Normalerweise am Monatsende – wann der Getränkewart die Liste eben schickt.

- [ ] Getränkerechnung [importieren](/schulden/import)
- [ ] Rechnungen als PDF an die Aktiven verteilen, Übersicht aushängen
- [ ] Eingehende Zahlungen als „Beglichen“ markieren
MD],
            ['convent', 'Zu jedem Convent: Inventur vorlegen', <<<'MD'
Zu **jedem Convent** legst du die **Kassenstände** und die **Inventur** vor. Der Convent hat keinen festen Termin – die Inventur zeigt deshalb einfach den Stand am Convent-Tag.

### Was die Inventur zeigt

Die Seite [Inventur](/inventur) zeigt den *aktuellen Bestand des Kassenwarts*:

- **Kassenbestand** – die Salden von Aktivenkasse, Getränkekasse und Barkasse (aus dem Kassenbuch)
- **+ Forderungen** – was andere dem Verein schulden (z.B. offene Getränkerechnungen, eingereichte Abrechnungen bei AH²-Bund/Heimverein)
- **− Verbindlichkeiten** – was der Verein anderen schuldet (z.B. Auslagen, die du noch erstatten musst)

### Wichtig: Die Inventur ist immer „jetzt“

Die Inventur rechnet immer mit dem **heutigen Stand** – es gibt keinen Stichtag, und sie lässt sich nicht nachträglich für einen früheren Tag ausrechnen. Deshalb:

> Gib **bis zum Convent alles ein**, was bis dahin passiert ist, und lade die Inventur **am Convent-Tag** als PDF herunter. Dieses PDF legst du vor – und hebst es auf, denn später kannst du genau diesen Stand nicht mehr abrufen.

Auf der Inventur-Seite gibt es dafür zwei Downloads: **Excel** und **PDF**.

### Vor dem Convent prüfen

- Sind alle Belege erfasst und alle Kontobewegungen gebucht? Vergleiche die Salden im [Kassenbuch](/buchungen) mit dem Kontoauszug bzw. dem Bargeld.
- Stimmt der Status der Abrechnungen (eingereicht/bezahlt)?
- Sind eingegangene Getränke-Zahlungen als „Beglichen“ markiert?
MD],
            ['belege-kassenbuch', 'Laufend: Belege und Kassenbuch', <<<'MD'
Im Lauf des Monats bekommst du Belege (Kassenbons, Rechnungen, Quittungen). **Jeder Beleg kommt ins System**, am besten sofort.

### Beleg erfassen

[Neuen Beleg erfassen](/belege/create):

1. **Datei** hochladen (Foto oder PDF, max. 10 MB).
2. **Rechnungsdatum** – das Datum auf dem Beleg. Daraus entsteht die Belegnummer.
3. **Betrag** – mit Komma, z.B. `12,50`.
4. **Lieferant** – wo gekauft wurde (Rewe, Amazon, …).
5. **Kategorie** – entscheidet, in welche Abrechnung der Beleg darf:
   - *AH² berechtigt* → kommt in die AH²-Abrechnung. Dann zusätzlich die **AH²-Ausgabenkategorie** wählen (Stiftungsfest, Thomastag, Interkorporatives, …).
   - *HV berechtigt* → kommt in die HV-Abrechnung.
   - *Normal* → wird von niemandem erstattet.
6. **Erstattung an** – nur ausfüllen, wenn jemand den Betrag **aus eigener Tasche ausgelegt** hat. Dann legt das System automatisch eine Verbindlichkeit an: der Verein schuldet dieser Person das Geld.
7. **Beschreibung** – wofür war die Ausgabe? (Die Beschreibung steht später in der Abrechnung.)

### Buchung im Kassenbuch

Jede Bewegung auf einem der drei Konten ist eine [Buchung](/buchungen/create): Datum, Konto, **Ausgabe** oder **Einnahme**, Betrag, Beschreibung.

- Zu einer Buchung kannst du einen **Beleg zuordnen** – einen schon erfassten auswählen oder direkt einen neuen hochladen.
- **Schuld ausgleichen**: Zahlt jemand Schulden zurück (Einnahme) oder bekommt eine Auslage erstattet (Ausgabe), trag die Person hier ein. Das System verrechnet die Zahlung dann in der Schuldenliste.

### Belege finden

Die [Belegliste](/belege) hat Suche und Filter (Datum, Kategorie, Status, Betrag) und lässt sich als Excel oder Komplett-ZIP (Excel + alle Belegdateien) exportieren.

### Beleg-Status

`Erfasst` → `In Abrechnung` → `Abgerechnet` → `Bezahlt`. Nur Belege im Status **Erfasst** lassen sich noch bearbeiten.
MD],
            ['abrechnungen', 'AH²- und HV-Abrechnung', <<<'MD'
Aus den berechtigten Belegen eines Monats erstellst du je eine Abrechnung für den **AH²-Bund** und für den **Heimverein (HV)** und reichst sie dort ein. Beide funktionieren gleich; die HV-Abrechnung hat zusätzlich ein Feld **Begründung**.

### 1. Abrechnung anlegen

Unter [AH² Abrechnungen](/abrechnungen/ah) bzw. [HV Abrechnungen](/abrechnungen/hv) → *Neue Abrechnung*: Monat wählen, optional Titel und Notizen. Mit dem Häkchen **„Alle verfügbaren Belege direkt übernehmen“** landen alle passenden Belege sofort in der Abrechnung.

Pro Monat gibt es je Bund genau eine Abrechnung.

### 2. Belege zuordnen

In der Abrechnung über *Belege verwalten* weitere Belege hinzufügen oder entfernen („Alle hinzufügen“ übernimmt alles Verfügbare). Die Gesamtsumme rechnet das System selbst.

Bei AH² zeigt die Vorschau **„Ausgaben nach Kategorie“**. Fehlt bei einem Beleg die Ausgabenkategorie, kannst du sie dort direkt nachtragen.

### 3. Exportieren

In der Vorschau der Abrechnung gibt es:

- **PDF** – die Abrechnung als VDSt-Dokument
- **Excel** – die Abrechnung als Tabelle
- **Komplett-ZIP** – Excel + alle Belegdateien
- **ZIP für E-Mail** – wie das Komplett-ZIP, aber mit verkleinerten Belegen, damit der Anhang nicht zu groß wird

Die Abrechnung verschickst du aus deinem eigenen Postfach – am einfachsten mit dem **ZIP für E-Mail** als Anhang.

### 4. Einreichen und Status pflegen

Schick die Abrechnung an den AH²-Bund bzw. den Heimverein und setze dann in der Vorschau den **Status**:

| Status | Bedeutung |
|---|---|
| Entwurf | noch in Arbeit |
| Ausstehend | fertig, aber noch nicht abgeschickt |
| Eingereicht | abgeschickt – ab jetzt ist die Abrechnung gesperrt, und das System legt eine **Forderung** gegen AH²-Bund bzw. Heimverein an |
| Bezahlt | das Geld ist eingegangen – die Forderung wird ausgeglichen |

Eingereichte und bezahlte Abrechnungen lassen sich nicht mehr verändern. Musst du doch noch etwas ändern, setz den Status zurück.
MD],
            ['getraenkerechnung', 'Getränkerechnung abrechnen', <<<'MD'
Normalerweise am Monatsende (oder wann der Getränkewart sie eben schickt) bekommst du die **Getränkeliste als Excel**. Daraus werden die Rechnungen an die Leute.

### 1. Importieren

[Getränkerechnung importieren](/schulden/import): Excel hochladen. Den Monat erkennt das System aus dem Dateinamen (z.B. `GetraenkeNovember2025.xlsx`); umfasst die Liste mehrere Monate, gib einen Zeitraum an.

Es folgt eine **Vorschau**:

- Pro Person der Betrag (und, wenn erkennbar, welche Getränke).
- Nachnamen, die im [Personen-Register](/schulden/personen) eindeutig sind, ordnet das System selbst zu. Bei doppelten oder unbekannten Nachnamen wählst du die Person aus – oder übernimmst sie als Gast.
- Die Beträge für **Coleur & Bund** werden als zwei PDF-Rechnungen automatisch als Belege in die offene AH²-Abrechnung übernommen.

Erst mit *Import bestätigen* werden die Forderungen angelegt. Achtung: einen Monat nicht zweimal importieren – die Vorschau warnt dich.

### 2. Rechnungen verteilen

Nach dem Import landest du auf der **Versand-Seite**. Dort gibt es je Person eine fertige PDF-Rechnung (Knopf *Vorschau*) und die **Übersicht als PDF** für den Aushang.

> **Derzeit funktioniert der E-Mail-Versand aus dem System nicht.** Verteil die Rechnungen deshalb selbst: je Person über *Vorschau* die PDF öffnen, herunterladen und aus deinem eigenen Postfach (oder per Messenger) schicken. Die Übersicht hängst du aus.

Sobald der E-Mail-Versand wieder geht: E-Mail-Adressen prüfen (fehlende direkt eintragen – sie werden gespeichert), Rückmelde-Frist prüfen, dann *Rechnungen verschicken*. Bereits verschickte Rechnungen sind markiert.

### 3. Zahlungen verbuchen

Zahlt jemand seine Getränke, gibt es zwei Wege:

- **Bar oder per Überweisung aufs Konto:** Buchung im Kassenbuch mit *Schuld ausgleichen* (siehe [Belege und Kassenbuch](#belege-kassenbuch)).
- **Schnell:** in der [Schuldenliste](/schulden) bei der Person **„Beglichen“** klicken – das gleicht die gesamte offene Getränkeforderung aus. Ein Klick auf „Rückgängig“ nimmt es zurück. Mit „Alle Getränke begleichen“ geht das für alle auf einmal (z.B. nach dem Lastschrifteinzug).

### Getränkestopp

Ab **50 €** offenen Getränkeschulden zeigt die Schuldenliste bei der Person ein **Getränkestopp**-Badge.
MD],
            ['schulden', 'Schulden, Rechnungen und Personen', <<<'MD'
### Schuldenliste

Die [Schuldenliste](/schulden) zeigt pro Person, was offen ist:

- **Forderung** – die Person schuldet dem Verein Geld (z.B. Getränke).
- **Verbindlichkeit** – der Verein schuldet der Person Geld (z.B. eine Auslage).

Die beiden werden **nie gegeneinander verrechnet**. Rückzahlungen stehen als **negativer Betrag** (grün) in der Liste. Mit Suche, Status-Filter und Sortierung findest du schnell, wer noch offen ist. Ein Klick auf den Namen öffnet die Detailseite mit allen Einträgen.

Einträge, die automatisch entstanden sind (aus Belegen, Abrechnungen oder Buchungen), sind gesperrt – du änderst sie über ihre Quelle.

### Eigenen Eintrag anlegen

[Neuer Eintrag](/schulden/create) für alles, was nicht automatisch entsteht – z.B. eine Spende, die noch aussteht, oder eine einzelne Getränkeforderung, die beim Import gefehlt hat.

### Allgemeine Rechnung

Auf der Detailseite einer Person kannst du eine **Rechnung über alle offenen Forderungen** als PDF ansehen und herunterladen – inklusive der Bankverbindung für die Überweisung. Für eine einzelne Forderung gibt es den Link *Rechnung* in der jeweiligen Zeile. Solange der E-Mail-Versand aus dem System nicht funktioniert, schickst du die PDF selbst.

### Personen-Register

Im [Personen-Register](/schulden/personen) stehen alle Aktiven mit Vorname, Nachname und E-Mail. Halte es aktuell, wenn jemand dazukommt oder geht – der Getränke-Import und der Rechnungsversand bauen darauf auf.
MD],
            ['haeufige-fragen', 'Häufige Fragen', <<<'MD'
**Ich kann einen Beleg nicht bearbeiten.**
Er steckt schon in einer Abrechnung. Nur Belege im Status *Erfasst* sind bearbeitbar. Nimm ihn erst aus der Abrechnung heraus (geht nur, solange die Abrechnung nicht eingereicht ist).

**Ein Beleg taucht in der Abrechnung nicht zur Auswahl auf.**
Prüfe die Kategorie: In die AH²-Abrechnung kommen nur *AH² berechtigte*, in die HV-Abrechnung nur *HV berechtigte* Belege. Und ein Beleg kann nur in einer Abrechnung sein.

**Ich kann einen Schulden-Eintrag nicht ändern.**
Er ist automatisch entstanden (aus einem Beleg, einer Abrechnung oder einer Buchung). Ändere die Quelle – der Eintrag passt sich an.

**Die Rechnungen lassen sich nicht per E-Mail verschicken.**
Der E-Mail-Versand aus dem System funktioniert derzeit nicht. Lade die Rechnungen als PDF herunter und schick sie selbst (siehe [Getränkerechnung abrechnen](#getraenkerechnung)). Adressen kannst du trotzdem speichern. Wenn der Versand wieder geht und es bei einer Person trotzdem nicht klappt: Fehlt dort die E-Mail-Adresse?

**Wie sieht eine Rechnung beim Empfänger aus?**
Unter [Muster & Vorlagen](/muster) siehst du jedes Dokument mit Beispieldaten.

**Wie sichere ich die Daten?**
Das System wird auf dem Server automatisch gesichert. Für eigene Unterlagen kannst du Belege, Kassenbuch und Abrechnungen jederzeit als Excel/ZIP exportieren.
MD],
            ['handbuch-bearbeiten', 'Dieses Handbuch bearbeiten', <<<'MD'
Das Handbuch gehört dir und deinen Nachfolgern. Wenn etwas fehlt oder nicht mehr stimmt: ändere es.

- **Bearbeiten**: Stift-Symbol neben dem Kapiteltitel. Die Werkzeugleiste hilft beim Formatieren (fett, Überschrift, Liste, Checkliste, Link, Tabelle); das Auge-Symbol zeigt eine Vorschau.
- **Neues Kapitel**: Knopf oben auf der Handbuch-Seite – z.B. für Amtsübergabe, Kassenprüfung oder Bank.
- **Reihenfolge**: Pfeile neben dem Kapiteltitel.
- **Frühere Stände**: Über *Versionen* siehst du die letzten 20 Stände eines Kapitels und kannst jeden wiederherstellen. Es geht also nichts verloren, wenn du dich vertippst.

### Ein paar Formatierungs-Tipps

- Zwischenüberschriften im Kapitel mit `###` beginnen.
- Links auf Seiten im System als `/pfad` schreiben, z.B. `[Beleg erfassen](/belege/create)`.
- Links auf ein anderes Kapitel mit `#`, z.B. `[Getränkerechnung](#getraenkerechnung)`.
- Checklisten mit `- [ ] Aufgabe`.
MD],
        ];
    }
}
