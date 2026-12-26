<?php

namespace App\Models\Purchases;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class PurchaseOrder extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING_APPROVAL = 'pending_approval';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_SENT = 'sent';
    public const STATUS_PARTIALLY_RECEIVED = 'partially_received';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_CANCELLED = 'cancelled';

    /** Ready-made lists shown above the purchase orders table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'to_approve' => ['label' => 'Waiting for approval', 'icon' => 'bi-hourglass-split', 'color' => 'warning text-dark'],
        'to_send' => ['label' => 'Approved, to send', 'icon' => 'bi-send', 'color' => 'success'],
        'to_receive' => ['label' => 'To receive', 'icon' => 'bi-truck', 'color' => 'primary'],
        'late' => ['label' => 'Late deliveries', 'icon' => 'bi-alarm', 'color' => 'danger'],
    ];

    protected $fillable = [
        'po_number',
        'supplier_reference',
        'supplier_id',
        'request_id',
        'order_date',
        'expected_delivery_date',
        'received_date',
        'status',
        'payment_status',
        'currency',
        'exchange_rate',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'shipping_cost',
        'total_amount',
        'paid_amount',
        'payment_terms',
        'shipping_method',
        'delivery_address',
        'terms_conditions',
        'notes',
        'internal_notes',
        'created_by',
        'approved_by',
        'approved_at',
        'sent_at',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'order_date' => 'date',
        'expected_delivery_date' => 'date',
        'received_date' => 'date',
        'approved_at' => 'datetime',
        'sent_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'exchange_rate' => 'decimal:6',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if ($model->po_number) {
                return;
            }

            $year = date('Y');
            $prefix = "PO-{$year}-";

            $last = static::withTrashed()
                ->where('po_number', 'like', $prefix . '%')
                ->lockForUpdate()
                ->orderByDesc('po_number')
                ->value('po_number');

            $next = $last ? ((int) substr($last, -5)) + 1 : 1;
            $model->po_number = $prefix . str_pad($next, 5, '0', STR_PAD_LEFT);
        });

        // The purchase request follows its orders; when the order moves to another request, both do
        $syncRequests = fn($model) => PurchaseRequest::findMany(
            array_filter([$model->request_id, $model->getOriginal('request_id')])
        )->each->syncOrderStatus();

        static::saved(function ($model) use ($syncRequests) {
            if ($model->wasRecentlyCreated || $model->wasChanged(['status', 'request_id'])) {
                $syncRequests($model);
            }
        });
        static::deleted($syncRequests);
    }

    /** Extra columns of the searchable purchase order field (see partials.picker). */
    public function pickerDetails(): array
    {
        return [
            'Supplier' => $this->supplier?->name,
            'Reference' => $this->supplier_reference,
            'Date' => $this->order_date?->format('d/m/Y'),
            'Total' => number_format((float) $this->total_amount, 2, '.', ' ') . ' ' . $this->currency,
        ];
    }

    /** Keep only the orders of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        // At least one line is not fully received on validated receipts (same rules as a new receipt)
        $toReceive = fn(Builder $q) => $q
            ->whereIn('status', [self::STATUS_APPROVED, self::STATUS_SENT, self::STATUS_PARTIALLY_RECEIVED])
            ->whereHas('items', fn(Builder $l) => $l->whereRaw(
                'purchase_order_lines.quantity > (SELECT COALESCE(SUM(rl.received_quantity), 0)
                    FROM purchase_receipt_lines rl
                    JOIN purchase_receipts r ON r.id = rl.purchase_receipt_id
                    WHERE rl.purchase_order_line_id = purchase_order_lines.id AND r.status = ?)',
                ['validated']
            ));

        return match ($key) {
            'to_approve' => $query->where('status', self::STATUS_PENDING_APPROVAL),
            'to_send' => $query->where('status', self::STATUS_APPROVED),
            'to_receive' => $toReceive($query),
            'late' => $toReceive($query)->whereDate('expected_delivery_date', '<', today()),
            default => $query,
        };
    }

    // Relationships
    public function supplier()
    {
        return $this->belongsTo(\App\Models\MasterData\Supplier::class);
    }

    public function request()
    {
        return $this->belongsTo(PurchaseRequest::class, 'request_id');
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    public function creator()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    /** Its invoices, including those linked only to one of its receipts. */
    public function invoicesQuery(): Builder
    {
        return PurchaseInvoice::query()->where(fn(Builder $q) => $q
            ->where('purchase_order_id', $this->id)
            ->orWhere(fn(Builder $r) => $r->whereNull('purchase_order_id')
                ->whereHas('purchaseReceipt', fn(Builder $p) => $p->where('purchase_order_id', $this->id))));
    }

    // Helpers

    /** Paid amount and payment status, from the payments and credits of its validated invoices. */
    public function syncPayment(): void
    {
        $order = static::lockForUpdate()->find($this->id);
        if (!$order) {
            return;
        }

        $paid = round((float) $order->invoicesQuery()->where('status', 'validated')
            ->selectRaw('COALESCE(SUM(COALESCE(amount_paid, 0) + amount_credited), 0) as paid')->value('paid'), 2);

        $order->update([
            'paid_amount' => $paid,
            'payment_status' => $paid <= 0 ? 'unpaid' : ($paid >= round((float) $order->total_amount, 2) ? 'paid' : 'partial'),
        ]);
    }

    public function getBalanceDueAttribute()
    {
        return $this->total_amount - $this->paid_amount;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_PENDING_APPROVAL]);
    }

    public function recalculateTotals(): void
    {
        $this->subtotal = $this->items->sum('line_total');
        $this->tax_amount = $this->items->sum('tax_amount');
        $this->total_amount = $this->subtotal - $this->discount_amount
            + $this->tax_amount + $this->shipping_cost;
        $this->save();
    }
}