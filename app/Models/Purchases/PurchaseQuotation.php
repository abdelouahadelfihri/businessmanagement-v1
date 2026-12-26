<?php

namespace App\Models\Purchases;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Request for prices sent to several suppliers, then turned into one purchase order. */
class PurchaseQuotation extends Model
{
    public const STATUSES = [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'ordered' => 'Ordered',
        'cancelled' => 'Cancelled',
    ];

    public const STATUS_COLORS = [
        'draft' => 'secondary',
        'sent' => 'info',
        'ordered' => 'success',
        'cancelled' => 'danger',
    ];

    /** Ready-made lists shown above the supplier quotations table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'drafts' => ['label' => 'Drafts to send', 'icon' => 'bi-pencil', 'color' => 'secondary'],
        'waiting' => ['label' => 'Waiting for prices', 'icon' => 'bi-hourglass-split', 'color' => 'primary'],
        'late' => ['label' => 'Deadline passed', 'icon' => 'bi-alarm', 'color' => 'danger'],
        'to_choose' => ['label' => 'Ready to choose', 'icon' => 'bi-check2-square', 'color' => 'success'],
    ];

    protected $fillable = [
        'quotation_number', 'purchase_request_id', 'purchase_order_id', 'date', 'response_deadline', 'expected_date',
        'currency', 'status', 'notes', 'internal_notes', 'created_by', 'sent_at', 'cancelled_at', 'cancellation_reason',
    ];

    protected $casts = [
        'date' => 'date',
        'response_deadline' => 'date',
        'expected_date' => 'date',
        'sent_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /** Keep only the quotations of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        $unanswered = fn(Builder $q) => $q->where('status', 'waiting');

        return match ($key) {
            'drafts' => $query->where('status', 'draft'),
            'waiting' => $query->where('status', 'sent')->whereHas('offers', $unanswered),
            'late' => $query->where('status', 'sent')->whereHas('offers', $unanswered)
                ->whereDate('response_deadline', '<', today()),
            // Every supplier answered and at least one gave prices; open means the same as isOpen()
            'to_choose' => $query
                ->where(fn(Builder $q) => $q->where('status', 'sent')
                    ->orWhere(fn(Builder $o) => $o->where('status', 'ordered')
                        ->whereDoesntHave('order', fn(Builder $p) => $p->where('status', '!=', PurchaseOrder::STATUS_CANCELLED))))
                ->whereDoesntHave('offers', $unanswered)
                ->whereHas('offers', fn(Builder $q) => $q->whereIn('status', ['received', 'selected'])),
            default => $query,
        };
    }

    public function purchaseRequest()
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    /** Null when the order was deleted (soft delete). */
    public function order()
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function lines()
    {
        return $this->hasMany(PurchaseQuotationLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function offers()
    {
        return $this->hasMany(PurchaseQuotationOffer::class)->orderBy('id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /** Prices can be entered and an offer chosen; again if the order made from it was cancelled or deleted. */
    public function isOpen(): bool
    {
        return $this->status === 'sent'
            || ($this->status === 'ordered' && (!$this->order || $this->order->status === PurchaseOrder::STATUS_CANCELLED));
    }

    /** Next number: RFQ-YYYY-00001 */
    public static function generateNumber(): string
    {
        $prefix = 'RFQ-' . now()->format('Y') . '-';
        $last = static::where('quotation_number', 'like', $prefix . '%')
            ->orderByDesc('quotation_number')
            ->value('quotation_number');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
