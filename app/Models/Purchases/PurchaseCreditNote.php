<?php

namespace App\Models\Purchases;

use App\Models\MasterData\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Credit granted by a supplier: it lowers what we owe on one or more invoices,
 * or is refunded. It never moves stock (the purchase return does that).
 */
class PurchaseCreditNote extends Model
{
    public const STATUSES = [
        'draft' => 'Draft',
        'validated' => 'Validated',
        'cancelled' => 'Cancelled',
    ];

    public const STATUS_COLORS = [
        'draft' => 'secondary',
        'validated' => 'success',
        'cancelled' => 'danger',
    ];

    public const REASONS = [
        'return' => 'Returned goods',
        'price_correction' => 'Price correction',
        'missing_goods' => 'Goods invoiced but not received',
        'rebate' => 'Discount or rebate',
        'other' => 'Other',
    ];

    public const CURRENCIES = ['MAD', 'EUR', 'USD'];

    protected $fillable = [
        'credit_note_number', 'supplier_credit_number', 'supplier_id', 'purchase_return_id', 'purchase_invoice_id',
        'date', 'currency', 'reason_type', 'reason', 'subtotal', 'tax', 'total',
        'amount_applied', 'amount_refunded', 'refund_method', 'refunded_at', 'status',
        'notes', 'internal_notes', 'created_by', 'validated_by', 'validated_at',
        'cancelled_at', 'cancellation_reason',
    ];

    protected $casts = [
        'date' => 'date',
        'refunded_at' => 'date',
        'validated_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_applied' => 'decimal:2',
        'amount_refunded' => 'decimal:2',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseReturn()
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    public function invoice()
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function lines()
    {
        return $this->hasMany(PurchaseCreditNoteLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function allocations()
    {
        return $this->hasMany(PurchaseCreditAllocation::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function validatedBy()
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /** Credit not used yet: only a validated credit note has any. */
    public function getRemainingAttribute(): float
    {
        return $this->status === 'validated'
            ? round((float) $this->total - (float) $this->amount_applied - (float) $this->amount_refunded, 2)
            : 0.0;
    }

    /** Next number: PCN-YYYY-00001 */
    public static function generateNumber(): string
    {
        $prefix = 'PCN-' . now()->format('Y') . '-';
        $last = static::where('credit_note_number', 'like', $prefix . '%')
            ->orderByDesc('credit_note_number')
            ->value('credit_note_number');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
