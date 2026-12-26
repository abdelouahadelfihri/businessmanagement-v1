<?php

namespace App\Models\MasterData;

use App\Models\Sales\SaleInvoice;
use App\Models\Sales\SaleOrder;
use App\Models\Sales\SaleQuotation;
use App\Models\Sales\SaleReturn;
use App\Models\Concerns\HasContacts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Customer extends Model
{
    use HasFactory, HasContacts;

    protected $table = 'customers';

    public const TYPES = [
        'company' => 'Company',
        'individual' => 'Individual',
    ];

    /** Ready-made lists shown above the customers table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'unpaid' => ['label' => 'Owes money', 'icon' => 'bi-cash-coin', 'color' => 'warning text-dark'],
        'overdue' => ['label' => 'Overdue invoices', 'icon' => 'bi-alarm', 'color' => 'danger'],
        'over_limit' => ['label' => 'Over credit limit', 'icon' => 'bi-exclamation-triangle', 'color' => 'danger'],
        'no_orders' => ['label' => 'No orders yet', 'icon' => 'bi-cart-x', 'color' => 'secondary'],
        'missing_details' => ['label' => 'Missing details', 'icon' => 'bi-clipboard-x', 'color' => 'secondary'],
    ];

    protected $fillable = [
        'code', 'type', 'name',
        'email', 'phone', 'mobile', 'website',
        'address', 'city', 'postal_code', 'country', 'shipping_address',
        'ice', 'tax_id', 'trade_register', 'patente',
        'payment_terms_days', 'credit_limit', 'discount_percent', 'currency',
        'notes', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'payment_terms_days' => 'integer',
        'credit_limit' => 'decimal:2',
        'discount_percent' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        // Auto-assign a code (CUS-00001) when none was typed in
        static::created(function (Customer $customer) {
            if (blank($customer->code)) {
                $customer->code = sprintf('CUS-%05d', $customer->id);
                $customer->saveQuietly();
            }
        });
    }

    /* ---------------- Relations ---------------- */

    public function quotations()
    {
        return $this->hasMany(SaleQuotation::class);
    }

    public function orders()
    {
        return $this->hasMany(SaleOrder::class);
    }

    public function invoices()
    {
        return $this->hasMany(SaleInvoice::class);
    }

    public function returns()
    {
        return $this->hasMany(SaleReturn::class);
    }

    /** The prospect this customer was converted from, if any. */
    public function sourceProspect()
    {
        return $this->hasOne(\App\Models\CRM\Prospect::class, 'converted_customer_id');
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

    /** Keep only the customers of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        $unpaid = fn($q) => $q->whereIn('status', ['issued', 'partial'])->where('balance_due', '>', 0);
        $empty = fn(string $column) => fn(Builder $q) => $q->whereNull($column)->orWhere($column, '');

        return match ($key) {
            'unpaid' => $query->whereHas('invoices', $unpaid),
            'overdue' => $query->whereHas('invoices', fn($q) => $unpaid($q)->whereDate('due_date', '<', today())),
            // A limit of 0 means no limit
            'over_limit' => $query->where('credit_limit', '>', 0)->where(
                fn($q) => $unpaid($q->from('sales_invoices')->selectRaw('COALESCE(SUM(balance_due), 0)')
                    ->whereColumn('customer_id', 'customers.id')),
                '>',
                DB::raw('customers.credit_limit')
            ),
            'no_orders' => $query->whereDoesntHave('orders'),
            // Same rules as missingDetails()
            'missing_details' => $query->where(fn(Builder $q) => $q
                ->where(fn(Builder $c) => $c->where('type', 'company')->where($empty('ice')))
                ->orWhere($empty('address'))
                ->orWhere(fn(Builder $c) => $c->where($empty('email'))->where($empty('phone'))->where($empty('mobile')))),
            default => $query,
        };
    }

    /* ---------------- Helpers ---------------- */

    /** Extra columns when choosing one in a form (partials.picker). */
    public function pickerDetails(): array
    {
        return ['Phone' => $this->phone ?: $this->mobile, 'Email' => $this->email, 'City' => $this->city];
    }

    /** Amount still owed by this customer on issued / partially paid invoices. */
    public function outstandingBalance(): float
    {
        return (float) $this->invoices()->whereIn('status', ['issued', 'partial'])->sum('balance_due');
    }

    /** True when the customer is linked to any sales document (so it must not be deleted). */
    public function hasDocuments(): bool
    {
        return $this->quotations()->exists()
            || $this->orders()->exists()
            || $this->invoices()->exists()
            || $this->returns()->exists();
    }

    /** Smallest, biggest and total order amount per currency, without draft and cancelled orders. */
    public function orderTotals(): Collection
    {
        return $this->orders()
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->selectRaw('currency, COUNT(*) as orders_count, MIN(total) as smallest, MAX(total) as biggest, SUM(total) as total')
            ->groupBy('currency')
            ->orderByDesc('orders_count')
            ->toBase()
            ->get();
    }

    /** Labels of the empty details that invoices and reminders need. */
    public function missingDetails(): array
    {
        return array_keys(array_filter([
            'ICE' => $this->type === 'company' && blank($this->ice),
            'address' => blank($this->address),
            'email or phone' => blank($this->email) && blank($this->phone) && blank($this->mobile),
        ]));
    }

    public function getFullAddressAttribute(): ?string
    {
        $cityLine = trim(($this->postal_code ? $this->postal_code . ' ' : '') . ($this->city ?? ''));
        $parts = array_filter([$this->address, $cityLine, $this->country]);

        return $parts ? implode("\n", $parts) : null;
    }
}
