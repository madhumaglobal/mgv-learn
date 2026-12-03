<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed>       $item
 * @var list<array<string, mixed>> $pageOptions
 * @var list<array<string, mixed>> $parentOptions
 * @var bool                       $hasChildren
 */
?>
<nav aria-label="Breadcrumb" class="mb-2">
    <a href="<?= url_to('admin.navigation') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to navigation</a>
</nav>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle], ['saveData' => false]) ?>

<div class="row">
    <div class="col-xl-7">
        <form method="post" action="<?= url_to('admin.navigation.update', (int) $item['id']) ?>" class="pankh-card" novalidate>
            <?= csrf_field() ?>
            <div class="pankh-card__body">
                <?= view('admin/navigation/_fields', ['item' => $item, 'pageOptions' => $pageOptions, 'parentOptions' => $parentOptions, 'hasChildren' => $hasChildren, 'defaultParent' => null, 'idPrefix' => 'edit'], ['saveData' => false]) ?>
            </div>
            <div class="pankh-card__header border-top border-bottom-0 d-flex justify-content-between">
                <a href="<?= url_to('admin.navigation') ?>" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save menu item</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
