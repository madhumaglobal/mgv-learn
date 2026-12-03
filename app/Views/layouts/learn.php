<!doctype html>
<html lang="en">
<head>
    <?= $this->include('partials/head') ?>
</head>
<body class="mgv-learn" x-data="{ outlineOpen: false }" @keydown.escape.window="outlineOpen = false">
    <a href="#lesson-main" class="visually-hidden-focusable mgv-skip-link">Skip to lesson</a>

    <header class="mgv-learn__bar">
        <a href="<?= url_to('student.courses') ?>" class="btn btn-sm btn-outline-secondary flex-shrink-0" aria-label="Back to my courses">
            <i class="bi bi-arrow-left" aria-hidden="true"></i><span class="d-none d-md-inline ms-1">My courses</span>
        </a>
        <div class="min-w-0 flex-grow-1">
            <a href="<?= url_to('web.courses.show', $course['slug']) ?>" class="mgv-learn__course text-truncate d-block"><?= esc($course['title']) ?></a>
        </div>
        <div class="mgv-learn__progress d-none d-sm-flex" title="<?= esc($progress['completed'] . ' of ' . $progress['total'] . ' lessons completed', 'attr') ?>">
            <div class="progress" role="progressbar" aria-label="Course progress" aria-valuenow="<?= esc((string) $progress['percent'], 'attr') ?>" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar" style="width: <?= esc((string) $progress['percent'], 'attr') ?>%"></div>
            </div>
            <span class="small fw-semibold text-nowrap"><?= esc((string) $progress['percent']) ?>%</span>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary d-lg-none flex-shrink-0" @click="outlineOpen = true" aria-controls="lesson-outline" :aria-expanded="outlineOpen ? 'true' : 'false'">
            <i class="bi bi-list-ul" aria-hidden="true"></i><span class="ms-1">Lessons</span>
        </button>
    </header>

    <div class="mgv-learn__body">
        <div class="mgv-sidebar-backdrop d-lg-none" x-show="outlineOpen" x-cloak @click="outlineOpen = false"></div>
        <aside id="lesson-outline" class="mgv-learn__outline" :class="{ 'is-open': outlineOpen }" aria-label="Course lessons">
            <?= $this->renderSection('outline') ?>
        </aside>

        <main id="lesson-main" class="mgv-learn__main">
            <?= $this->include('partials/flash_messages') ?>
            <?= $this->renderSection('content') ?>
        </main>
    </div>

    <?= $this->include('partials/scripts') ?>
</body>
</html>
