<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

/**
 * Handbuch im System (Issue #117)
 *
 * handbuch_kapitel: Markdown-Kapitel des Kassenwart-Handbuchs, im System
 * bearbeitbar. slug ist nach dem Anlegen fest (Anker /handbuch#slug).
 * handbuch_versionen: abgelöste Stände je Kapitel (die letzten 20 bleiben,
 * siehe HandbuchVersionModel::BEHALTEN), FK-Cascade beim Löschen des Kapitels.
 */
class CreateHandbuch extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'slug' => ['type' => 'VARCHAR', 'constraint' => '80'],
            'titel' => ['type' => 'VARCHAR', 'constraint' => '150'],
            'inhalt' => ['type' => 'MEDIUMTEXT', 'null' => true],
            'sortierung' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true, 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('slug');
        $this->forge->addKey('sortierung');
        $this->forge->createTable('handbuch_kapitel', true);

        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'kapitel_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'titel' => ['type' => 'VARCHAR', 'constraint' => '150'],
            'inhalt' => ['type' => 'MEDIUMTEXT', 'null' => true],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true, 'default' => new RawSql('CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('kapitel_id');
        $this->forge->createTable('handbuch_versionen', true);

        $this->db->query('ALTER TABLE handbuch_versionen ADD CONSTRAINT fk_handbuch_versionen_kapitel
            FOREIGN KEY (kapitel_id) REFERENCES handbuch_kapitel(id) ON DELETE CASCADE');
    }

    public function down()
    {
        $this->forge->dropTable('handbuch_versionen', true);
        $this->forge->dropTable('handbuch_kapitel', true);
    }
}
