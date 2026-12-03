<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

class UpdatesController extends BaseController
{
    public function index(): string
    {
        $update = service('updateCheck')->availableUpdate();

        return $this->render('admin/updates/index', [
            'pageTitle'        => 'Updates',
            'pageSubtitle'     => $update === null
                ? 'This site is running the latest release.'
                : 'MGV Learn ' . $update['version'] . ' is ready to install.',
            'activeNav'        => 'updates',
            'installedVersion' => $this->mgv->version,
            'availableUpdate'  => $update,
        ]);
    }

    public function check(): RedirectResponse
    {
        service('updateCheck')->forget();
        service('updateCheck')->availableUpdate();

        return redirect()->to(url_to('admin.updates'))->with('success', 'Checked for a new release.');
    }
}
