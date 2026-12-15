<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'title',
    'description',
    'venue',
    'event_date',
    'price',
    'total_stock',
    'available_stock',
    'sale_start_at',
    'sale_end_at',
    'status',
])]
class Ticket extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_SOLD_OUT = 'sold_out';

    public const STATUS_CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'total_stock' => 'integer',
            'available_stock' => 'integer',
            'event_date' => 'datetime',
            'sale_start_at' => 'datetime',
            'sale_end_at' => 'datetime',
        ];
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
