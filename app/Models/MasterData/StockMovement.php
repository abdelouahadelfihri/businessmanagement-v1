<?php

namespace App\Models\MasterData;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;

class StockMovement extends Model
{
    use HasFactory;

    /** Ready-made lists shown above the stock movements table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'today' => ['label' => 'Today', 'icon' => 'bi-calendar-event', 'color' => 'primary'],
        'last_7_days' => ['label' => 'Last 7 days', 'icon' => 'bi-calendar-week', 'color' => 'primary'],
        'in_this_month' => ['label' => 'Goods in this month', 'icon' => 'bi-box-arrow-in-down', 'color' => 'success'],
        'out_this_month' => ['label' => 'Goods out this month', 'icon' => 'bi-box-arrow-up', 'color' => 'danger'],
        'manual' => ['label' => 'Entered by hand', 'icon' => 'bi-hand-index', 'color' => 'secondary'],
    ];

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'source_warehouse_id',
        'type',
        'quantity',
        'reason',
        'date',
        'source_type',
        'source_id'
    ];

    protected $casts = [
        'date' => 'date',
    ];

    /** Keep only the movements of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        $thisMonth = fn(Builder $q) => $q->whereDate('date', '>=', today()->startOfMonth())
            ->whereDate('date', '<=', today()->endOfMonth());

        return match ($key) {
            'today' => $query->whereDate('date', today()),
            'last_7_days' => $query->whereDate('date', '>=', today()->subDays(6))->whereDate('date', '<=', today()),
            // Transfers between warehouses are neither goods in nor goods out
            'in_this_month' => $thisMonth($query->where('type', 'in')),
            'out_this_month' => $thisMonth($query->where('type', 'out')),
            // Same rules as isManual()
            'manual' => $query->whereNull('source_type')->whereIn('type', ['in', 'out']),
            default => $query,
        };
    }

    /** Entered by hand, not created by a document. */
    public function isManual(): bool
    {
        return $this->source_type === null && in_array($this->type, ['in', 'out'], true);
    }

    /** Effect on the stock: positive when goods come in, negative when they leave. */
    public function signedQuantity(): float
    {
        return in_array($this->type, ['out', 'transfer_out'], true) ? -(float) $this->quantity : (float) $this->quantity;
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function sourceWarehouse()
    {
        return $this->belongsTo(Warehouse::class, 'source_warehouse_id');
    }

    public function source()
    {
        return $this->morphTo(); // PurchaseOrder, Invoice, etc.
    }
}