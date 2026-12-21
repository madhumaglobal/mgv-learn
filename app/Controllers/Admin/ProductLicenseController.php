<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Exceptions\ProductProException;
use CodeIgniter\HTTP\RedirectResponse;

class ProductLicenseController extends BaseController
{
    public function index(): string
    {
        $license = service('productProLicense');
        $support = service('vendorSupport');

        return $this->render('admin/license/index', [
            'pageTitle'    => 'Pro license',
            'pageSubtitle' => 'Activate a Pro license for this site. The free MGV Learn features stay available either way.',
            'activeNav'    => 'license',
            'isPro'        => $license->isPro(),
            'prefix'       => $license->prefix(),
            'expiresAt'    => $license->expiresAt(),
            'vendor'       => $support->vendor(),
            'canEncrypt'   => $this->settings->canEncryptSecrets(),
        ]);
    }

    public function activate(): RedirectResponse
    {
        $formUrl = url_to('admin.license');
        $raw     = (array) $this->request->getPost();
        $key     = is_string($raw['license_key'] ?? null) ? trim($raw['license_key']) : '';

        if (! $this->validateData(['license_key' => $key], [
            'license_key' => ['label' => 'License key', 'rules' => 'required|string|min_length[8]|max_length[191]'],
        ])) {
            return $this->redirectWithInput($formUrl);
        }

        try {
            service('productProLicense')->activate($key, $this->settings->siteUrl());
        } catch (ProductProException $e) {
            return $this->redirectWithInput($formUrl, [], $e->getMessage());
        }

        return redirect()->to($formUrl)->with('success', 'Pro is active on this site.');
    }

    public function remove(): RedirectResponse
    {
        service('productProLicense')->clear();

        return redirect()->to(url_to('admin.license'))
            ->with('success', 'The Pro license was removed from this site.');
    }
}
