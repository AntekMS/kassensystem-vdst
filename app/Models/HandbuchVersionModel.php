<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * HandbuchVersionModel - frühere Stände der Handbuch-Kapitel (Issue #117)
 *
 * Eine Zeile = ein Stand, der beim Speichern abgelöst wurde (`created_at` =
 * Zeitpunkt der Ablösung). Je Kapitel bleiben die letzten BEHALTEN Stände;
 * Wiederherstellen speichert einen alten Stand als neuen aktuellen
 * (HandbuchKapitelModel::aktualisiereMitVersion), der bisherige landet
 * dabei selbst hier — es geht nichts verloren. Löschen des Kapitels räumt
 * per FK ON DELETE CASCADE auf.
 */
class HandbuchVersionModel extends Model
{
    public const BEHALTEN = 20;

    protected $table = 'handbuch_versionen';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = true;
    protected $updatedField = '';

    protected $allowedFields = ['kapitel_id', 'titel', 'inhalt'];

    /** Versionen eines Kapitels, neueste zuerst. */
    public function fuerKapitel(int $kapitelId): array
    {
        return $this->where('kapitel_id', $kapitelId)
            ->orderBy('id', 'DESC')
            ->findAll();
    }

    /** Entfernt alles jenseits der neuesten $behalten Versionen. */
    public function prune(int $kapitelId, int $behalten = self::BEHALTEN): void
    {
        $ids = array_map('intval', array_column(
            $this->select('id')->where('kapitel_id', $kapitelId)->orderBy('id', 'DESC')->findAll(),
            'id'
        ));

        $loeschen = self::zuLoeschendeIds($ids, $behalten);
        if ($loeschen !== []) {
            $this->whereIn('id', $loeschen)->delete();
        }
    }

    /**
     * @param list<int> $idsNeuesteZuerst
     * @return list<int>
     */
    public static function zuLoeschendeIds(array $idsNeuesteZuerst, int $behalten): array
    {
        return array_values(array_slice($idsNeuesteZuerst, max(0, $behalten)));
    }
}
