<?php

namespace App\Services;

use App\Exceptions\CourseManagementException;
use App\Libraries\ContentImages;
use App\Libraries\UploadStorage;
use App\Models\CourseModel;
use App\Models\LessonModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use RuntimeException;
use Throwable;

/**
 * Course lifecycle: create, update, publish/unpublish/archive, and safe deletion.
 *
 * Files are written before the database transaction and removed again if the
 * transaction fails; replaced or deleted files are only removed after commit.
 */
class CourseService
{
    private readonly CourseModel $courses;

    private readonly LessonModel $lessons;

    private readonly BaseConnection $db;

    public function __construct(private readonly UploadStorage $storage)
    {
        helper(['url', 'text']);

        $this->courses = model(CourseModel::class);
        $this->lessons = model(LessonModel::class);
        $this->db      = db_connect();
    }

    /**
     * @param array<string, mixed> $data Validated course fields (title, slug, descriptions, pricing)
     *
     * @return int New course ID
     */
    public function create(array $data, int $adminId, ?UploadedFile $thumbnail = null): int
    {
        $row = $this->normalizeFields($data);

        $row['slug']       = ($row['slug'] ?? '') !== '' ? $row['slug'] : $this->uniqueSlug((string) $row['title']);
        $row['status']     = CourseModel::STATUS_DRAFT;
        $row['sort_order'] = $this->courses->nextSortOrder();
        $row['created_by'] = $adminId;
        $row['thumbnail']  = $thumbnail !== null ? $this->storage->storeThumbnail($thumbnail) : null;

        try {
            $this->db->transException(true)->transStart();
            $id = $this->courses->insert($row, true);

            if ($id === false) {
                throw new RuntimeException('Course insert failed: ' . implode(' ', $this->courses->errors()));
            }

            $this->db->transComplete();
        } catch (Throwable $e) {
            $this->storage->delete(UploadStorage::THUMBNAILS, $row['thumbnail']);

            throw $e;
        }

        return (int) $id;
    }

    /**
     * @param array<string, mixed> $course Existing course row
     * @param array<string, mixed> $data   Validated course fields
     */
    public function update(array $course, array $data, ?UploadedFile $thumbnail = null, bool $removeThumbnail = false): void
    {
        $row       = $this->normalizeFields($data);
        $row['id'] = (int) $course['id'];

        if (($row['slug'] ?? '') === '') {
            $row['slug'] = $this->uniqueSlug((string) $row['title'], (int) $course['id']);
        }

        $oldThumbnail = $course['thumbnail'] ?? null;
        $newThumbnail = $thumbnail !== null ? $this->storage->storeThumbnail($thumbnail) : null;

        if ($newThumbnail !== null) {
            $row['thumbnail'] = $newThumbnail;
        } elseif ($removeThumbnail) {
            $row['thumbnail'] = null;
        }

        try {
            $this->db->transException(true)->transStart();

            if (! $this->courses->update((int) $course['id'], $row)) {
                throw new RuntimeException('Course update failed: ' . implode(' ', $this->courses->errors()));
            }

            $this->db->transComplete();
        } catch (Throwable $e) {
            $this->storage->delete(UploadStorage::THUMBNAILS, $newThumbnail);

            throw $e;
        }

        if (array_key_exists('thumbnail', $row) && $oldThumbnail !== null && $oldThumbnail !== $row['thumbnail']) {
            $this->storage->delete(UploadStorage::THUMBNAILS, $oldThumbnail);
        }

        if (array_key_exists('description', $row)) {
            ContentImages::prune($this->storage, $course['description'] ?? null, $row['description']);
        }
    }

    /**
     * @param array<string, mixed> $course
     *
     * @throws CourseManagementException When publishing a course without published lessons
     */
    public function changeStatus(array $course, string $status): void
    {
        if (! in_array($status, CourseModel::STATUSES, true)) {
            throw new CourseManagementException('Unknown course status.');
        }

        if ($status === CourseModel::STATUS_PUBLISHED) {
            if (CourseModel::isExternal($course)) {
                if (trim((string) ($course['external_url'] ?? '')) === '') {
                    throw new CourseManagementException('Add a payment or affiliate link before publishing this external course.');
                }
            } else {
                if ($this->publishedLessonCount((int) $course['id']) === 0) {
                    throw new CourseManagementException('Add at least one published lesson before publishing this course.');
                }

                if ($course['access_type'] === CourseModel::ACCESS_PAID && (float) $course['price'] <= 0) {
                    throw new CourseManagementException('Set a price above zero before publishing a paid course.');
                }
            }
        }

        $row = ['status' => $status];

        if ($status === CourseModel::STATUS_PUBLISHED && $course['status'] !== CourseModel::STATUS_PUBLISHED) {
            $row['published_at'] = gmdate('Y-m-d H:i:s');
        }

        if (! $this->courses->update((int) $course['id'], $row)) {
            throw new RuntimeException('Course status update failed: ' . implode(' ', $this->courses->errors()));
        }
    }

    /**
     * Permanently deletes a course with its curriculum and files. Courses with
     * enrollments or orders are refused so student and sales records survive;
     * archive those instead.
     *
     * @param array<string, mixed> $course
     *
     * @throws CourseManagementException
     */
    public function delete(array $course): void
    {
        $courseId = (int) $course['id'];

        if ($this->courses->hasEnrollmentsOrOrders($courseId)) {
            throw new CourseManagementException(
                'This course has enrollments or orders, so it cannot be deleted. Archive it instead to hide it while keeping student and sales records.'
            );
        }

        $attachments = array_column(
            $this->lessons->select('attachment')->where('course_id', $courseId)->where('attachment IS NOT NULL')->findAll(),
            'attachment'
        );

        $this->db->transException(true)->transStart();
        $this->db->table('lesson_progress')->where('course_id', $courseId)->delete();
        $this->db->table('lessons')->where('course_id', $courseId)->delete();
        $this->db->table('course_sections')->where('course_id', $courseId)->delete();
        $this->courses->delete($courseId);
        $this->db->transComplete();

        $this->storage->delete(UploadStorage::THUMBNAILS, $course['thumbnail'] ?? null);
        ContentImages::prune($this->storage, $course['description'] ?? null);

        foreach ($attachments as $attachment) {
            $this->storage->delete(UploadStorage::LESSON_FILES, $attachment);
        }
    }

    /**
     * Moves a published course back to draft when it no longer has any
     * published lessons, so students never see an empty course.
     *
     * @return bool Whether the course was unpublished
     */
    public function unpublishIfEmpty(int $courseId): bool
    {
        $course = $this->courses->find($courseId);

        if ($course === null || $course['status'] !== CourseModel::STATUS_PUBLISHED
            || CourseModel::isExternal($course)
            || $this->publishedLessonCount($courseId) > 0) {
            return false;
        }

        return $this->courses->update($courseId, ['status' => CourseModel::STATUS_DRAFT]);
    }

    public function publishedLessonCount(int $courseId): int
    {
        return $this->lessons->where('course_id', $courseId)
            ->where('status', LessonModel::STATUS_PUBLISHED)
            ->countAllResults();
    }

    /**
     * Builds a slug from a title that is unique across courses.
     */
    public function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = substr(url_title(convert_accented_characters($title), '-', true), 0, 200);
        $base = trim($base, '-') !== '' ? trim($base, '-') : 'course';
        $slug = $base;

        for ($suffix = 2; $this->slugTaken($slug, $ignoreId); $suffix++) {
            $slug = $base . '-' . $suffix;
        }

        return $slug;
    }

    private function slugTaken(string $slug, ?int $ignoreId): bool
    {
        $builder = $this->db->table('courses')->where('slug', $slug);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    /**
     * Empty descriptions become NULL; free courses carry no price; an empty sale price means no sale;
     * the featured flag is stored as 0 or 1.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function normalizeFields(array $data): array
    {
        foreach (['short_description', 'description'] as $field) {
            if (array_key_exists($field, $data) && trim((string) $data[$field]) === '') {
                $data[$field] = null;
            }
        }

        if (array_key_exists('is_featured', $data)) {
            $data['is_featured'] = in_array($data['is_featured'], [1, '1', true], true) ? 1 : 0;
        }

        if (array_key_exists('show_testimonials', $data)) {
            $data['show_testimonials'] = in_array($data['show_testimonials'], [1, '1', true], true) ? 1 : 0;
        }

        $accessType = (string) ($data['access_type'] ?? CourseModel::ACCESS_FREE);

        if ($accessType === CourseModel::ACCESS_FREE) {
            $data['price']                = '0.00';
            $data['sale_price']           = null;
            $data['external_url']         = null;
            $data['external_button_text'] = null;
            $data['external_new_tab']     = 1;

            return $data;
        }

        if ($accessType === CourseModel::ACCESS_EXTERNAL) {
            $price      = isset($data['price']) && trim((string) $data['price']) !== '' ? (float) $data['price'] : 0.0;
            $salePrice  = isset($data['sale_price']) && trim((string) $data['sale_price']) !== '' ? (float) $data['sale_price'] : null;
            $buttonText = trim((string) ($data['external_button_text'] ?? ''));

            $data['price']                = number_format(max(0.0, $price), 2, '.', '');
            $data['sale_price']           = ($price > 0.0 && $salePrice !== null && $salePrice > 0.0)
                ? number_format($salePrice, 2, '.', '')
                : null;
            $data['external_url']         = trim((string) ($data['external_url'] ?? ''));
            $data['external_button_text'] = $buttonText !== '' ? $buttonText : null;
            $data['external_new_tab']     = in_array($data['external_new_tab'] ?? 1, [1, '1', true], true) ? 1 : 0;

            return $data;
        }

        $data['price']                = number_format((float) $data['price'], 2, '.', '');
        $data['sale_price']           = isset($data['sale_price']) && $data['sale_price'] !== ''
            ? number_format((float) $data['sale_price'], 2, '.', '')
            : null;
        $data['external_url']         = null;
        $data['external_button_text'] = null;
        $data['external_new_tab']     = 1;

        return $data;
    }
}
