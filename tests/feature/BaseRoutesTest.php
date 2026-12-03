<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Smoke tests that do not require a migrated database.
 *
 * @internal
 */
final class BaseRoutesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testPublicHomeRouteLoads(): void
    {
        $result = $this->get('/');

        $result->assertOK();
        $result->assertSee('MGV Learn');
        $result->assertSee('Your Courses. Your Platform.');
    }

    public function testProtectedAreasRedirectGuestsToLogin(): void
    {
        $this->get('/student')->assertRedirectTo(url_to('web.login'));
        $this->get('/admin')->assertRedirectTo(url_to('admin.login'));
    }
}
