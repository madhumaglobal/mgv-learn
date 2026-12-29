<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\ProBannerDismissal;
use CodeIgniter\HTTP\RedirectResponse;

class ProBannerController extends BaseController
{
    public function dismiss(): RedirectResponse
    {
        $dismissal = new ProBannerDismissal();

        return redirect()
            ->back()
            ->setCookie(
                ProBannerDismissal::COOKIE,
                $dismissal->today(),
                $dismissal->secondsUntilEndOfDay(),
            );
    }
}
