<?= $this->extend('layouts/main') ?>

<?= $this->section('title') ?>Handbuch<?= $this->endSection() ?>

<?= $this->section('content') ?>
    <div class="container-fluid handbuch">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h1 class="page-title mb-0">Handbuch für den Kassenwart</h1>
            <div class="d-flex flex-wrap gap-2 d-print-none">
                <button type="button" class="btn btn-outline-vdst js-drucken">
                    <i class="bi bi-printer" aria-hidden="true"></i> Drucken / als PDF
                </button>
                <a href="<?= base_url('/handbuch/create') ?>" class="btn btn-vdst">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Neues Kapitel
                </a>
            </div>
        </div>

        <p class="text-muted mb-4">
            Was du als Kassenwart zu tun hast und wie du es mit dem System erledigst.
            Fehlt etwas oder stimmt etwas nicht mehr? Bearbeite das Kapitel direkt hier.
        </p>

        <?php if ($kapitel === []): ?>
            <div class="card card-vdst">
                <div class="card-body empty-state">
                    <i class="bi bi-book" aria-hidden="true"></i>
                    <p class="mb-0">Das Handbuch hat noch keine Kapitel.</p>
                </div>
            </div>
        <?php else: ?>
            <nav class="card card-vdst mb-4 handbuch-inhalt" aria-label="Inhaltsverzeichnis">
                <div class="card-header"><strong>Inhalt</strong></div>
                <div class="card-body">
                    <ol class="mb-0">
                        <?php foreach ($kapitel as $k): ?>
                            <li><a href="#<?= esc($k['slug'], 'attr') ?>"><?= esc($k['titel']) ?></a></li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            </nav>

            <?php $letzter = count($kapitel) - 1; ?>
            <?php foreach ($kapitel as $index => $k): ?>
                <section class="card card-vdst mb-4 handbuch-kapitel" id="<?= esc($k['slug'], 'attr') ?>"
                         aria-labelledby="titel-<?= esc($k['slug'], 'attr') ?>">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h2 class="h5 mb-0" id="titel-<?= esc($k['slug'], 'attr') ?>">
                            <?= $index + 1 ?>. <?= esc($k['titel']) ?>
                        </h2>
                        <div class="d-flex align-items-center gap-1 d-print-none">
                            <a href="<?= base_url('/handbuch/edit/' . $k['id']) ?>" class="btn-icon"
                               title="Bearbeiten" aria-label="Kapitel „<?= esc($k['titel'], 'attr') ?>“ bearbeiten">
                                <i class="bi bi-pencil" aria-hidden="true"></i>
                            </a>
                            <a href="<?= base_url('/handbuch/versionen/' . $k['id']) ?>" class="btn-icon"
                               title="Versionen" aria-label="Frühere Stände von „<?= esc($k['titel'], 'attr') ?>“">
                                <i class="bi bi-clock-history" aria-hidden="true"></i>
                            </a>
                            <?php if ($index > 0): ?>
                                <form action="<?= base_url('/handbuch/move/' . $k['id']) ?>" method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="richtung" value="hoch">
                                    <button type="submit" class="btn-icon" title="Nach oben" aria-label="Kapitel nach oben">
                                        <i class="bi bi-arrow-up" aria-hidden="true"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($index < $letzter): ?>
                                <form action="<?= base_url('/handbuch/move/' . $k['id']) ?>" method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="richtung" value="runter">
                                    <button type="submit" class="btn-icon" title="Nach unten" aria-label="Kapitel nach unten">
                                        <i class="bi bi-arrow-down" aria-hidden="true"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <form action="<?= base_url('/handbuch/delete/' . $k['id']) ?>" method="post" class="d-inline"
                                  onsubmit="return confirmDelete('Kapitel „<?= esc($k['titel'], 'js') ?>“ wirklich löschen? Auch seine früheren Stände gehen dabei verloren.')">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn-icon btn-icon-danger" title="Löschen" aria-label="Kapitel löschen">
                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                    <div class="card-body handbuch-text">
                        <?php if ($k['html'] === ''): ?>
                            <p class="text-muted mb-0">Noch kein Inhalt.</p>
                        <?php else: ?>
                            <?= $k['html'] /* bereits sicher: HandbuchMarkdown escaped HTML */ ?>
                        <?php endif; ?>
                    </div>
                    <div class="card-footer bg-transparent text-muted small d-print-none">
                        Zuletzt geändert: <?= esc(date('d.m.Y H:i', strtotime($k['updated_at'] ?? $k['created_at']))) ?>
                    </div>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
<?= $this->endSection() ?>
