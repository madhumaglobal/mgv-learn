<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\CourseModel;
use App\Models\MenuItemModel;
use App\Models\PageModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

/**
 * Admin → Pages: create and edit custom public pages (served at /p/{slug}).
 */
class PagesController extends BaseController
{
    public function index(): string
    {
        return $this->render('admin/pages/index', [
            'pageTitle'    => 'Pages',
            'pageSubtitle' => 'Edit the content of your website pages.',
            'activeNav'    => 'pages',
            'pages'        => model(PageModel::class)->adminListing(),
        ]);
    }

    public function new(): string
    {
        return $this->render('admin/pages/form', [
            'pageTitle'    => 'New page',
            'pageSubtitle' => 'Pages are saved as drafts until you publish them.',
            'activeNav'    => 'pages',
            'page'         => null,
            'formAction'   => url_to('admin.pages.create'),
        ]);
    }

    public function create(): RedirectResponse
    {
        $formUrl = url_to('admin.pages.new');
        $data    = $this->pageInput();
        $errors  = $this->validatePage($data, null);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $pages = model(PageModel::class);

        if ($data['slug'] === '') {
            $data['slug'] = $pages->uniqueSlug($data['title']);
        }

        try {
            $id = $pages->insert($data, true);
        } catch (Throwable $e) {
            log_message('error', 'Creating page failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The page could not be saved. Please try again.');
        }

        return redirect()->to(url_to('admin.pages.edit', (int) $id))->with('success', 'Page saved.');
    }

    public function edit(int $id): string
    {
        $page = $this->findPage($id);

        return $this->render('admin/pages/form', [
            'pageTitle'    => (string) $page['title'],
            'pageSubtitle' => 'Edit page content and visibility.',
            'activeNav'    => 'pages',
            'page'         => $page,
            'formAction'   => url_to('admin.pages.update', $id),
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $page    = $this->findPage($id);
        $formUrl = url_to('admin.pages.edit', $id);
        $data    = $this->pageInput();
        $errors  = $this->validatePage($data, $id);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $pages = model(PageModel::class);

        if ($data['slug'] === '') {
            $data['slug'] = $pages->uniqueSlug($data['title'], $id);
        }

        $db = db_connect();
        $db->transStart();

        try {
            $pages->update($id, $data);

            // Keep menu links pointing at this page when its URL slug changes.
            if ($data['slug'] !== $page['slug']) {
                $db->table('menu_items')
                    ->where('link_type', MenuItemModel::TYPE_PAGE)
                    ->where('target', $page['slug'])
                    ->update(['target' => $data['slug']]);
            }

            $db->transComplete();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Updating page {id} failed: {message}', ['id' => $id, 'message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The page could not be saved. Please try again.');
        }

        if ($db->transStatus() === false) {
            return $this->redirectWithInput($formUrl, [], 'The page could not be saved. Please try again.');
        }

        return redirect()->to($formUrl)->with('success', 'Page saved.');
    }

    public function delete(int $id): RedirectResponse
    {
        $page = $this->findPage($id);
        $db   = db_connect();

        $db->transStart();

        // A removed menu item takes its dropdown items with it.
        $menuIds = $db->table('menu_items')
            ->select('id')
            ->where('link_type', MenuItemModel::TYPE_PAGE)
            ->where('target', $page['slug'])
            ->get()
            ->getResultArray();

        foreach ($menuIds as $menuRow) {
            model(MenuItemModel::class)->deleteWithChildren((int) $menuRow['id']);
        }

        model(PageModel::class)->delete($id);
        $db->transComplete();

        if ($db->transStatus() === false) {
            return redirect()->to(url_to('admin.pages.edit', $id))->with('error', 'The page could not be deleted. Please try again.');
        }

        return redirect()->to(url_to('admin.pages'))
            ->with('success', sprintf('Page “%s” was deleted along with any menu links to it.', $page['title']));
    }

    /**
     * @return array<string, mixed>
     */
    private function findPage(int $id): array
    {
        $page = model(PageModel::class)->find($id);

        if ($page === null) {
            throw PageNotFoundException::forPageNotFound('Page not found.');
        }

        return $page;
    }

    /**
     * @return array{title: string, slug: string, content: string, meta_description: string, status: string, show_in_footer: int}
     */
    private function pageInput(): array
    {
        $string = function (string $key): string {
            $value = $this->request->getPost($key);

            return is_string($value) ? trim($value) : '';
        };

        return [
            'title'             => $string('title'),
            'slug'              => strtolower($string('slug')),
            'content'           => trim(str_replace(["\r\n", "\r"], "\n", (string) ($this->request->getPost('content') ?? ''))),
            'meta_description'  => $string('meta_description'),
            'status'            => $string('status'),
            'show_in_footer'    => $string('show_in_footer') === '1' ? 1 : 0,
            'show_testimonials' => $this->request->getPost('show_testimonials') === null
                ? 1
                : ($string('show_testimonials') === '1' ? 1 : 0),
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, string>
     */
    private function validatePage(array $data, ?int $ignoreId): array
    {
        $rules = [
            'title'             => ['label' => 'Title', 'rules' => 'required|string|min_length[2]|max_length[200]|regex_match[/^[^\r\n]*$/]'],
            'slug'              => [
                'label'  => 'URL slug',
                'rules'  => 'permit_empty|min_length[2]|max_length[150]|regex_match[' . CourseModel::SLUG_PATTERN . ']',
                'errors' => ['regex_match' => 'Use lowercase letters, numbers, and single hyphens only.'],
            ],
            'content'           => ['label' => 'Content', 'rules' => 'permit_empty|string|max_length[20000]'],
            'meta_description'  => ['label' => 'Search description', 'rules' => 'permit_empty|string|max_length[255]|regex_match[/^[^\r\n]*$/]'],
            'status'            => ['label' => 'Status', 'rules' => 'required|in_list[' . implode(',', PageModel::STATUSES) . ']'],
            'show_in_footer'    => ['label' => 'Footer link', 'rules' => 'required|in_list[0,1]'],
            'show_testimonials' => ['label' => 'Show testimonials', 'rules' => 'required|in_list[0,1]'],
        ];

        $errors = $this->validateData($data, $rules) ? [] : $this->validator->getErrors();
        $pages  = model(PageModel::class);

        if (! isset($errors['slug']) && $data['slug'] !== '') {
            if (in_array($data['slug'], PageModel::RESERVED_SLUGS, true)) {
                $errors['slug'] = 'This slug is reserved. Choose a different one.';
            } elseif ($pages->slugTaken($data['slug'], $ignoreId)) {
                $errors['slug'] = 'Another page already uses this URL slug.';
            }
        }

        return $errors;
    }
}
