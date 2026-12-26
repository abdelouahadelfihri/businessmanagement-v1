<?php

namespace App\Models\Purchases;

use App\Models\MasterData\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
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

    /** Ready-made lists shown above the supplier credit notes table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'drafts' => ['label' => 'Drafts to validate', 'icon' => 'bi-pencil', 'color' => 'secondary'],
        'to_use' => ['label' => 'Credit still to use', 'icon' => 'bi-cash-coin', 'color' => 'warning text-dark'],
        'used' => ['label' => 'Fully used', 'icon' => 'bi-check2-circle', 'color' => 'success'],
        'refunded_this_month' => ['label' => 'Refunded this month', 'icon' => 'bi-arrow-counterclockwise', 'color' => 'primary'],
    ];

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

    /** Keep only the credit notes of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        return match ($key) {
            'drafts' => $query->where('status', 'draft'),
            // Same rules as the remaining amount
            'to_use' => $query->where('status', 'validated')->whereRaw('total - amount_applied - amount_refunded > 0'),
            'used' => $query->where('status', 'validated')->whereRaw('total - amount_applied - amount_refunded <= 0'),
            'refunded_this_month' => $query->where('status', 'validated')->where('amount_refunded', '>', 0)
                ->whereDate('refunded_at', '>=', today()->startOfMonth())
                ->whereDate('refunded_at', '<=', today()->endOfMonth()),
            default => $query,
        };
    }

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
