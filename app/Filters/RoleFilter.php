<?php

namespace App\Filters;

use App\Services\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Restricts a route to specific roles, e.g. `role:admin` or `role:student`.
 *
 * Users without the required role are sent to their own dashboard,
 * so students can never reach admin pages and vice versa.
 */
class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = service('auth')->user();

        if ($user === null) {
            return redirect()->route('web.login')->with('warning', 'Please sign in to continue.');
        }

        $allowedRoles = (array) $arguments;

        if ($allowedRoles !== [] && ! in_array($user['role'], $allowedRoles, true)) {
            return redirect()->route(AuthService::homeRouteFor((string) $user['role']))
                ->with('error', 'You do not have permission to access that page.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
