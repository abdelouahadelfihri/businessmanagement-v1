<?php

namespace App\Models\Purchases;

use Illuminate\Database\Eloquent\Model;

/** Part of a supplier credit note used on one purchase invoice. */
class PurchaseCreditAllocation extends Model
{
    protected $fillable = ['purchase_credit_note_id', 'purchase_invoice_id', 'amount', 'created_by'];

    protected $casts = ['amount' => 'decimal:2'];

    public function creditNote()
    {
        return $this->belongsTo(PurchaseCreditNote::class, 'purchase_credit_note_id');
    }

    public function invoice()
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }
}
