<?php
/**
 * Renders a lesson body by type.
 *
 * @var array<string, mixed>                                                $lesson
 * @var array{provider: string, id: string, url: string, embedUrl: string}|null $video   From VideoEmbed::parse()
 * @var string|null                                                         $fileUrl Access-checked URL of the lesson PDF
 * @var bool|null                                                           $canDownload Offer a download link (adds ?download=1)
 */
$type        = (string) $lesson['lesson_type'];
$canDownload = $canDownload ?? false;
?>
<?php if ($type === 'video'): ?>
    <?php if ($video !== null): ?>
        <div class="ratio ratio-16x9 pankh-lesson-media mb-4">
            <iframe src="<?= esc($video['embedUrl'], 'attr') ?>"
                    title="<?= esc($lesson['title'], 'attr') ?>"
                    loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                    sandbox="allow-scripts allow-same-origin allow-presentation allow-popups"
                    allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen"
                    allowfullscreen></iframe>
        </div>
    <?php else: ?>
        <div class="alert alert-warning small" role="alert">The video for this lesson is not available right now.</div>
    <?php endif; ?>
<?php elseif ($type === 'pdf'): ?>
    <?php if ($fileUrl !== null): ?>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <?php if ($canDownload): ?>
                <a href="<?= esc($fileUrl . '?download=1', 'attr') ?>" class="btn btn-primary btn-sm"><i class="bi bi-download me-1" aria-hidden="true"></i>Download PDF</a>
            <?php endif; ?>
            <a href="<?= esc($fileUrl, 'attr') ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Open PDF in a new tab</a>
        </div>
        <div class="pankh-lesson-media pankh-lesson-pdf mb-4">
            <iframe src="<?= esc($fileUrl, 'attr') ?>" title="<?= esc($lesson['title'], 'attr') ?> (PDF)"></iframe>
        </div>
    <?php else: ?>
        <div class="alert alert-warning small" role="alert">The PDF for this lesson is not available right now.</div>
    <?php endif; ?>
<?php endif; ?>

<?php if (! empty($lesson['content'])): ?>
    <div class="pankh-prose"><?= format_paragraphs($lesson['content']) ?></div>
<?php endif; ?>
