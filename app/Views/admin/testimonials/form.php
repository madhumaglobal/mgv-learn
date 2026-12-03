<?php
/**
 * Admin → Testimonials create / edit form.
 *
 * @var array<string, mixed>|null $item
 * @var string                    $formAction
 * @var int                       $imageMaxKb
 * @var int                       $videoMaxKb
 */
use App\Libraries\UploadStorage;
use App\Models\TestimonialModel;

$isEdit = $item !== null;
$errors = session()->getFlashdata('errors') ?? [];
$val    = static fn (string $field, string $default = ''): string => (string) old($field, (string) ($item[$field] ?? $default));

$mediaType = $val('media_type', TestimonialModel::MEDIA_IMAGE);
if (! in_array($mediaType, [TestimonialModel::MEDIA_IMAGE, TestimonialModel::MEDIA_VIDEO], true)) {
    $mediaType = TestimonialModel::MEDIA_IMAGE;
}

$orientation = $val('video_orientation', TestimonialModel::ORIENTATION_HORIZONTAL);
if (! in_array($orientation, [TestimonialModel::ORIENTATION_HORIZONTAL, TestimonialModel::ORIENTATION_VERTICAL], true)) {
    $orientation = TestimonialModel::ORIENTATION_HORIZONTAL;
}

$status      = $val('status', TestimonialModel::STATUS_PUBLISHED);
$ratingValue = $val('rating', '');
if (! in_array($ratingValue, ['1', '2', '3', '4', '5'], true)) {
    $ratingValue = '';
}
$imageUrl     = ! empty($item['image']) ? site_asset_url((string) $item['image']) : null;
$videoFileUrl = ! empty($item['video_file']) ? testimonial_video_url((string) $item['video_file']) : null;
$videoSource  = $val('video_source', $videoFileUrl !== null ? 'upload' : 'link');
if (! in_array($videoSource, ['link', 'upload'], true)) {
    $videoSource = 'link';
}
$backBtn  = '<a href="' . esc(url_to('admin.testimonials'), 'attr') . '" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All testimonials</a>';
?>
<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
    <?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle, 'actionsHtml' => $backBtn], ['saveData' => false]) ?>

    <div class="row g-4">
        <div class="col-12 col-lg-8">
            <form method="post" action="<?= esc($formAction, 'attr') ?>" enctype="multipart/form-data"
                  x-data="{ mediaType: '<?= esc($mediaType, 'js') ?>', orientation: '<?= esc($orientation, 'js') ?>', videoSource: '<?= esc($videoSource, 'js') ?>' }"
                  novalidate>
                <?= csrf_field() ?>

                <div class="pankh-card p-4 mb-4">
                    <h2 class="h6 text-uppercase text-body-secondary mb-3">Media format</h2>

                    <div class="mb-3">
                        <label class="form-label d-block">Testimonial type <span class="text-danger">*</span></label>
                        <div class="btn-group" role="group" aria-label="Testimonial media type">
                            <input type="radio" class="btn-check" name="media_type" id="media_type_image"
                                   value="<?= TestimonialModel::MEDIA_IMAGE ?>"
                                   x-model="mediaType"
                                   <?= $mediaType === TestimonialModel::MEDIA_IMAGE ? 'checked' : '' ?>>
                            <label class="btn btn-outline-primary" for="media_type_image">
                                <i class="bi bi-image me-1" aria-hidden="true"></i>Image testimonial
                            </label>

                            <input type="radio" class="btn-check" name="media_type" id="media_type_video"
                                   value="<?= TestimonialModel::MEDIA_VIDEO ?>"
                                   x-model="mediaType"
                                   <?= $mediaType === TestimonialModel::MEDIA_VIDEO ? 'checked' : '' ?>>
                            <label class="btn btn-outline-primary" for="media_type_video">
                                <i class="bi bi-play-btn me-1" aria-hidden="true"></i>Video testimonial
                            </label>
                        </div>
                        <?php if (isset($errors['media_type'])): ?>
                            <div class="invalid-feedback d-block"><?= esc($errors['media_type']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div x-show="mediaType === 'video'" x-cloak>
                        <div class="mb-3">
                            <label class="form-label d-block">Video source <span class="text-danger">*</span></label>
                            <div class="btn-group" role="group" aria-label="Video source">
                                <input type="radio" class="btn-check" name="video_source" id="video_source_link" value="link" x-model="videoSource" <?= $videoSource === 'link' ? 'checked' : '' ?>>
                                <label class="btn btn-outline-secondary" for="video_source_link">YouTube / Vimeo link</label>
                                <input type="radio" class="btn-check" name="video_source" id="video_source_upload" value="upload" x-model="videoSource" <?= $videoSource === 'upload' ? 'checked' : '' ?>>
                                <label class="btn btn-outline-secondary" for="video_source_upload">Upload a video</label>
                            </div>
                        </div>

                        <div class="mb-3" x-show="videoSource === 'link'">
                            <label for="video_url" class="form-label">Video URL <span class="text-danger">*</span></label>
                            <input type="url" id="video_url" name="video_url"
                                   class="form-control <?= isset($errors['video_url']) ? 'is-invalid' : '' ?>"
                                   value="<?= esc($val('video_url'), 'attr') ?>"
                                   placeholder="https://www.youtube.com/watch?v=... or https://www.youtube.com/shorts/... or https://vimeo.com/...">
                            <div class="form-text">Supports YouTube (standard &amp; Shorts) and Vimeo links.</div>
                            <?php if (isset($errors['video_url'])): ?>
                                <div class="invalid-feedback"><?= esc($errors['video_url']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3" x-show="videoSource === 'upload'" x-cloak>
                            <label for="video_file" class="form-label">Video file <span class="text-danger">*</span></label>
                            <?php if ($videoFileUrl !== null): ?>
                                <div class="mb-2">
                                    <video src="<?= esc($videoFileUrl, 'attr') ?>" controls preload="metadata" class="rounded border" style="max-width: 280px; max-height: 180px;"></video>
                                    <div class="form-check mt-2">
                                        <input class="form-check-input" type="checkbox" id="remove_video" name="remove_video" value="1">
                                        <label class="form-check-label small" for="remove_video">Remove uploaded video</label>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <input type="file" id="video_file" name="video_file" accept="video/mp4,video/webm,.mp4,.webm"
                                   class="form-control <?= isset($errors['video_file']) ? 'is-invalid' : '' ?>">
                            <div class="form-text">MP4 or WebM up to <?= esc(UploadStorage::formatKb((int) ($videoMaxKb ?? 51200))) ?>. The file is stored on this site and played directly.</div>
                            <?php if (isset($errors['video_file'])): ?>
                                <div class="invalid-feedback"><?= esc($errors['video_file']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label class="form-label d-block">Video orientation <span class="text-danger">*</span></label>
                            <div class="row g-2">
                                <div class="col-12 col-sm-6">
                                    <label class="pankh-choice-card d-flex align-items-start gap-2 p-3 border rounded cursor-pointer h-100"
                                           :class="orientation === 'horizontal' ? 'border-primary bg-primary-subtle bg-opacity-25' : ''">
                                        <input type="radio" class="form-check-input mt-1" name="video_orientation"
                                               value="<?= TestimonialModel::ORIENTATION_HORIZONTAL ?>"
                                               x-model="orientation"
                                               <?= $orientation === TestimonialModel::ORIENTATION_HORIZONTAL ? 'checked' : '' ?>>
                                        <span>
                                            <span class="d-block fw-semibold">
                                                <i class="bi bi-aspect-ratio me-1" aria-hidden="true"></i>Horizontal (16:9)
                                            </span>
                                            <span class="d-block small text-body-secondary">Standard landscape YouTube / Vimeo videos.</span>
                                        </span>
                                    </label>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="pankh-choice-card d-flex align-items-start gap-2 p-3 border rounded cursor-pointer h-100"
                                           :class="orientation === 'vertical' ? 'border-primary bg-primary-subtle bg-opacity-25' : ''">
                                        <input type="radio" class="form-check-input mt-1" name="video_orientation"
                                               value="<?= TestimonialModel::ORIENTATION_VERTICAL ?>"
                                               x-model="orientation"
                                               <?= $orientation === TestimonialModel::ORIENTATION_VERTICAL ? 'checked' : '' ?>>
                                        <span>
                                            <span class="d-block fw-semibold">
                                                <i class="bi bi-phone me-1" aria-hidden="true"></i>Vertical (9:16)
                                            </span>
                                            <span class="d-block small text-body-secondary">Portrait reels, YouTube Shorts, or phone recordings.</span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <?php if (isset($errors['video_orientation'])): ?>
                                <div class="invalid-feedback d-block"><?= esc($errors['video_orientation']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mb-0">
                        <label for="image" class="form-label">
                            <span x-show="mediaType === 'image'">Testimonial image <span class="text-danger">*</span></span>
                            <span x-show="mediaType === 'video'" x-cloak>Author photo <span class="text-body-secondary fw-normal">(optional)</span></span>
                        </label>
                        <?php if ($imageUrl !== null): ?>
                            <div class="mb-2 d-flex align-items-center gap-3">
                                <img src="<?= esc($imageUrl, 'attr') ?>" alt=""
                                     class="rounded border object-fit-cover"
                                     style="max-height: 110px; max-width: 180px;">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="remove_image" name="remove_image" value="1">
                                    <label class="form-check-label small" for="remove_image">Remove current image</label>
                                </div>
                            </div>
                        <?php endif; ?>
                        <input type="file" id="image" name="image"
                               accept="image/jpeg,image/png,image/webp"
                               class="form-control <?= isset($errors['image']) ? 'is-invalid' : '' ?>">
                        <div class="form-text">
                            JPG, PNG, or WebP up to <?= esc(UploadStorage::formatKb($imageMaxKb)) ?>.
                            Image testimonials require this file. For video testimonials it is an optional learner photo.
                        </div>
                        <?php if (isset($errors['image'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['image']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="pankh-card p-4 mb-4">
                    <h2 class="h6 text-uppercase text-body-secondary mb-1">Learner &amp; testimonial details</h2>
                    <p class="small text-body-secondary mb-3">Optional. A testimonial can be just an image or a video.</p>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label for="author_name" class="form-label">Name <span class="text-body-secondary fw-normal">(optional)</span></label>
                            <input type="text" id="author_name" name="author_name" maxlength="120"
                                   class="form-control <?= isset($errors['author_name']) ? 'is-invalid' : '' ?>"
                                   value="<?= esc($val('author_name'), 'attr') ?>"
                                   placeholder="e.g. Priya Sharma">
                            <?php if (isset($errors['author_name'])): ?>
                                <div class="invalid-feedback"><?= esc($errors['author_name']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="author_role" class="form-label">Role / designation</label>
                            <input type="text" id="author_role" name="author_role" maxlength="150"
                                   class="form-control <?= isset($errors['author_role']) ? 'is-invalid' : '' ?>"
                                   value="<?= esc($val('author_role'), 'attr') ?>"
                                   placeholder="e.g. Product Manager, Acme Corp">
                            <?php if (isset($errors['author_role'])): ?>
                                <div class="invalid-feedback"><?= esc($errors['author_role']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-8">
                            <label for="course_name" class="form-label">Course / program taken</label>
                            <input type="text" id="course_name" name="course_name" maxlength="180"
                                   class="form-control <?= isset($errors['course_name']) ? 'is-invalid' : '' ?>"
                                   value="<?= esc($val('course_name'), 'attr') ?>"
                                   placeholder="e.g. Full-Stack Web Development">
                            <?php if (isset($errors['course_name'])): ?>
                                <div class="invalid-feedback"><?= esc($errors['course_name']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="rating" class="form-label">Rating <span class="text-body-secondary fw-normal">(optional)</span></label>
                            <select id="rating" name="rating" class="form-select <?= isset($errors['rating']) ? 'is-invalid' : '' ?>">
                                <option value="" <?= $ratingValue === '' ? 'selected' : '' ?>>No rating</option>
                                <?php for ($r = 5; $r >= 1; $r--): ?>
                                    <option value="<?= $r ?>" <?= $ratingValue === (string) $r ? 'selected' : '' ?>>
                                        <?= $r ?> <?= $r === 1 ? 'star' : 'stars' ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                            <?php if (isset($errors['rating'])): ?>
                                <div class="invalid-feedback"><?= esc($errors['rating']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="quote" class="form-label">Detailed testimonial</label>
                        <textarea id="quote" name="quote" rows="5" maxlength="3000"
                                  class="form-control <?= isset($errors['quote']) ? 'is-invalid' : '' ?>"
                                  placeholder="Share the learner's story, outcomes, or quote..."><?= esc($val('quote')) ?></textarea>
                        <?php if (isset($errors['quote'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['quote']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-0">
                        <label for="status" class="form-label">Visibility</label>
                        <select id="status" name="status" class="form-select <?= isset($errors['status']) ? 'is-invalid' : '' ?>" style="max-width: 14rem;">
                            <option value="<?= TestimonialModel::STATUS_PUBLISHED ?>" <?= $status === TestimonialModel::STATUS_PUBLISHED ? 'selected' : '' ?>>Published (visible on all pages)</option>
                            <option value="<?= TestimonialModel::STATUS_DRAFT ?>" <?= $status === TestimonialModel::STATUS_DRAFT ? 'selected' : '' ?>>Draft (hidden)</option>
                        </select>
                        <?php if (isset($errors['status'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['status']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary">
                        <?= $isEdit ? 'Save changes' : 'Create testimonial' ?>
                    </button>
                    <a href="<?= esc(url_to('admin.testimonials'), 'attr') ?>" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>

        <div class="col-12 col-lg-4">
            <div class="pankh-card p-4 mb-4">
                <h2 class="h6 mb-2">How testimonials display</h2>
                <ul class="small text-body-secondary mb-0 ps-3 d-flex flex-column gap-2">
                    <li>An image testimonial needs an image. A video testimonial needs an uploaded file or a YouTube / Vimeo link.</li>
                    <li>Name, role, course, rating, and written text can all be left blank.</li>
                    <li>Published testimonials appear before the footer. Vertical videos and images use a portrait grid; horizontal videos use a widescreen grid.</li>
                </ul>
            </div>

            <?php if ($isEdit): ?>
                <div class="pankh-card p-4 border-danger-subtle">
                    <h2 class="h6 text-danger mb-2">Delete testimonial</h2>
                    <p class="small text-body-secondary mb-3">
                        This permanently removes the testimonial and its uploaded image.
                    </p>
                    <form method="post" action="<?= esc(url_to('admin.testimonials.delete', (int) $item['id']), 'attr') ?>"
                          onsubmit="return confirm('Delete this testimonial permanently?');">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete testimonial
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?= $this->endSection() ?>
