<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Exceptions\EnrollmentException;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

class EnrollmentController extends BaseController
{
    public function index(): string
    {
        $search      = mb_substr(trim((string) $this->request->getGet('q')), 0, 100);
        $enrollments = model(EnrollmentModel::class);

        return $this->render('admin/enrollments/index', [
            'pageTitle'    => 'Enrollments',
            'pageSubtitle' => 'Course access granted to students.',
            'activeNav'    => 'enrollments',
            'enrollments'  => $enrollments->adminListing($search)->paginate(20),
            'pager'        => $enrollments->pager,
            'search'       => $search,
            'courses'      => model(CourseModel::class)
                ->select('id, title, status, access_type')
                ->whereIn('status', [CourseModel::STATUS_PUBLISHED, CourseModel::STATUS_DRAFT])
                ->orderBy('title', 'ASC')
                ->findAll(),
        ]);
    }

    /**
     * Manually enrolls a student, e.g. after an offline payment.
     */
    public function create(): RedirectResponse
    {
        $listUrl = url_to('admin.enrollments');
        $post    = [
            'email'     => strtolower(trim((string) $this->request->getPost('email'))),
            'course_id' => trim((string) $this->request->getPost('course_id')),
        ];

        $rules = [
            'email'     => ['label' => 'Student email', 'rules' => 'required|valid_email|max_length[191]'],
            'course_id' => [
                'label'  => 'Course',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[courses.id]',
                'errors' => ['is_not_unique' => 'Choose a course from the list.'],
            ],
        ];

        if (! $this->validateData($post, $rules)) {
            return $this->redirectWithInput($listUrl);
        }

        $student = model(UserModel::class)->findByEmail($post['email']);

        if ($student === null || $student['role'] !== UserModel::ROLE_STUDENT) {
            return $this->redirectWithInput($listUrl, ['email' => 'No student account uses this email address.']);
        }

        $course = model(CourseModel::class)->find((int) $post['course_id']);

        if ($course['status'] === CourseModel::STATUS_ARCHIVED) {
            return $this->redirectWithInput($listUrl, ['course_id' => 'Archived courses cannot take new enrollments.']);
        }

        try {
            $enrollment = service('enrollments')->enrollManual((int) $student['id'], (int) $course['id']);
        } catch (EnrollmentException $e) {
            return $this->redirectWithInput($listUrl, [], $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'Manual enrollment failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($listUrl, [], 'The enrollment could not be created. Please try again.');
        }

        if (! EnrollmentModel::grantsAccess($enrollment)) {
            return redirect()->to($listUrl)->with('info', sprintf(
                '%s was added to “%s” with status “%s” (matching the default enrollment status setting). Restore access when ready.',
                $student['name'],
                $course['title'],
                $enrollment['status']
            ));
        }

        $note = $course['status'] === CourseModel::STATUS_PUBLISHED
            ? ''
            : ' They will see it once the course is published.';

        return redirect()->to($listUrl)->with('success', sprintf('%s is now enrolled in “%s”.%s', $student['name'], $course['title'], $note));
    }

    public function updateStatus(int $enrollmentId): RedirectResponse
    {
        $listUrl = url_to('admin.enrollments');
        $status  = (string) $this->request->getPost('status');

        try {
            service('enrollments')->changeStatus($enrollmentId, $status);
        } catch (EnrollmentException $e) {
            return redirect()->to($listUrl)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'Changing enrollment {id} status failed: {message}', ['id' => $enrollmentId, 'message' => $e->getMessage()]);

            return redirect()->to($listUrl)->with('error', 'The enrollment could not be updated. Please try again.');
        }

        return redirect()->to($listUrl)->with('success', $status === EnrollmentModel::STATUS_SUSPENDED
            ? 'Access suspended. The student can no longer open protected lessons in this course.'
            : 'Access restored.');
    }
}
