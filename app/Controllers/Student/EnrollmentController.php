<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Exceptions\EnrollmentException;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class EnrollmentController extends BaseController
{
    /**
     * Landing point after a guest clicks "Enroll" and signs in. Sends the student
     * to the course (or straight into it when already enrolled) without enrolling.
     */
    public function start(string $slug): RedirectResponse
    {
        $course     = $this->findCourse($slug);
        $enrollment = service('learning')->enrollment((int) $this->auth->id(), (int) $course['id']);

        if (EnrollmentModel::grantsAccess($enrollment)) {
            return redirect()->to(url_to('student.learn', $course['slug']));
        }

        $message = $course['access_type'] === CourseModel::ACCESS_FREE && $enrollment === null
            ? 'You are signed in. Select “Enroll for free” to join this course.'
            : null;

        $redirect = redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll');

        return $message !== null ? $redirect->with('info', $message) : $redirect;
    }

    public function enroll(string $slug): RedirectResponse
    {
        $course     = $this->findCourse($slug);
        $courseUrl  = url_to('web.courses.show', $course['slug']);
        $userId     = (int) $this->auth->id();
        $enrollment = service('learning')->enrollment($userId, (int) $course['id']);

        if (EnrollmentModel::grantsAccess($enrollment)) {
            return redirect()->to(url_to('student.learn', $course['slug']))->with('info', 'You are already enrolled in this course.');
        }

        if ($enrollment !== null) {
            return redirect()->to($courseUrl)->with('error', 'Your access to this course is suspended. Please contact us.');
        }

        if ($course['access_type'] !== CourseModel::ACCESS_FREE) {
            return redirect()->to($courseUrl)->with('error', 'This course requires purchase before you can enroll.');
        }

        try {
            $created = service('enrollments')->enrollFree($userId, (int) $course['id']);
        } catch (EnrollmentException $e) {
            return redirect()->to($courseUrl)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'Enrolling user {user} in course {course} failed: {message}', [
                'user' => $userId, 'course' => $course['id'], 'message' => $e->getMessage(),
            ]);

            return redirect()->to($courseUrl)->with('error', 'We could not enroll you right now. Please try again.');
        }

        if (! EnrollmentModel::grantsAccess($created)) {
            return redirect()->to($courseUrl)
                ->with('info', 'Your enrollment in “' . $course['title'] . '” has been recorded and is awaiting administrator approval.');
        }

        return redirect()->to(url_to('student.learn', $course['slug']))
            ->with('success', 'You are enrolled in “' . $course['title'] . '”. Happy learning!');
    }

    /**
     * @return array<string, mixed>
     */
    private function findCourse(string $slug): array
    {
        return model(CourseModel::class)->findPublishedBySlug($slug) ?? throw PageNotFoundException::forPageNotFound();
    }
}
