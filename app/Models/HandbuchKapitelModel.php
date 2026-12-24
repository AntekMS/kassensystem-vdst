<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * HandbuchKapitelModel - Kapitel des Kassenwart-Handbuchs (Issue #117)
 *
 * Der Inhalt ist Markdown (gerendert von App\Libraries\HandbuchMarkdown) und
 * gehört nach dem einmaligen Startinhalt (Seed-Migration) dem Kassenwart —
 * kein Update überschreibt ihn. Jede inhaltliche Änderung legt über
 * aktualisiereMitVersion() den vorherigen Stand in handbuch_versionen ab.
 *
 * Der Slug wird beim Anlegen aus dem Titel erzeugt und danach NIE geändert,
 * damit Anker (/handbuch#slug) und Verweise stabil bleiben.
 */
class HandbuchKapitelModel extends Model
{
    public const TITEL_MAX = 150;
    public const SLUG_MAX = 80;

    protected $table = 'handbuch_kapitel';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = true;

    protected $allowedFields = ['slug', 'titel', 'inhalt', 'sortierung'];

    protected $validationRules = [
        'titel' => 'required|max_length[150]',
        'slug' => 'required|max_length[80]',
    ];

    protected $validationMessages = [
        'titel' => [
            'required' => 'Bitte einen Kapiteltitel angeben.',
            'max_length' => 'Der Kapiteltitel darf höchstens 150 Zeichen lang sein.',
        ],
    ];

    /** Alle Kapitel in Lesereihenfolge. */
    public function getSortiert(): array
    {
        return $this->orderBy('sortierung', 'ASC')->orderBy('id', 'ASC')->findAll();
    }

    /** Sortierwert für ein neues Kapitel am Ende. */
    public function naechsteSortierung(): int
    {
        $row = $this->selectMax('sortierung', 'max')->first();

        return (int) ($row['max'] ?? 0) + 10;
    }

    /** Legt ein Kapitel am Ende an (Slug aus dem Titel). @return int|false neue ID */
    public function legeAn(string $titel, string $inhalt)
    {
        $vorhanden = array_column($this->select('slug')->findAll(), 'slug');

        return $this->insert([
            'slug' => self::slugAus($titel, $vorhanden),
            'titel' => $titel,
            'inhalt' => $inhalt,
            'sortierung' => $this->naechsteSortierung(),
        ]);
    }

    /**
     * Speichert Titel/Inhalt und legt den bisherigen Stand als Version ab.
     * Ohne Änderung passiert nichts (keine leere Version).
     */
    public function aktualisiereMitVersion(int $id, string $titel, string $inhalt): bool
    {
        $alt = $this->find($id);
        if ($alt === null) {
            return false;
        }
        if (! self::hatSichGeaendert($alt, $titel, $inhalt)) {
            return true;
        }

        $versionen = new HandbuchVersionModel();

        $this->db->transStart();
        $versionen->insert([
            'kapitel_id' => $id,
            'titel' => $alt['titel'],
            'inhalt' => $alt['inhalt'],
        ]);
        $ok = $this->update($id, ['titel' => $titel, 'inhalt' => $inhalt]);
        if (! $ok) {
            // z.B. Model-Validierung: ohne DB-Fehler committete transComplete()
            // sonst die Version und das Prune trotzdem
            $this->db->transRollback();

            return false;
        }
        $versionen->prune($id);
        $this->db->transComplete();

        return $ok && $this->db->transStatus();
    }

    /** Tauscht das Kapitel mit seinem Nachbarn (`hoch`|`runter`); am Rand no-op. */
    public function verschiebe(int $id, string $richtung): void
    {
        $sortiert = $this->select('id, sortierung')->orderBy('sortierung', 'ASC')->orderBy('id', 'ASC')->findAll();
        $partner = self::tauschPartner($sortiert, $id, $richtung);
        if ($partner === null) {
            return;
        }

        // Reihenfolge neu durchnummerieren — robust auch bei doppelten Sortierwerten
        $ids = array_map('intval', array_column($sortiert, 'id'));
        $a = array_search($id, $ids, true);
        $b = array_search($partner, $ids, true);
        [$ids[$a], $ids[$b]] = [$ids[$b], $ids[$a]];

        // Über den Builder statt update(): Verschieben ist keine inhaltliche
        // Änderung und darf updated_at („Zuletzt geändert") nicht anfassen
        $this->db->transStart();
        foreach ($ids as $index => $kapitelId) {
            $this->db->table($this->table)
                ->where('id', $kapitelId)
                ->update(['sortierung' => ($index + 1) * 10]);
        }
        $this->db->transComplete();
    }

    /**
     * URL-/Anker-sicherer Slug aus dem Titel, eindeutig gegenüber $vorhanden.
     *
     * @param list<string> $vorhanden
     */
    public static function slugAus(string $titel, array $vorhanden): string
    {
        $text = strtr(mb_strtolower(trim($titel)), [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        ]);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        $basis = trim($text, '-');
        if ($basis === '') {
            $basis = 'kapitel';
        }

        // Platz für ein Suffix wie "-12" lassen
        $basis = rtrim(substr($basis, 0, self::SLUG_MAX - 4), '-');

        $slug = $basis;
        for ($n = 2; in_array($slug, $vorhanden, true); $n++) {
            $slug = $basis . '-' . $n;
        }

        return $slug;
    }

    /**
     * ID des Nachbarkapitels, mit dem getauscht wird, oder null (Rand,
     * unbekannte ID, unbekannte Richtung).
     *
     * @param list<array{id: int|string, sortierung: int|string}> $sortiert
     */
    public static function tauschPartner(array $sortiert, int $id, string $richtung): ?int
    {
        $ids = array_map('intval', array_column($sortiert, 'id'));
        $pos = array_search($id, $ids, true);
        if ($pos === false) {
            return null;
        }

        $ziel = match ($richtung) {
            'hoch' => $pos - 1,
            'runter' => $pos + 1,
            default => null,
        };

        return ($ziel !== null && isset($ids[$ziel])) ? $ids[$ziel] : null;
    }

    /** @param array{titel: string, inhalt: ?string} $alt */
    public static function hatSichGeaendert(array $alt, string $titel, string $inhalt): bool
    {
        return $alt['titel'] !== $titel || (string) $alt['inhalt'] !== $inhalt;
    }
}
