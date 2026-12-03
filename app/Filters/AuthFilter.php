<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Requires an authenticated, active user.
 *
 * Usage: `auth` (redirects to the student login) or `auth:admin`
 * (redirects to the admin login). The requested URL is remembered for GET
 * requests so the user returns to it after signing in.
 */
class AuthFilter implements FilterInterface
{
    public const INTENDED_URL_KEY = 'pankh_intended_url';

    public function before(RequestInterface $request, $arguments = null)
    {
        if (service('auth')->check()) {
            return null;
        }

        if ($request instanceof IncomingRequest && $request->getMethod() === 'GET') {
            $query = $request->getUri()->getQuery();
            session()->set(self::INTENDED_URL_KEY, current_url() . ($query !== '' ? '?' . $query : ''));
        }

        $loginRoute = in_array('admin', (array) $arguments, true) ? 'admin.login' : 'web.login';

        return redirect()->route($loginRoute)->with('warning', 'Please sign in to continue.');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
