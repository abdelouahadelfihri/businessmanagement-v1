<?php

namespace App\Models\Finance;

use App\Models\Purchases\PurchaseInvoice;
use App\Models\Sales\SaleInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One payment of a sales invoice (money received) or a purchase invoice (money paid).
 * Add and delete them through InvoicePaymentService, which keeps the invoice balance right.
 */
class Payment extends Model
{
    use HasFactory;

    /** Kind used in forms => invoice class. */
    public const PAYABLES = [
        'sale' => SaleInvoice::class,
        'purchase' => PurchaseInvoice::class,
    ];

    public const METHODS = PurchaseInvoice::PAYMENT_METHODS;

    /** Ready-made lists shown above the payments table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'received' => ['label' => 'Received from customers', 'icon' => 'bi-arrow-down-left-circle', 'color' => 'success'],
        'paid' => ['label' => 'Paid to suppliers', 'icon' => 'bi-arrow-up-right-circle', 'color' => 'danger'],
        'today' => ['label' => 'Today', 'icon' => 'bi-calendar-event', 'color' => 'primary'],
        'this_month' => ['label' => 'This month', 'icon' => 'bi-calendar-month', 'color' => 'primary'],
    ];

    protected $fillable = [
        'payable_id',
        'payable_type',
        'payment_date',
        'amount',
        'payment_method',
        'reference',
        'created_by',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount' => 'decimal:2',
    ];

    /** Keep only the payments of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        return match ($key) {
            'received' => $query->where('payable_type', SaleInvoice::class),
            'paid' => $query->where('payable_type', PurchaseInvoice::class),
            'today' => $query->whereDate('payment_date', today()),
            'this_month' => $query->whereDate('payment_date', '>=', today()->startOfMonth())
                ->whereDate('payment_date', '<=', today()->endOfMonth()),
            default => $query,
        };
    }

    /** The invoice: SaleInvoice or PurchaseInvoice. */
    public function payable()
    {
        return $this->morphTo();
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isReceived(): bool
    {
        return $this->payable_type === SaleInvoice::class;
    }

    public function getMethodLabelAttribute(): ?string
    {
        return self::METHODS[$this->payment_method] ?? $this->payment_method;
    }
}
