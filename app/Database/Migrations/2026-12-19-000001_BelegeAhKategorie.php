<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * AH²-Ausgabenkategorie je Beleg (Issue #109)
 *
 * Der AH²-Bund möchte die Ausgaben nach Kategorien aufgeschlüsselt sehen
 * (Erstellung Semesterprogramme, Stiftungsfest, Thomastag, …). Neue Spalte
 * belege.ah_kategorie — nur bei kategorie = 'ah_berechtigt' gefüllt, sonst
 * NULL. Bewusst VARCHAR statt ENUM: die Whitelist lebt in
 * ah_kategorie_optionen() (label_helper), neue Kategorien brauchen so keine
 * Migration.
 *
 * Backfill: nur der eindeutige Fall — die vom Getränke-Import erzeugten
 * Coleur-Belege („Getränkerechnung … – Coleur") sind laut Issue
 * „Interkorporatives". Alle anderen AH²-Altbelege bleiben NULL („Ohne
 * Kategorie") und lassen sich in der Abrechnungs-Vorschau nachtragen.
 * Selbstständig, kein Zugriff auf lebenden App-Code.
 */
class BelegeAhKategorie extends Migration
{
    public function up()
    {
        $this->forge->addColumn('belege', [
            'ah_kategorie' => [
                'type' => 'VARCHAR',
                'constraint' => 40,
                'null' => true,
                'after' => 'kategorie',
                'comment' => 'AH²-Ausgabenkategorie (Issue #109), nur bei ah_berechtigt',
            ],
        ]);

        $this->db->query(
            "UPDATE belege SET ah_kategorie = 'interkorporativ'
             WHERE kategorie = 'ah_berechtigt'
               AND beschreibung LIKE 'Getränkerechnung % – Coleur'"
        );
    }

    public function down()
    {
        $this->forge->dropColumn('belege', 'ah_kategorie');
    }
}
