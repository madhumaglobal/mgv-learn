<?php

namespace App\Controllers\Web;

use App\Controllers\BaseController;
use App\Models\BlogPostModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\MGV;

/**
 * Public blog index and individual posts.
 */
class BlogController extends BaseController
{
    public function index(): string
    {
        $posts = model(BlogPostModel::class);
        $items = $posts->publishedPage();
        $name  = (string) $this->settings->get('site_name', config(MGV::class)->appName);

        return $this->render('web/blog/index', [
            'pageTitle'       => 'Blog',
            'metaDescription' => 'Articles and updates from ' . $name . '.',
            'activeNav'       => 'blog',
            'posts'           => $items,
            'pager'           => $posts->pager,
            'sharePage'       => true,
            'canonicalUrl'    => url_to('web.blog'),
            'ogType'          => 'website',
            'showTestimonials' => false,
        ]);
    }

    public function show(string $slug): string
    {
        $post = model(BlogPostModel::class)->findPublishedBySlug($slug);

        if ($post === null) {
            throw PageNotFoundException::forPageNotFound('Post not found.');
        }

        $searchTitle = trim((string) ($post['meta_title'] ?? ''));

        return $this->render('web/blog/show', [
            'pageTitle'        => (string) $post['title'],
            'documentTitle'    => $searchTitle !== '' ? $searchTitle : (string) $post['title'],
            'metaDescription'  => $this->description($post),
            'activeNav'        => 'blog',
            'post'             => $post,
            'imageUrl'         => blog_image_url(isset($post['featured_image']) ? (string) $post['featured_image'] : null),
            'sharePage'        => true,
            'canonicalUrl'     => url_to('web.blog.show', $post['slug']),
            'ogType'           => 'article',
            'ogImage'          => blog_image_url(isset($post['featured_image']) ? (string) $post['featured_image'] : null),
            'publishedTime'    => $this->publishedTime($post),
            'showTestimonials' => false,
        ]);
    }

    /**
     * @param array<string, mixed> $post
     */
    private function description(array $post): string
    {
        $meta = trim((string) ($post['meta_description'] ?? ''));

        if ($meta !== '') {
            return $meta;
        }

        $excerpt = trim((string) ($post['excerpt'] ?? ''));

        if ($excerpt !== '') {
            return $excerpt;
        }

        $content = (string) preg_replace('#^!\[[^\]\r\n]*\]\(/media/content/[^)\s]+\)$#m', '', (string) ($post['content'] ?? ''));
        $plain   = trim((string) preg_replace('/\s+/', ' ', strip_tags($content)));

        return mb_substr($plain, 0, 160);
    }

    /**
     * @param array<string, mixed> $post
     */
    private function publishedTime(array $post): string
    {
        $published = trim((string) ($post['published_at'] ?? ''));

        if ($published === '') {
            return '';
        }

        $timestamp = strtotime($published);

        return $timestamp === false ? '' : date('c', $timestamp);
    }
}
