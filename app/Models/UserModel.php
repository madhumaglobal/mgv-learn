<?php

namespace App\Models;

use App\Libraries\PasswordHasher;
use CodeIgniter\Model;

class UserModel extends Model
{
    public const ROLE_ADMIN   = 'admin';
    public const ROLE_STUDENT = 'student';

    public const STATUS_ACTIVE    = 'active';
    public const STATUS_INACTIVE  = 'inactive';
    public const STATUS_SUSPENDED = 'suspended';

    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'name',
        'avatar',
        'email',
        'password',
        'role',
        'status',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'id'       => 'permit_empty|is_natural_no_zero',
        'name'     => 'required|string|min_length[2]|max_length[150]',
        'email'    => 'required|valid_email|max_length[191]|is_unique[users.email,id,{id}]',
        'password' => 'required|string|min_length[8]|max_length[255]',
        'role'     => 'required|in_list[admin,student]',
        'status'   => 'required|in_list[active,inactive,suspended]',
    ];

    protected $validationMessages = [
        'email' => [
            'is_unique' => 'An account with this email address already exists.',
        ],
    ];

    protected $beforeInsert = ['normalizeEmail', 'hashPassword'];
    protected $beforeUpdate = ['normalizeEmail', 'hashPassword'];

    public function validate($row): bool
    {
        if (is_array($row) && isset($row['email']) && is_string($row['email'])) {
            $row['email'] = strtolower(trim($row['email']));
        }

        return parent::validate($row);
    }

    /**
     * Prepares a student listing query with enrollment counts. Never selects password hashes.
     */
    public function studentListing(): static
    {
        $users       = $this->db->prefixTable('users');
        $enrollments = $this->db->prefixTable('enrollments');

        return $this->select('users.id, users.name, users.email, users.status, users.created_at')
            ->select("(SELECT COUNT(*) FROM {$enrollments} WHERE {$enrollments}.user_id = {$users}.id) AS enrollment_count", false)
            ->where('users.role', self::ROLE_STUDENT)
            ->orderBy('users.created_at', 'DESC')
            ->orderBy('users.id', 'DESC');
    }

    public function findByEmail(string $email): ?array
    {
        $normalized = strtolower(trim($email));

        return $this->where('email', $normalized)->first();
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function normalizeEmail(array $data): array
    {
        if (isset($data['data']['email']) && is_string($data['data']['email'])) {
            $data['data']['email'] = strtolower(trim($data['data']['email']));
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function hashPassword(array $data): array
    {
        if (! isset($data['data']['password']) || ! is_string($data['data']['password']) || $data['data']['password'] === '') {
            return $data;
        }

        $hasher = new PasswordHasher();

        if (! $hasher->isHashed($data['data']['password'])) {
            $data['data']['password'] = $hasher->hash($data['data']['password']);
        }

        return $data;
    }
}
