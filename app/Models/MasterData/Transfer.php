<?php

namespace App\Models\MasterData;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Transfer extends Model
{
    public const STATUSES = [
        'draft' => 'Draft',
        'posted' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    public const STATUS_COLORS = [
        'draft' => 'secondary',
        'posted' => 'success',
        'cancelled' => 'danger',
    ];

    protected $fillable = [
        'transfer_number',
        'from_warehouse_id',
        'to_warehouse_id',
        'transfer_date',
        'status',
        'remarks',
        'created_by',
        'completed_by',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'transfer_date' => 'date',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function lines()
    {
        return $this->hasMany(TransferLine::class)->orderBy('id');
    }

    public function fromWarehouse()
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse()
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function stockMovements()
    {
        return $this->morphMany(StockMovement::class, 'source');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function completedBy()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    protected static function booted()
    {
        static::creating(function ($transfer) {
            $next = (int) self::max('id') + 1;
            $transfer->transfer_number = 'TR-' . date('Y') . '-' . str_pad($next, 5, '0', STR_PAD_LEFT);
        });
    }
}
