<?php

namespace App\Models\Purchases;

use App\Models\MasterData\StockMovement;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseReturn extends Model
{
    use HasFactory;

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
        'defective' => 'Defective product',
        'wrong_item' => 'Wrong item received',
        'not_as_ordered' => 'Not as ordered',
        'damaged_in_transit' => 'Damaged in transit',
        'excess_quantity' => 'Excess quantity',
        'expired' => 'Expired or close to expiry',
        'other' => 'Other',
    ];

    public const REFUND_METHODS = [
        'Supplier credit note',
        'Bank transfer',
        'Replacement',
        'Deducted from next invoice',
        'No refund',
    ];

    /** Ready-made lists shown above the purchase returns table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'drafts' => ['label' => 'Drafts to validate', 'icon' => 'bi-pencil', 'color' => 'warning text-dark'],
        'returned_this_month' => ['label' => 'Returned this month', 'icon' => 'bi-calendar-month', 'color' => 'primary'],
        'defective' => ['label' => 'Defective or damaged', 'icon' => 'bi-exclamation-triangle', 'color' => 'danger'],
        'no_credit_note' => ['label' => 'No credit note yet', 'icon' => 'bi-receipt', 'color' => 'secondary'],
    ];

    protected $fillable = [
        'purchase_receipt_id', 'purchase_invoice_id', 'supplier_id', 'return_number', 'reference', 'date',
        'warehouse_id', 'currency', 'reason_type', 'reason', 'refund_method',
        'subtotal', 'discount_total', 'tax', 'total', 'status',
        'notes', 'internal_notes', 'created_by', 'validated_by',
        'validated_at', 'cancelled_at', 'cancellation_reason',
    ];

    protected $casts = [
        'date' => 'date',
        'validated_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    /** Extra columns of the searchable purchase return field (see partials.picker). */
    public function pickerDetails(): array
    {
        return [
            'Receipt' => $this->receipt?->receipt_number,
            'Reference' => $this->reference,
            'Date' => $this->date?->format('d/m/Y'),
        ];
    }

    /** Keep only the returns of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        return match ($key) {
            'drafts' => $query->where('status', 'draft'),
            'returned_this_month' => $query->where('status', 'validated')
                ->whereDate('date', '>=', today()->startOfMonth())
                ->whereDate('date', '<=', today()->endOfMonth()),
            'defective' => $query->where('status', '!=', 'cancelled')
                ->whereIn('reason_type', ['defective', 'damaged_in_transit']),
            // Replacements and returns without refund never get a credit note
            'no_credit_note' => $query->where('status', 'validated')
                ->where(fn(Builder $q) => $q->whereNull('refund_method')
                    ->orWhereNotIn('refund_method', ['Replacement', 'No refund']))
                ->whereDoesntHave('creditNotes', fn(Builder $q) => $q->where('status', '!=', 'cancelled')),
            default => $query,
        };
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receipt()
    {
        return $this->belongsTo(PurchaseReceipt::class, 'purchase_receipt_id');
    }

    public function invoice()
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function lines()
    {
        return $this->hasMany(PurchaseReturnLine::class, 'purchase_return_id')->orderBy('sort_order')->orderBy('id');
    }

    public function stockMovements()
    {
        return $this->morphMany(StockMovement::class, 'source');
    }

    public function creditNotes()
    {
        return $this->hasMany(PurchaseCreditNote::class);
    }

    /** A return has at most one credit note that is not cancelled. */
    public function activeCreditNote(?int $exceptId = null): ?PurchaseCreditNote
    {
        return $this->creditNotes()->where('status', '!=', 'cancelled')
            ->when($exceptId, fn($q) => $q->where('id', '!=', $exceptId))
            ->first();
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

    /** Next return number: PRET-YYYY-00001 */
    public static function generateNumber(): string
    {
        $prefix = 'PRET-' . now()->format('Y') . '-';

        $last = static::where('return_number', 'like', $prefix . '%')
            ->orderByDesc('return_number')
            ->value('return_number');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
