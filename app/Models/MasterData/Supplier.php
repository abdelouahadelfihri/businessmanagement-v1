<?php

namespace App\Models\MasterData;

use App\Models\Purchases\PurchaseCreditNote;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Purchases\PurchaseQuotationOffer;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\PurchaseRequest;
use App\Models\Purchases\PurchaseReturn;
use App\Models\Concerns\HasContacts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Supplier extends Model
{
    use HasFactory, HasContacts;

    protected $table = 'suppliers';

    public const TYPES = [
        'company' => 'Company',
        'individual' => 'Individual',
    ];

    /** Ready-made lists shown above the suppliers table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'unpaid' => ['label' => 'We owe money', 'icon' => 'bi-cash-coin', 'color' => 'warning text-dark'],
        'overdue' => ['label' => 'Overdue invoices', 'icon' => 'bi-alarm', 'color' => 'danger'],
        'no_orders' => ['label' => 'No orders yet', 'icon' => 'bi-cart-x', 'color' => 'secondary'],
        'missing_details' => ['label' => 'Missing details', 'icon' => 'bi-clipboard-x', 'color' => 'secondary'],
    ];

    public const PAYMENT_METHODS = PurchaseInvoice::PAYMENT_METHODS;

    protected $fillable = [
        'code', 'type', 'name',
        'email', 'phone', 'mobile', 'website',
        'address', 'city', 'postal_code', 'country',
        'ice', 'tax_id', 'trade_register', 'patente',
        'bank_name', 'rib', 'swift',
        'payment_terms_days', 'payment_method', 'currency', 'lead_time_days', 'minimum_order', 'discount_percent',
        'rating', 'notes', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'payment_terms_days' => 'integer',
        'lead_time_days' => 'integer',
        'rating' => 'integer',
        'minimum_order' => 'decimal:2',
        'discount_percent' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        // Auto-assign a code (SUP-00001) when none was typed in
        static::created(function (Supplier $supplier) {
            if (blank($supplier->code)) {
                $supplier->code = sprintf('SUP-%05d', $supplier->id);
                $supplier->saveQuietly();
            }
        });
    }

    /* ---------------- Relations ---------------- */

    public function requests()
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    public function orders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function receipts()
    {
        return $this->hasMany(PurchaseReceipt::class);
    }

    public function invoices()
    {
        return $this->hasMany(PurchaseInvoice::class);
    }

    public function returns()
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    public function quotationOffers()
    {
        return $this->hasMany(PurchaseQuotationOffer::class);
    }

    public function creditNotes()
    {
        return $this->hasMany(PurchaseCreditNote::class);
    }

    /* ---------------- Scopes ---------------- */

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $like = '%' . $term . '%';
            $q->where('name', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orWhereHas('contacts', fn(Builder $c) => $c->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like))
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('mobile', 'like', $like)
                ->orWhere('city', 'like', $like)
                ->orWhere('ice', 'like', $like);
        });
    }

    /** Keep only the suppliers of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        $unpaid = fn(Builder $q) => $q->where('status', 'validated')
            ->whereRaw('total - amount_paid - amount_credited > 0');
        $empty = fn(string $column) => fn(Builder $q) => $q->whereNull($column)->orWhere($column, '');

        return match ($key) {
            'unpaid' => $query->whereHas('invoices', $unpaid),
            'overdue' => $query->whereHas('invoices', fn(Builder $q) => $unpaid($q)->whereDate('due_date', '<', today())),
            'no_orders' => $query->whereDoesntHave('orders'),
            // Same rules as missingDetails()
            'missing_details' => $query->where(fn(Builder $q) => $q
                ->where(fn(Builder $s) => $s->where('type', 'company')->where($empty('ice')))
                ->orWhere($empty('address'))
                ->orWhere(fn(Builder $s) => $s->where($empty('email'))->where($empty('phone'))->where($empty('mobile')))
                ->orWhere(fn(Builder $s) => $s->where('payment_method', 'bank_transfer')->where($empty('rib')))),
            default => $query,
        };
    }

    /* ---------------- Helpers ---------------- */

    /** Extra columns when choosing one in a form (partials.picker). */
    public function pickerDetails(): array
    {
        return ['Phone' => $this->phone ?: $this->mobile, 'Email' => $this->email, 'City' => $this->city];
    }

    /** Amount we still owe this supplier on validated invoices. */
    public function amountDue(): float
    {
        return (float) $this->invoices()
            ->whereNotNull('validated_at')
            ->selectRaw('COALESCE(SUM(total - COALESCE(amount_paid, 0) - amount_credited), 0) as due')
            ->value('due');
    }

    /** Validated credit not yet used on an invoice nor refunded. */
    public function availableCredit(): float
    {
        return (float) $this->creditNotes()
            ->where('status', 'validated')
            ->selectRaw('COALESCE(SUM(total - amount_applied - amount_refunded), 0) as credit')
            ->value('credit');
    }

    /** True when the supplier is linked to any purchase document (so it must not be deleted). */
    public function hasDocuments(): bool
    {
        return $this->requests()->exists()
            || $this->orders()->withTrashed()->exists()
            || $this->receipts()->exists()
            || $this->invoices()->exists()
            || $this->returns()->exists()
            || $this->creditNotes()->exists()
            || $this->quotationOffers()->exists();
    }

    /** Smallest, biggest and total order amount per currency, without draft, unapproved and cancelled orders. */
    public function orderTotals(): Collection
    {
        return $this->orders()
            ->whereNotIn('status', [PurchaseOrder::STATUS_DRAFT, PurchaseOrder::STATUS_PENDING_APPROVAL, PurchaseOrder::STATUS_CANCELLED])
            ->selectRaw('currency, COUNT(*) as orders_count, MIN(total_amount) as smallest, MAX(total_amount) as biggest, SUM(total_amount) as total')
            ->groupBy('currency')
            ->orderByDesc('orders_count')
            ->toBase()
            ->get();
    }

    /** Labels of the empty details needed to order from and pay this supplier. */
    public function missingDetails(): array
    {
        return array_keys(array_filter([
            'ICE' => $this->type === 'company' && blank($this->ice),
            'address' => blank($this->address),
            'email or phone' => blank($this->email) && blank($this->phone) && blank($this->mobile),
            'RIB' => $this->payment_method === 'bank_transfer' && blank($this->rib),
        ]));
    }

    public function getFullAddressAttribute(): ?string
    {
        $cityLine = trim(($this->postal_code ? $this->postal_code . ' ' : '') . ($this->city ?? ''));
        $parts = array_filter([$this->address, $cityLine, $this->country]);

        return $parts ? implode("\n", $parts) : null;
    }
}
