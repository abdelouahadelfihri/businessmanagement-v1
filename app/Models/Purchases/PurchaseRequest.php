<?php

namespace App\Models\Purchases;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Purchases\PurchaseRequestLine;
use App\Models\MasterData\Supplier;
use App\Models\User;

class PurchaseRequest extends Model
{
    use HasFactory;

    // Optional: if table name matches 'purchase_requests', Laravel auto-detects it
    protected $table = 'purchase_requests';

    /** Ready-made lists shown above the purchase requests table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'to_approve' => ['label' => 'Waiting for approval', 'icon' => 'bi-hourglass-split', 'color' => 'warning text-dark'],
        'urgent' => ['label' => 'Urgent or high priority', 'icon' => 'bi-lightning', 'color' => 'danger'],
        'late' => ['label' => 'Needed date passed', 'icon' => 'bi-alarm', 'color' => 'danger'],
        'to_order' => ['label' => 'Approved, not ordered yet', 'icon' => 'bi-cart-plus', 'color' => 'success'],
    ];

    protected $fillable = [
        'supplier_id',
        'requested_by',      // user who created the request
        'pr_number',
        'description',
        'date',
        'expected_date',      // when items/services are needed
        'priority',           // low, medium, high, urgent
        'status',              // draft, pending, approved, rejected, ordered, completed
        'total_amount',
        'currency',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'notes',
        'attachment',
    ];

    protected $casts = [
        'date' => 'date',
        'expected_date' => 'date',
        'approved_at' => 'datetime',
        'total_amount' => 'decimal:2',
    ];

    /** Keep only the requests of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        // Approved, without a purchase order (deleted and cancelled orders do not count)
        $toOrder = fn(Builder $q) => $q->where('status', 'approved')
            ->whereDoesntHave('orders', fn(Builder $o) => $o->where('status', '!=', PurchaseOrder::STATUS_CANCELLED));
        // Something still has to be done with it
        $open = fn(Builder $q) => $q->whereIn('status', ['draft', 'pending'])->orWhere($toOrder);

        return match ($key) {
            'to_approve' => $query->where('status', 'pending'),
            'urgent' => $query->whereIn('priority', ['high', 'urgent'])->where($open),
            'late' => $query->whereDate('expected_date', '<', today())->where($open),
            'to_order' => $query->where($toOrder),
            default => $query,
        };
    }

    /**
     * approved <-> ordered <-> completed, from its purchase orders (deleted and cancelled ones do not count).
     * Completed: everything on its orders was received. Called by PurchaseOrder whenever an order changes.
     */
    public function syncOrderStatus(): void
    {
        if (!in_array($this->status, ['approved', 'ordered', 'completed'], true)) {
            return;
        }

        $orders = $this->orders()->where('status', '!=', PurchaseOrder::STATUS_CANCELLED)->pluck('status');
        $received = [PurchaseOrder::STATUS_RECEIVED, PurchaseOrder::STATUS_CLOSED];

        $this->update(['status' => match (true) {
            $orders->isEmpty() => 'approved',
            $orders->every(fn($status) => in_array($status, $received, true)) => 'completed',
            default => 'ordered',
        }]);
    }

    public function orders()
    {
        return $this->hasMany(PurchaseOrder::class, 'request_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Extra columns of the searchable purchase request field (see partials.picker). */
    public function pickerDetails(): array
    {
        return ['Supplier' => $this->supplier?->name, 'Date' => $this->date?->format('d/m/Y'), 'Description' => $this->description];
    }

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function lines()
    {
        return $this->hasMany(PurchaseRequestLine::class);
    }
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $last = static::orderBy('id', 'desc')->first();
            $nextId = $last ? $last->id + 1 : 1;
            $model->pr_number = 'PR-' . date('Y') . '-' . str_pad($nextId, 5, '0', STR_PAD_LEFT);
        });
    }


}