<?php

namespace App\Models\Sales;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleOrder extends Model
{
    use HasFactory;

    protected $table = 'sales_orders';

    public const STATUSES = [
        'draft' => 'Draft',
        'confirmed' => 'Confirmed',
        'processing' => 'Processing',
        'delivered' => 'Delivered',
        'invoiced' => 'Invoiced',
        'cancelled' => 'Cancelled',
    ];

    public const STATUS_COLORS = [
        'draft' => 'secondary',
        'confirmed' => 'primary',
        'processing' => 'info',
        'delivered' => 'success',
        'invoiced' => 'dark',
        'cancelled' => 'danger',
    ];

    /** Ready-made lists shown above the sales orders table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'drafts' => ['label' => 'Drafts to confirm', 'icon' => 'bi-pencil', 'color' => 'secondary'],
        'to_deliver' => ['label' => 'To deliver', 'icon' => 'bi-truck', 'color' => 'primary'],
        'late' => ['label' => 'Late deliveries', 'icon' => 'bi-alarm', 'color' => 'danger'],
        'to_invoice' => ['label' => 'Delivered, to invoice', 'icon' => 'bi-receipt', 'color' => 'warning text-dark'],
    ];

    protected $fillable = [
        'customer_id',
        'quotation_id',
        'order_number',
        'reference',
        'currency',
        'date',
        'expected_delivery_date',
        'payment_terms',
        'delivery_terms',
        'shipping_address',
        'billing_address',
        'notes',
        'terms_conditions',
        'internal_notes',
        'subtotal',
        'discount_amount',
        'tax',
        'shipping_cost',
        'total',
        'status',
        'confirmed_at',
        'delivered_at',
        'cancelled_at',
        'cancellation_reason',
        'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'expected_delivery_date' => 'date',
        'confirmed_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    /* ---------------- Relations ---------------- */

    public function customer()
    {
        return $this->belongsTo(\App\Models\MasterData\Customer::class, 'customer_id', 'id');
    }

    public function quotation()
    {
        return $this->belongsTo(\App\Models\Sales\SaleQuotation::class, 'quotation_id', 'id');
    }

    public function items()
    {
        return $this->hasMany(\App\Models\Sales\SaleOrderLine::class, 'order_id');
    }

    /** Alias of items(), used by the delivery, invoice and return controllers. */
    public function lines()
    {
        return $this->items();
    }

    public function createdBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    /* ---------------- Scopes ---------------- */

    /** Keep only the orders of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        return match ($key) {
            'drafts' => $query->where('status', 'draft'),
            'to_deliver' => $query->whereIn('status', ['confirmed', 'processing']),
            // Same rules as is_late
            'late' => $query->whereIn('status', ['confirmed', 'processing'])
                ->whereDate('expected_delivery_date', '<', today()),
            // At least one line is not fully on an invoice yet (invoices keep 2 decimals of the quantity)
            'to_invoice' => $query->where('status', 'delivered')
                ->whereHas('items', fn(Builder $q) => $q->whereRaw(
                    'sales_order_lines.quantity > 0.005 + (SELECT COALESCE(SUM(il.quantity), 0)
                        FROM sales_invoice_lines il
                        JOIN sales_invoices i ON i.id = il.sales_invoice_id
                        WHERE il.order_line_id = sales_order_lines.id AND i.status <> ?)',
                    ['cancelled']
                )),
            default => $query,
        };
    }

    /* ---------------- Accessors ---------------- */

    /** Expected delivery date passed and the order is still not delivered. */
    public function getIsLateAttribute(): bool
    {
        return $this->expected_delivery_date
            && $this->expected_delivery_date->isPast()
            && !$this->expected_delivery_date->isToday()
            && in_array($this->status, ['confirmed', 'processing'], true);
    }

    /* ---------------- Helpers ---------------- */

    /**
     * delivered <-> invoiced, from the invoices really issued (drafts and cancelled ones do not count).
     * An order invoiced before its delivery stays open until everything is delivered.
     * Call inside a DB transaction after an invoice or a delivery changed.
     */
    public function syncInvoiced(): void
    {
        $order = static::lockForUpdate()->with('items')->findOrFail($this->id);
        $invoiced = SalesInvoiceLine::whereIn('order_line_id', $order->items->modelKeys())
            ->whereHas('invoice', fn($q) => $q->whereIn('status', ['issued', 'partial', 'paid']))
            ->selectRaw('order_line_id, SUM(quantity) as quantity')
            ->groupBy('order_line_id')
            ->pluck('quantity', 'order_line_id');

        foreach ($order->items as $line) {
            $line->update(['invoiced_quantity' => $invoiced[$line->id] ?? 0]);
        }

        if (in_array($order->status, ['delivered', 'invoiced'], true)) {
            // Invoices keep 2 decimals of the quantity
            $done = $order->items->isNotEmpty() && $order->items->every(
                fn($line) => (float) $line->invoiced_quantity + 0.0051 >= (float) $line->quantity
            );
            $order->update(['status' => $done ? 'invoiced' : 'delivered']);
        }

        $this->refresh();
    }

    /** Extra columns when choosing one in a form (partials.picker). */
    public function pickerDetails(): array
    {
        return [
            'Reference' => $this->reference,
            'Date' => $this->date?->format('d/m/Y'),
            'Total' => number_format((float) $this->total, 2, '.', ' ') . ' ' . $this->currency,
        ];
    }

    /** SO-2026-0001, SO-2026-0002 ... (restarts every year) */
    public static function generateNumber(): string
    {
        $prefix = 'SO-' . now()->format('Y') . '-';

        $last = static::where('order_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('order_number');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
