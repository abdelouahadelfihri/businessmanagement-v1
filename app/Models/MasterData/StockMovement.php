<?php

namespace App\Models\MasterData;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;

class StockMovement extends Model
{
    use HasFactory;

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