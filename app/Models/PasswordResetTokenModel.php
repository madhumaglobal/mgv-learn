<?php

namespace App\Models;

use CodeIgniter\Model;

class PasswordResetTokenModel extends Model
{
    protected $table            = 'password_reset_tokens';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'user_id',
        'token_hash',
        'expires_at',
        'used_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'user_id'    => 'required|is_natural_no_zero',
        'token_hash' => 'required|exact_length[64]|alpha_numeric',
        'expires_at' => 'required|valid_date[Y-m-d H:i:s]',
        'used_at'    => 'permit_empty|valid_date[Y-m-d H:i:s]',
    ];

    /**
     * Returns an unused, unexpired token record for the given hash.
     *
     * @return array<string, mixed>|null
     */
    public function findUsable(string $tokenHash): ?array
    {
        return $this->where('token_hash', $tokenHash)
            ->where('used_at', null)
            ->where('expires_at >', gmdate('Y-m-d H:i:s'))
            ->first();
    }

    public function deleteForUser(int $userId): void
    {
        $this->where('user_id', $userId)->delete();
    }
}
