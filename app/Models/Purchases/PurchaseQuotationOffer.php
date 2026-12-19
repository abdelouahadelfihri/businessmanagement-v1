<?php

namespace App\Models\Purchases;

use App\Models\MasterData\Supplier;
use Illuminate\Database\Eloquent\Model;

/** One supplier's answer to a request for prices. */
class PurchaseQuotationOffer extends Model
{
    public const STATUSES = [
        'waiting' => 'Waiting',
        'received' => 'Received',
        'declined' => 'Declined',
        'selected' => 'Selected',
    ];

    public const STATUS_COLORS = [
        'waiting' => 'warning',
        'received' => 'primary',
        'declined' => 'secondary',
        'selected' => 'success',
    ];

    protected $fillable = [
        'purchase_quotation_id', 'supplier_id', 'status', 'reference', 'received_date', 'valid_until',
        'delivery_days', 'payment_terms', 'shipping_cost', 'subtotal', 'tax', 'total', 'notes',
    ];

    protected $casts = [
        'received_date' => 'date',
        'valid_until' => 'date',
        'shipping_cost' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function quotation()
    {
        return $this->belongsTo(PurchaseQuotation::class, 'purchase_quotation_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines()
    {
        return $this->hasMany(PurchaseQuotationOfferLine::class);
    }

    public function hasPrices(): bool
    {
        return in_array($this->status, ['received', 'selected'], true);
    }

    public function isExpired(): bool
    {
        return $this->valid_until && $this->valid_until->lt(today());
    }
}
