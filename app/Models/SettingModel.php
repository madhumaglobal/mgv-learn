<?php

namespace App\Models;

use CodeIgniter\Model;

class SettingModel extends Model
{
    protected $table            = 'settings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'setting_key',
        'setting_value',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'id'            => 'permit_empty|is_natural_no_zero',
        'setting_key'   => 'required|string|max_length[120]|is_unique[settings.setting_key,id,{id}]',
        'setting_value' => 'permit_empty|string',
    ];

    public function getValue(string $key, ?string $default = null): ?string
    {
        $row = $this->where('setting_key', $key)->first();

        if ($row === null) {
            return $default;
        }

        return $row['setting_value'];
    }

    public function setValue(string $key, ?string $value): bool
    {
        $existing = $this->where('setting_key', $key)->first();

        if ($existing !== null) {
            return (bool) $this->update($existing['id'], [
                'id'            => $existing['id'],
                'setting_key'   => $key,
                'setting_value' => $value,
            ]);
        }

        return $this->insert([
            'setting_key'   => $key,
            'setting_value' => $value,
        ]) !== false;
    }

    /**
     * @return array<string, string|null>
     */
    public function getAllKeyValue(): array
    {
        $rows = $this->findAll();
        $map  = [];

        foreach ($rows as $row) {
            $map[$row['setting_key']] = $row['setting_value'];
        }

        return $map;
    }
}
