<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Exceptions\UpdateException;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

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
        service('installationReport')->forget();
        service('updateCheck')->availableUpdate();
        service('installationReport')->report();

        return redirect()->to(url_to('admin.updates'))->with('success', 'Checked for a new release.');
    }

    public function install(): RedirectResponse
    {
        $update = service('updateCheck')->availableUpdate();

        if ($update === null) {
            return redirect()->to(url_to('admin.updates'))->with('error', 'There is no update to install.');
        }

        try {
            service('releaseUpdater')->install($update['version']);
        } catch (UpdateException $exception) {
            return redirect()->to(url_to('admin.updates'))->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Release install failed: {message}', ['message' => $exception->getMessage()]);

            return redirect()->to(url_to('admin.updates'))->with('error', 'The update could not be installed. Nothing was changed.');
        }

        service('updateCheck')->forget();
        service('installationReport')->forget();

        return redirect()->to(url_to('admin.updates'))
            ->with('success', 'MGV Learn ' . $update['version'] . ' is installed. A backup of the previous release was saved first.');
    }
}
