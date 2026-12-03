<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Enquiries submitted through the public contact form.
 */
class ContactMessageModel extends Model
{
    public const STATUS_NEW  = 'new';
    public const STATUS_READ = 'read';

    public const STATUSES = [self::STATUS_NEW, self::STATUS_READ];

    public const NOTIFY_SENT    = 'sent';
    public const NOTIFY_FAILED  = 'failed';
    public const NOTIFY_SKIPPED = 'skipped';

    protected $table            = 'contact_messages';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'name',
        'email',
        'subject',
        'message',
        'status',
        'notification_status',
        'user_id',
        'ip_address',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public function unreadCount(): int
    {
        return $this->where('status', self::STATUS_NEW)->countAllResults();
    }

    /**
     * @return array<string, int> Keys: all, new, read
     */
    public function statusCounts(): array
    {
        $counts = ['all' => 0, self::STATUS_NEW => 0, self::STATUS_READ => 0];

        $rows = $this->select('status, COUNT(*) AS total')->groupBy('status')->findAll();

        foreach ($rows as $row) {
            $counts['all'] += (int) $row['total'];

            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = (int) $row['total'];
            }
        }

        return $counts;
    }

    /**
     * Prepares the admin inbox query, newest first. Call paginate() on the result.
     */
    public function adminListing(?string $search = null, ?string $status = null): static
    {
        $this->orderBy('created_at', 'DESC')->orderBy('id', 'DESC');

        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $this->where('status', $status);
        }

        $search = trim((string) $search);

        if ($search !== '') {
            $this->groupStart()
                ->like('name', $search)
                ->orLike('email', $search)
                ->orLike('subject', $search)
                ->orLike('message', $search)
                ->groupEnd();
        }

        return $this;
    }
}
