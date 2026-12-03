<?php

namespace App\Models;

use CodeIgniter\Model;

class OrderItemModel extends Model
{
    protected $table            = 'order_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'order_id',
        'course_id',
        'course_title',
        'price',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'order_id'     => 'required|is_natural_no_zero',
        'course_id'    => 'required|is_natural_no_zero',
        'course_title' => 'required|string|max_length[200]',
        'price'        => 'required|decimal|greater_than_equal_to[0]',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function forOrder(int $orderId): array
    {
        return $this->where('order_id', $orderId)
            ->orderBy('id', 'ASC')
            ->findAll();
    }
}
