<?php

namespace App\Models\Purchases;

use Illuminate\Database\Eloquent\Model;

class PurchaseQuotationOfferLine extends Model
{
    protected $fillable = [
        'purchase_quotation_offer_id', 'purchase_quotation_line_id', 'unit_price', 'discount_percent', 'tax_rate', 'total',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function quotationLine()
    {
        return $this->belongsTo(PurchaseQuotationLine::class, 'purchase_quotation_line_id');
    }
}
