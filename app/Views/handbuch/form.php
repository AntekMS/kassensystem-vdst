<?php
/** @var array|null $kapitel  null = neues Kapitel */
$neu = $kapitel === null;
$ziel = $neu ? base_url('/handbuch/store') : base_url('/handbuch/update/' . $kapitel['id']);
$zurueck = base_url('/handbuch') . ($neu ? '' : '#' . $kapitel['slug']);
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('title') ?><?= $neu ? 'Neues Kapitel' : 'Kapitel bearbeiten' ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/easymde@2.18.0/dist/easymde.min.css"
          integrity="sha384-uqD/OYCNfagd1EgXMgl5QedTD5K+B3e9b8GYo/41t7+Serf7CBxvl+tU1gHd+qd1" crossorigin="anonymous">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
    <div class="container-fluid">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <h1 class="page-title mb-0"><?= $neu ? 'Neues Kapitel' : 'Kapitel bearbeiten' ?></h1>
            <a href="<?= $zurueck ?>" class="btn btn-outline-vdst">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Zurück zum Handbuch
            </a>
        </div>

        <form action="<?= $ziel ?>" method="post">
            <?= csrf_field() ?>

            <div class="card card-vdst mb-3">
                <div class="card-body">
                    <div class="mb-3">
                        <label for="titel" class="form-label">
                            <strong>Kapiteltitel</strong> <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="titel" name="titel" maxlength="150" required
                               value="<?= esc(old('titel', $kapitel['titel'] ?? '', false), 'attr') ?>"
                               placeholder="z.B. Amtsübergabe">
                    </div>

                    <div class="mb-3">
                        <label for="inhalt" class="form-label"><strong>Inhalt</strong></label>
                        <textarea class="form-control js-markdown-editor" id="inhalt" name="inhalt" rows="20"><?= esc(old('inhalt', $kapitel['inhalt'] ?? '', false)) ?></textarea>
                    </div>

                    <details class="hilfe-tipp">
                        <summary><i class="bi bi-question-circle" aria-hidden="true"></i> Wie formatiere ich den Text?</summary>
                        <div class="hilfe-tipp-inhalt">
                            Die Knöpfe über dem Textfeld formatieren für dich; das Auge-Symbol zeigt eine Vorschau.
                            Von Hand geht es so:<br>
                            • <code>**fett**</code>, <code>*kursiv*</code><br>
                            • <code>### Zwischenüberschrift</code> (der Kapiteltitel ist schon die große Überschrift)<br>
                            • <code>- Punkt</code> für Listen, <code>1. Schritt</code> für nummerierte Listen,
                            <code>- [ ] Aufgabe</code> für Checklisten<br>
                            • Link auf eine Seite im System: <code>[Beleg erfassen](/belege/create)</code><br>
                            • Link auf ein anderes Kapitel: <code>[Getränkerechnung](#getraenkerechnung)</code><br>
                            <?php if (! $neu): ?>
                                • Beim Speichern wird der bisherige Stand aufgehoben (siehe <em>Versionen</em>).
                            <?php endif; ?>
                        </div>
                    </details>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-vdst">
                    <i class="bi bi-check-lg" aria-hidden="true"></i> Speichern
                </button>
                <a href="<?= $zurueck ?>" class="btn btn-outline-vdst">Abbrechen</a>
            </div>
        </form>
    </div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
    <script src="https://cdn.jsdelivr.net/npm/easymde@2.18.0/dist/easymde.min.js"
            integrity="sha384-KtB38COewxfrhJxoN2d+olxJAeT08LF8cVZ6DQ8Poqu89zIptqO6zAXoIxpGNWYE" crossorigin="anonymous"></script>
<?= $this->endSection() ?>
