<?php

namespace App\Models\Purchases;

use App\Models\MasterData\Product;
use Illuminate\Database\Eloquent\Model;

class PurchaseQuotationLine extends Model
{
    protected $fillable = ['purchase_quotation_id', 'product_id', 'description', 'unit', 'quantity', 'sort_order'];

    protected $casts = ['quantity' => 'decimal:3'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
