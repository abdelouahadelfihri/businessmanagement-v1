<?php

namespace App\Models\MasterData;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;

class WarehouseStock extends Model
{
    /** Ready-made lists shown above the stock by warehouse table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'in_stock' => ['label' => 'In stock', 'icon' => 'bi-check2-circle', 'color' => 'success'],
        'empty' => ['label' => 'Empty', 'icon' => 'bi-inbox', 'color' => 'secondary'],
        'negative' => ['label' => 'Negative stock', 'icon' => 'bi-exclamation-triangle', 'color' => 'danger'],
    ];

    protected $fillable = [
        'warehouse_id',
        'product_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'float',
    ];

    /** Keep only the lines of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        return match ($key) {
            'in_stock' => $query->where('quantity', '>', 0),
            'empty' => $query->where('quantity', 0),
            'negative' => $query->where('quantity', '<', 0),
            default => $query,
        };
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}