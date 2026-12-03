<?php

namespace App\Services;

use App\Exceptions\CourseManagementException;
use App\Libraries\UploadStorage;
use App\Libraries\VideoEmbed;
use App\Models\CourseSectionModel;
use App\Models\LessonModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use RuntimeException;
use Throwable;

/**
 * Course curriculum: sections and lessons, their ordering, and lesson media.
 *
 * Sort orders are kept as a contiguous 1..n sequence per parent and rewritten
 * inside a transaction whenever items are added, moved, or removed.
 */
class CurriculumService
{
    public const UP   = 'up';
    public const DOWN = 'down';

    private readonly CourseSectionModel $sections;

    private readonly LessonModel $lessons;

    private readonly BaseConnection $db;

    public function __construct(private readonly UploadStorage $storage)
    {
        helper(['url', 'text']);

        $this->sections = model(CourseSectionModel::class);
        $this->lessons  = model(LessonModel::class);
        $this->db       = db_connect();
    }

    /**
     * Sections in order, each with its ordered `lessons`.
     *
     * @param bool $publishedOnly Only published lessons; sections left empty are dropped
     *
     * @return list<array<string, mixed>>
     */
    public function outline(int $courseId, bool $publishedOnly = false): array
    {
        $bySection = [];

        foreach ($this->lessons->forCourse($courseId, $publishedOnly) as $lesson) {
            $bySection[(int) $lesson['section_id']][] = $lesson;
        }

        $outline = [];

        foreach ($this->sections->forCourse($courseId) as $section) {
            $section['lessons'] = $bySection[(int) $section['id']] ?? [];

            if ($publishedOnly && $section['lessons'] === []) {
                continue;
            }

            $outline[] = $section;
        }

        return $outline;
    }

    // ------------------------------------------------------------------
    // Sections
    // ------------------------------------------------------------------

    /**
     * @param array{title: string, description?: string|null} $data
     */
    public function createSection(int $courseId, array $data): int
    {
        $this->db->transException(true)->transStart();

        $id = $this->sections->insert([
            'course_id'   => $courseId,
            'title'       => $data['title'],
            'description' => $this->nullIfEmpty($data['description'] ?? null),
            'sort_order'  => $this->nextSortOrder('course_sections', 'course_id', $courseId),
        ], true);

        if ($id === false) {
            throw new RuntimeException('Section insert failed: ' . implode(' ', $this->sections->errors()));
        }

        $this->db->transComplete();

        return (int) $id;
    }

    /**
     * @param array<string, mixed>                             $section
     * @param array{title: string, description?: string|null} $data
     */
    public function updateSection(array $section, array $data): void
    {
        $updated = $this->sections->update((int) $section['id'], [
            'title'       => $data['title'],
            'description' => $this->nullIfEmpty($data['description'] ?? null),
        ]);

        if (! $updated) {
            throw new RuntimeException('Section update failed: ' . implode(' ', $this->sections->errors()));
        }
    }

    /**
     * Deletes a section with its lessons, their progress records, and files.
     *
     * @param array<string, mixed> $section
     */
    public function deleteSection(array $section): void
    {
        $sectionId = (int) $section['id'];
        $lessons   = $this->lessons->select('id, attachment')->where('section_id', $sectionId)->findAll();
        $lessonIds = array_map('intval', array_column($lessons, 'id'));

        $this->db->transException(true)->transStart();

        if ($lessonIds !== []) {
            $this->db->table('lesson_progress')->whereIn('lesson_id', $lessonIds)->delete();
            $this->db->table('lessons')->whereIn('id', $lessonIds)->delete();
        }

        $this->sections->delete($sectionId);
        $this->resequence('course_sections', 'course_id', (int) $section['course_id']);
        $this->db->transComplete();

        foreach ($lessons as $lesson) {
            $this->storage->delete(UploadStorage::LESSON_FILES, $lesson['attachment']);
        }
    }

    /**
     * @param array<string, mixed> $section
     *
     * @return bool False when the section is already first/last
     */
    public function moveSection(array $section, string $direction): bool
    {
        return $this->move('course_sections', 'course_id', $section, $direction);
    }

    // ------------------------------------------------------------------
    // Lessons
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $section Target section (must belong to the course)
     * @param array<string, mixed> $data    Validated lesson fields
     *
     * @return int New lesson ID
     */
    public function createLesson(array $section, array $data, ?UploadedFile $pdf = null): int
    {
        $courseId = (int) $section['course_id'];
        [$row, $newFile] = $this->lessonRow($data, null, $pdf);

        $row['course_id']  = $courseId;
        $row['section_id'] = (int) $section['id'];
        $row['slug']       = $this->uniqueLessonSlug($courseId, (string) $data['title']);

        try {
            $this->db->transException(true)->transStart();
            $row['sort_order'] = $this->nextSortOrder('lessons', 'section_id', (int) $section['id']);
            $id                = $this->lessons->insert($row, true);

            if ($id === false) {
                throw new RuntimeException('Lesson insert failed: ' . implode(' ', $this->lessons->errors()));
            }

            $this->db->transComplete();
        } catch (Throwable $e) {
            $this->storage->delete(UploadStorage::LESSON_FILES, $newFile);

            throw $e;
        }

        return (int) $id;
    }

    /**
     * @param array<string, mixed> $lesson  Existing lesson row
     * @param array<string, mixed> $section Target section (may differ from the current one)
     * @param array<string, mixed> $data    Validated lesson fields
     */
    public function updateLesson(array $lesson, array $section, array $data, ?UploadedFile $pdf = null): void
    {
        $lessonId    = (int) $lesson['id'];
        $courseId    = (int) $lesson['course_id'];
        $oldFile     = $lesson['attachment'] ?? null;
        $fromSection = (int) $lesson['section_id'];
        $toSection   = (int) $section['id'];

        [$row, $newFile] = $this->lessonRow($data, $oldFile, $pdf);

        if ($data['title'] !== $lesson['title']) {
            $row['slug'] = $this->uniqueLessonSlug($courseId, (string) $data['title'], $lessonId);
        }

        try {
            $this->db->transException(true)->transStart();

            if ($fromSection !== $toSection) {
                $row['section_id'] = $toSection;
                $row['sort_order'] = $this->nextSortOrder('lessons', 'section_id', $toSection);
            }

            if (! $this->lessons->update($lessonId, $row)) {
                throw new RuntimeException('Lesson update failed: ' . implode(' ', $this->lessons->errors()));
            }

            if ($fromSection !== $toSection) {
                $this->resequence('lessons', 'section_id', $fromSection);
            }

            $this->db->transComplete();
        } catch (Throwable $e) {
            $this->storage->delete(UploadStorage::LESSON_FILES, $newFile);

            throw $e;
        }

        if ($oldFile !== null && $oldFile !== $row['attachment']) {
            $this->storage->delete(UploadStorage::LESSON_FILES, $oldFile);
        }
    }

    /**
     * Deletes a lesson with its progress records and file.
     *
     * @param array<string, mixed> $lesson
     */
    public function deleteLesson(array $lesson): void
    {
        $this->db->transException(true)->transStart();
        $this->db->table('lesson_progress')->where('lesson_id', (int) $lesson['id'])->delete();
        $this->lessons->delete((int) $lesson['id']);
        $this->resequence('lessons', 'section_id', (int) $lesson['section_id']);
        $this->db->transComplete();

        $this->storage->delete(UploadStorage::LESSON_FILES, $lesson['attachment'] ?? null);
    }

    /**
     * @param array<string, mixed> $lesson
     *
     * @return bool False when the lesson is already first/last in its section
     */
    public function moveLesson(array $lesson, string $direction): bool
    {
        return $this->move('lessons', 'section_id', $lesson, $direction);
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * Builds the type-specific lesson columns. Media that does not belong to the
     * selected type is cleared.
     *
     * @param array<string, mixed> $data
     *
     * @return array{0: array<string, mixed>, 1: string|null} Row data and newly stored file (if any)
     *
     * @throws CourseManagementException
     */
    private function lessonRow(array $data, ?string $existingFile, ?UploadedFile $pdf): array
    {
        $type = (string) $data['lesson_type'];
        $row  = [
            'title'       => $data['title'],
            'lesson_type' => $type,
            'content'     => $this->nullIfEmpty($data['content'] ?? null),
            'duration'    => (int) ($data['duration'] ?? 0),
            'is_preview'  => (int) ($data['is_preview'] ?? 0) === 1 ? 1 : 0,
            'status'      => $data['status'],
            'video_url'   => null,
            'attachment'  => null,
        ];
        $newFile = null;

        if ($type === LessonModel::TYPE_VIDEO) {
            $row['video_url'] = VideoEmbed::normalize((string) ($data['video_url'] ?? ''));

            if ($row['video_url'] === null) {
                throw new CourseManagementException('Enter a supported YouTube or Vimeo video link.');
            }
        }

        if ($type === LessonModel::TYPE_PDF) {
            if ($pdf !== null) {
                $newFile = $this->storage->storePdf($pdf);
            }

            $row['attachment'] = $newFile ?? $existingFile;

            if ($row['attachment'] === null) {
                throw new CourseManagementException('Upload a PDF file for this lesson.');
            }
        }

        if ($type === LessonModel::TYPE_TEXT && $row['content'] === null) {
            throw new CourseManagementException('Add the lesson content.');
        }

        return [$row, $newFile];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function move(string $table, string $parentColumn, array $row, string $direction): bool
    {
        if (! in_array($direction, [self::UP, self::DOWN], true)) {
            return false;
        }

        $this->db->transException(true)->transStart();

        $ids    = $this->orderedIds($table, $parentColumn, (int) $row[$parentColumn]);
        $index  = array_search((int) $row['id'], $ids, true);
        $target = $direction === self::UP ? (int) $index - 1 : (int) $index + 1;

        if ($index === false || ! isset($ids[$target])) {
            $this->db->transComplete();

            return false;
        }

        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
        $this->resequence($table, $parentColumn, (int) $row[$parentColumn], $ids);
        $this->db->transComplete();

        return true;
    }

    /**
     * Rewrites sort_order as 1..n, in the given order or the current one.
     *
     * @param list<int>|null $orderedIds
     */
    private function resequence(string $table, string $parentColumn, int $parentId, ?array $orderedIds = null): void
    {
        $current = [];

        foreach ($this->db->table($table)->select('id, sort_order')->where($parentColumn, $parentId)->get()->getResultArray() as $item) {
            $current[(int) $item['id']] = (int) $item['sort_order'];
        }

        $orderedIds ??= $this->orderedIds($table, $parentColumn, $parentId);
        $now          = date('Y-m-d H:i:s');

        foreach (array_values($orderedIds) as $position => $id) {
            if (($current[$id] ?? null) !== $position + 1) {
                $this->db->table($table)->where('id', $id)->update(['sort_order' => $position + 1, 'updated_at' => $now]);
            }
        }
    }

    /**
     * @return list<int>
     */
    private function orderedIds(string $table, string $parentColumn, int $parentId): array
    {
        $rows = $this->db->table($table)
            ->select('id')
            ->where($parentColumn, $parentId)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        return array_map('intval', array_column($rows, 'id'));
    }

    private function nextSortOrder(string $table, string $parentColumn, int $parentId): int
    {
        $row = $this->db->table($table)
            ->selectMax('sort_order', 'max_order')
            ->where($parentColumn, $parentId)
            ->get()
            ->getRowArray();

        return (int) ($row['max_order'] ?? 0) + 1;
    }

    private function uniqueLessonSlug(int $courseId, string $title, ?int $ignoreId = null): string
    {
        $base = substr(url_title(convert_accented_characters($title), '-', true), 0, 200);
        $base = trim($base, '-') !== '' ? trim($base, '-') : 'lesson';
        $slug = $base;

        for ($suffix = 2; ; $suffix++) {
            $builder = $this->db->table('lessons')->where('course_id', $courseId)->where('slug', $slug);

            if ($ignoreId !== null) {
                $builder->where('id !=', $ignoreId);
            }

            if ($builder->countAllResults() === 0) {
                return $slug;
            }

            $slug = $base . '-' . $suffix;
        }
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
