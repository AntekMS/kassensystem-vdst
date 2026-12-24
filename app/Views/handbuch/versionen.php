<?= $this->extend('layouts/main') ?>

<?= $this->section('title') ?>Versionen: <?= esc($kapitel['titel']) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
    <div class="container-fluid">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h1 class="page-title mb-0">Frühere Stände: <?= esc($kapitel['titel']) ?></h1>
            <a href="<?= base_url('/handbuch') . '#' . esc($kapitel['slug'], 'attr') ?>" class="btn btn-outline-vdst">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Zurück zum Handbuch
            </a>
        </div>

        <p class="text-muted mb-4">
            Bei jedem Speichern wird der bisherige Stand hier aufgehoben (die letzten
            <?= \App\Models\HandbuchVersionModel::BEHALTEN ?>). Beim Wiederherstellen wird der
            aktuelle Stand ebenfalls aufgehoben – es geht nichts verloren.
        </p>

        <?php if ($versionen === []): ?>
            <div class="card card-vdst">
                <div class="card-body empty-state">
                    <i class="bi bi-clock-history" aria-hidden="true"></i>
                    <p class="mb-0">Dieses Kapitel wurde noch nicht geändert.</p>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($versionen as $v): ?>
                <div class="card card-vdst mb-3">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span>
                            <strong>Stand bis <?= esc(date('d.m.Y H:i', strtotime($v['created_at']))) ?></strong>
                            <?php if ($v['titel'] !== $kapitel['titel']): ?>
                                <span class="text-muted">– Titel damals: „<?= esc($v['titel']) ?>“</span>
                            <?php endif; ?>
                        </span>
                        <form action="<?= base_url('/handbuch/restore/' . $v['id']) ?>" method="post" class="d-inline"
                              onsubmit="return confirm('Diesen Stand wiederherstellen? Der aktuelle Text wird dabei als Version aufgehoben.')">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-outline-vdst btn-sm">
                                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Wiederherstellen
                            </button>
                        </form>
                    </div>
                    <details class="card-body">
                        <summary class="text-muted">Text anzeigen</summary>
                        <div class="handbuch-text mt-3">
                            <?php if ($v['html'] === ''): ?>
                                <p class="text-muted mb-0">(leer)</p>
                            <?php else: ?>
                                <?= $v['html'] /* bereits sicher: HandbuchMarkdown escaped HTML */ ?>
                            <?php endif; ?>
                        </div>
                    </details>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
<?= $this->endSection() ?>
