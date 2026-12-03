<?php
/**
 * Admin → Testimonials listing.
 *
 * @var list<array<string, mixed>> $items
 * @var array<string, string>      $sectionSettings
 */
use App\Models\TestimonialModel;

$total     = count($items);
$errors    = session()->getFlashdata('errors') ?? [];
$secVal    = static fn (string $key): string => (string) old($key, $sectionSettings[$key] ?? '');
$loadMode  = $secVal('testimonials_load_mode') === 'scroll' ? 'scroll' : 'button';
$newButton = '<div class="d-flex flex-wrap gap-2">'
    . '<a href="' . esc(url_to('web.testimonials'), 'attr') . '" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>View public page</a>'
    . '<a href="' . esc(url_to('admin.testimonials.new'), 'attr') . '" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New testimonial</a>'
    . '</div>';
?>
<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
    <?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle, 'actionsHtml' => $newButton], ['saveData' => false]) ?>

    <div class="pankh-card mb-4">
        <div class="pankh-card__header">
            <h2 class="h6 fw-semibold mb-0">
                <i class="bi bi-type-h2 me-2 text-primary" aria-hidden="true"></i>Section heading &amp; text
            </h2>
        </div>
        <div class="pankh-card__body">
            <form method="post" action="<?= esc(url_to('admin.testimonials.section'), 'attr') ?>" novalidate>
                <?= csrf_field() ?>
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label for="testimonials_eyebrow" class="form-label fw-medium">Eyebrow label <span class="text-body-secondary fw-normal">(optional)</span></label>
                        <input type="text" id="testimonials_eyebrow" name="testimonials_eyebrow" maxlength="80"
                               class="form-control <?= isset($errors['testimonials_eyebrow']) ? 'is-invalid' : '' ?>"
                               value="<?= esc($secVal('testimonials_eyebrow'), 'attr') ?>"
                               placeholder="Learner stories">
                        <?php if (isset($errors['testimonials_eyebrow'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['testimonials_eyebrow']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 col-md-8">
                        <label for="testimonials_heading" class="form-label fw-medium">Heading <span class="text-danger">*</span></label>
                        <input type="text" id="testimonials_heading" name="testimonials_heading" maxlength="140" required
                               class="form-control <?= isset($errors['testimonials_heading']) ? 'is-invalid' : '' ?>"
                               value="<?= esc($secVal('testimonials_heading'), 'attr') ?>"
                               placeholder="What our learners say">
                        <?php if (isset($errors['testimonials_heading'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['testimonials_heading']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12">
                        <div class="form-label fw-medium mb-2">How more testimonials load</div>
                        <div class="d-flex flex-wrap gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="testimonials_load_mode" id="testimonials-load-button" value="button"<?= $loadMode === 'button' ? ' checked' : '' ?>>
                                <label class="form-check-label" for="testimonials-load-button">Load more button</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="testimonials_load_mode" id="testimonials-load-scroll" value="scroll"<?= $loadMode === 'scroll' ? ' checked' : '' ?>>
                                <label class="form-check-label" for="testimonials-load-scroll">Infinite scroll</label>
                            </div>
                        </div>
                        <div class="form-text">Used everywhere testimonials load another batch, including the testimonials page and the section before the footer.</div>
                        <?php if (isset($errors['testimonials_load_mode'])): ?>
                            <div class="text-danger small mt-1"><?= esc($errors['testimonials_load_mode']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12">
                        <label for="testimonials_subtitle" class="form-label fw-medium">Intro text <span class="text-body-secondary fw-normal">(optional)</span></label>
                        <input type="text" id="testimonials_subtitle" name="testimonials_subtitle" maxlength="300"
                               class="form-control <?= isset($errors['testimonials_subtitle']) ? 'is-invalid' : '' ?>"
                               value="<?= esc($secVal('testimonials_subtitle'), 'attr') ?>"
                               placeholder="Real feedback and outcomes from people learning with us.">
                        <?php if (isset($errors['testimonials_subtitle'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['testimonials_subtitle']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-check2 me-1" aria-hidden="true"></i>Save section
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($items === []): ?>
        <div class="pankh-empty-state">
            <div class="pankh-empty-state__icon">
                <i class="bi bi-chat-quote" aria-hidden="true"></i>
            </div>
            <h2 class="h5 mb-2">No testimonials yet</h2>
            <p class="text-body-secondary mb-3">
                Add image or video testimonials (horizontal 16:9 or vertical 9:16). Published testimonials appear automatically before the footer on all public pages.
            </p>
            <a href="<?= esc(url_to('admin.testimonials.new'), 'attr') ?>" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Create first testimonial
            </a>
        </div>
    <?php else: ?>
        <div class="pankh-card overflow-hidden">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 3rem;">Order</th>
                            <th>Testimonial</th>
                            <th>Media &amp; Orientation</th>
                            <th>Rating</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $idx => $item): ?>
                            <?php
                            $isVideo     = ($item['media_type'] ?? '') === TestimonialModel::MEDIA_VIDEO;
                            $isVertical  = ($item['video_orientation'] ?? '') === TestimonialModel::ORIENTATION_VERTICAL;
                            $isPublished = ($item['status'] ?? '') === TestimonialModel::STATUS_PUBLISHED;
                            $rating      = testimonial_rating($item);
                            $authorName  = trim((string) ($item['author_name'] ?? ''));
                            $imageUrl    = ! empty($item['image']) ? site_asset_url((string) $item['image']) : null;
                            $quote       = (string) ($item['quote'] ?? '');
                            $excerpt     = mb_strlen($quote) > 100 ? mb_substr($quote, 0, 100) . '…' : $quote;
                            ?>
                            <tr>
                                <td>
                                    <?= view('admin/courses/_move_buttons', [
                                        'action'  => url_to('admin.testimonials.move', (int) $item['id']),
                                        'isFirst' => $idx === 0,
                                        'isLast'  => $idx === $total - 1,
                                        'label'   => 'testimonial',
                                    ]) ?>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-3">
                                        <?php if ($imageUrl !== null): ?>
                                            <img src="<?= esc($imageUrl, 'attr') ?>" alt=""
                                                 class="rounded border object-fit-cover flex-shrink-0"
                                                 width="56" height="42">
                                        <?php else: ?>
                                            <div class="rounded border bg-body-tertiary d-flex align-items-center justify-content-center flex-shrink-0 text-body-secondary"
                                                 style="width: 56px; height: 42px;">
                                                <i class="bi <?= $isVideo ? 'bi-play-btn' : 'bi-chat-quote' ?>" aria-hidden="true"></i>
                                            </div>
                                        <?php endif; ?>
                                        <div class="min-w-0">
                                            <div class="fw-semibold text-truncate"><?= $authorName !== '' ? esc($authorName) : '<span class="text-body-secondary fw-normal">No name</span>' ?></div>
                                            <?php if (! empty($item['author_role']) || ! empty($item['course_name'])): ?>
                                                <div class="small text-body-secondary text-truncate">
                                                    <?= esc((string) ($item['author_role'] ?? '')) ?>
                                                    <?php if (! empty($item['author_role']) && ! empty($item['course_name'])): ?>
                                                        ·
                                                    <?php endif; ?>
                                                    <?= esc((string) ($item['course_name'] ?? '')) ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($excerpt !== ''): ?>
                                                <div class="small text-body-secondary text-truncate" style="max-width: 28rem;"><?= esc($excerpt) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($isVideo): ?>
                                        <span class="badge text-bg-primary-subtle text-primary-emphasis border">
                                            <i class="bi <?= $isVertical ? 'bi-phone' : 'bi-aspect-ratio' ?> me-1" aria-hidden="true"></i>
                                            <?= ! empty($item['video_file']) ? 'Uploaded video' : 'Video' ?> · <?= $isVertical ? 'Vertical (9:16)' : 'Horizontal (16:9)' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary-subtle text-secondary-emphasis border">
                                            <i class="bi bi-image me-1" aria-hidden="true"></i>Image
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap" <?= $rating !== null ? 'aria-label="' . esc($rating . ' out of 5 stars', 'attr') . '"' : '' ?>>
                                    <?php if ($rating === null): ?>
                                        <span class="text-body-secondary">—</span>
                                    <?php else: ?>
                                        <?php for ($s = 1; $s <= 5; $s++): ?>
                                            <i class="bi <?= $s <= $rating ? 'bi-star-fill text-warning' : 'bi-star text-body-tertiary' ?> small" aria-hidden="true"></i>
                                        <?php endfor; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="pankh-badge <?= $isPublished ? 'pankh-badge--success' : 'pankh-badge--muted' ?>">
                                        <?= $isPublished ? 'Published' : 'Draft' ?>
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= esc(url_to('admin.testimonials.edit', (int) $item['id']), 'attr') ?>" class="btn btn-outline-secondary btn-sm">
                                        Edit
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
<?= $this->endSection() ?>
