<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\ContactMessageModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Admin → Enquiries: messages sent through the public contact form.
 */
class EnquiriesController extends BaseController
{
    private const PER_PAGE = 20;

    public function index(): string
    {
        $messages = model(ContactMessageModel::class);
        $search   = trim((string) $this->request->getGet('q'));
        $status   = (string) $this->request->getGet('status');

        if (! in_array($status, ContactMessageModel::STATUSES, true)) {
            $status = '';
        }

        $search = mb_substr($search, 0, 100);
        $rows   = $messages->adminListing($search, $status !== '' ? $status : null)->paginate(self::PER_PAGE);

        return $this->render('admin/enquiries/index', [
            'pageTitle'    => 'Enquiries',
            'pageSubtitle' => 'Messages sent through your Contact page.',
            'activeNav'    => 'enquiries',
            'enquiries'    => $rows,
            'pager'        => $messages->pager,
            'counts'       => model(ContactMessageModel::class)->statusCounts(),
            'search'       => $search,
            'status'       => $status,
            'mailReady'    => service('siteMail')->isConfigured(),
        ]);
    }

    public function show(int $id): string
    {
        $messages = model(ContactMessageModel::class);
        $enquiry  = $this->findEnquiry($id);

        if ($enquiry['status'] === ContactMessageModel::STATUS_NEW) {
            $messages->update($id, ['status' => ContactMessageModel::STATUS_READ]);
            $enquiry['status'] = ContactMessageModel::STATUS_READ;
        }

        return $this->render('admin/enquiries/show', [
            'pageTitle'    => $enquiry['subject'] !== '' ? (string) $enquiry['subject'] : 'Enquiry from ' . $enquiry['name'],
            'pageSubtitle' => 'Received ' . format_datetime($enquiry['created_at']),
            'activeNav'    => 'enquiries',
            'enquiry'      => $enquiry,
        ]);
    }

    public function toggleRead(int $id): RedirectResponse
    {
        $enquiry = $this->findEnquiry($id);
        $next    = $enquiry['status'] === ContactMessageModel::STATUS_NEW
            ? ContactMessageModel::STATUS_READ
            : ContactMessageModel::STATUS_NEW;

        model(ContactMessageModel::class)->update($id, ['status' => $next]);

        return redirect()->to($this->listUrl())->with('success', $next === ContactMessageModel::STATUS_READ ? 'Marked as read.' : 'Marked as unread.');
    }

    public function delete(int $id): RedirectResponse
    {
        $this->findEnquiry($id);
        model(ContactMessageModel::class)->delete($id);

        return redirect()->to(url_to('admin.enquiries'))->with('success', 'Enquiry deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function findEnquiry(int $id): array
    {
        $enquiry = model(ContactMessageModel::class)->find($id);

        if ($enquiry === null) {
            throw PageNotFoundException::forPageNotFound('Enquiry not found.');
        }

        return $enquiry;
    }

    private function listUrl(): string
    {
        return url_to('admin.enquiries');
    }
}
