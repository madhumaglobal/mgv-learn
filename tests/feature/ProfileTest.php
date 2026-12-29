<?php

use App\Libraries\UploadStorage;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class ProfileTest extends FeatureTestCase
{
    public function testAdminProfileShowsEmailAndHidesItFromTheHeader(): void
    {
        $admin = $this->createUser([
            'name'  => 'Amit Kumar',
            'email' => 'amit@example.com',
            'role'  => UserModel::ROLE_ADMIN,
        ]);

        $page = $this->actingAs($admin)->get('/admin/profile');
        $page->assertOK();
        $page->assertSee('amit@example.com');
        $page->assertSee('Save profile');
        $html = (string) $page->getBody();
        $this->assertStringContainsString('name="name"', $html);
        $this->assertStringContainsString('name="avatar"', $html);
        $this->assertStringNotContainsString('name="email"', $html);
        $this->assertSame(1, preg_match('/<button[^>]*mgv-account-menu__toggle[\s\S]*?<\/button>/', $html, $toggle));
        $this->assertStringContainsString('Amit Kumar', $toggle[0]);
        $this->assertStringNotContainsString('amit@example.com', $toggle[0]);
    }

    public function testAdminCanChangeNameAndProfilePhoto(): void
    {
        $admin = $this->createUser([
            'name'  => 'Old Name',
            'email' => 'boss@example.com',
            'role'  => UserModel::ROLE_ADMIN,
        ]);

        $this->actingAs($admin)->post('/admin/profile', ['name' => 'A'])->assertRedirect();
        $this->assertArrayHasKey('name', $_SESSION['_ci_validation_errors'] ?? []);
        $this->assertSame('Old Name', model(UserModel::class)->find($admin['id'])['name']);

        $saved = $this->actingAs($admin)->postWithFiles('/admin/profile', ['name' => 'New Name'], [
            'avatar' => $this->fileEntry($this->makePng(80, 40), 'photo.png'),
        ]);
        $saved->assertRedirectTo(url_to('admin.profile'));
        $saved->assertSessionHas('success', 'Your profile has been updated.');

        $updated = model(UserModel::class)->find($admin['id']);
        $this->assertSame('New Name', $updated['name']);
        $this->assertSame('boss@example.com', $updated['email']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', (string) $updated['avatar']);

        $path = service('uploadStorage')->path(UploadStorage::AVATARS, $updated['avatar']);
        $this->assertNotNull($path);
        $this->assertSame([256, 256], array_slice(getimagesize($path) ?: [], 0, 2));

        $page = $this->actingAs($admin)->get('/admin/profile');
        $body = (string) $page->getBody();
        $this->assertStringContainsString('value="New Name"', $body);
        $this->assertStringContainsString('/media/avatars/' . str_replace('.', '-', $updated['avatar']), $body);

        $owner = $this->actingAs($admin)->get('/media/avatars/' . $updated['avatar']);
        $owner->assertStatus(200);
        $owner->assertHeader('Content-Type', 'image/png');
        $owner->assertHeader('Cache-Control', 'private, no-store');

        $other = $this->createUser(['email' => 'other@example.com']);

        try {
            $this->actingAs($other)->get('/media/avatars/' . $updated['avatar']);
            $this->fail('Another student must not open this profile photo.');
        } catch (PageNotFoundException) {
        }

        try {
            $this->withSession([])->get('/media/avatars/' . $updated['avatar']);
            $this->fail('Guests must not open a profile photo.');
        } catch (PageNotFoundException) {
        }

        $adminView = $this->actingAs($admin)->get('/admin');
        $adminView->assertSee('/media/avatars/' . str_replace('.', '-', $updated['avatar']));
        $this->assertSame(1, preg_match('/<button[^>]*mgv-account-menu__toggle[\s\S]*?<\/button>/', (string) $adminView->getBody(), $toggle));
        $this->assertStringContainsString('New Name', $toggle[0]);
        $this->assertStringNotContainsString('boss@example.com', $toggle[0]);

        $removed = $this->actingAs($admin)->post('/admin/profile', [
            'name'          => 'New Name',
            'remove_avatar' => '1',
        ]);
        $removed->assertRedirectTo(url_to('admin.profile'));
        $this->assertNull(model(UserModel::class)->find($admin['id'])['avatar']);
        $this->assertSame([], $this->storedFiles(UploadStorage::AVATARS));
    }

    public function testStudentCanUpdateProfilePhotoWithoutChangingEmail(): void
    {
        $student = $this->createUser(['name' => 'Sam Student', 'email' => 'sam@example.com']);

        $page = $this->actingAs($student)->get('/student/profile');
        $page->assertOK();
        $page->assertSee('Profile photo');
        $html = (string) $page->getBody();
        $this->assertSame(1, preg_match('/<header class="mgv-topbar">[\s\S]*?<\/header>/', $html, $topbar));
        $this->assertStringContainsString('Sam Student', $topbar[0]);
        $this->assertStringNotContainsString('sam@example.com', $topbar[0]);

        $saved = $this->actingAs($student)->postWithFiles('/student/profile', [
            'name'  => 'Sam Learner',
            'email' => 'sam@example.com',
        ], [
            'avatar' => $this->fileEntry($this->makePng(40, 40), 'me.png'),
        ]);
        $saved->assertRedirectTo(url_to('student.profile'));

        $updated = model(UserModel::class)->find($student['id']);
        $this->assertSame('Sam Learner', $updated['name']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', (string) $updated['avatar']);
    }
}
