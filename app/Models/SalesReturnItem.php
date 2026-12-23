<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesReturnItem extends Model
{
    use HasFactory;

    public const DISPOSITION_RESTOCK = 'restock';

    public const DISPOSITION_DAMAGED = 'damaged';

    protected $fillable = [
        'sales_return_id',
        'sale_item_id',
        'quantity',
        'unit_price',
        'subtotal',
        'stock_disposition',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'integer',
            'subtotal' => 'integer',
        ];
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }
}
