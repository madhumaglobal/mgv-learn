<?php

namespace App\Controllers\Web;

use App\Controllers\BaseController;
use App\Models\TestimonialModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Public Testimonials page (/testimonials) with lazy-loaded media and
 * infinite scroll backed by /testimonials/feed.
 */
class TestimonialController extends BaseController
{
    public const PER_PAGE = 10;

    public function index(): string
    {
        $type   = $this->mediaFilter();
        $result = model(TestimonialModel::class)->publishedPage(1, self::PER_PAGE, $type);

        $heading = trim((string) $this->settings->get('testimonials_heading', 'What our learners say'));

        return $this->render('web/testimonials/index', [
            'pageTitle'        => $heading !== '' ? $heading : 'Testimonials',
            'metaDescription'  => trim((string) $this->settings->get('testimonials_subtitle', 'Real feedback and outcomes from people learning with us.')),
            'activeNav'        => 'testimonials',
            'showTestimonials' => false,
            'eyebrow'          => trim((string) $this->settings->get('testimonials_eyebrow', 'Learner stories')),
            'heading'          => $heading !== '' ? $heading : 'Testimonials',
            'subtitle'         => trim((string) $this->settings->get('testimonials_subtitle', 'Real feedback and outcomes from people learning with us.')),
            'items'            => $result['items'],
            'total'            => $result['total'],
            'hasMore'          => $result['hasMore'],
            'nextPage'         => 2,
            'mediaFilter'      => $type ?? 'all',
            'loadMode'         => $this->settings->testimonialsLoadMode(),
        ]);
    }

    public function feed(): ResponseInterface
    {
        $page   = max(1, (int) $this->request->getGet('page'));
        $type   = $this->mediaFilter();
        $result = model(TestimonialModel::class)->publishedPage($page, self::PER_PAGE, $type);

        $html = view('web/testimonials/_cards', [
            'items' => $result['items'],
        ], ['saveData' => false]);

        return $this->response->setJSON([
            'html'     => $html,
            'count'    => count($result['items']),
            'hasMore'  => $result['hasMore'],
            'nextPage' => $page + 1,
        ]);
    }

    /**
     * Next page of the before-footer testimonials section on public pages.
     * Cards stay in the vertical and horizontal grids.
     */
    public function homeFeed(): ResponseInterface
    {
        $page   = max(1, min(1000, (int) $this->request->getGet('page')));
        $result = model(TestimonialModel::class)->publishedPage($page, TestimonialModel::HOME_SECTION_PAGE);
        $groups = TestimonialModel::partitionSection($result['items']);

        return $this->response->setJSON([
            'verticalHtml'   => $this->sectionCards($groups['vertical'], 'vertical'),
            'horizontalHtml' => $this->sectionCards($groups['horizontal'], 'horizontal'),
            'count'          => count($result['items']),
            'hasMore'        => $result['hasMore'],
            'nextPage'       => $page + 1,
        ]);
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function sectionCards(array $items, string $variant): string
    {
        if ($items === []) {
            return '';
        }

        return view('partials/testimonial_section_cards', [
            'items'   => $items,
            'variant' => $variant,
        ], ['saveData' => false]);
    }

    private function mediaFilter(): ?string
    {
        $raw = strtolower(trim((string) $this->request->getGet('type')));

        return in_array($raw, TestimonialModel::MEDIA_TYPES, true) ? $raw : null;
    }
}
