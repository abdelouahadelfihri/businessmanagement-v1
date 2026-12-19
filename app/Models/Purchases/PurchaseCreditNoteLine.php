<?php

namespace App\Models\Purchases;

use App\Models\MasterData\Product;
use Illuminate\Database\Eloquent\Model;

class PurchaseCreditNoteLine extends Model
{
    protected $fillable = [
        'purchase_credit_note_id', 'product_id', 'description', 'unit', 'quantity', 'unit_price',
        'discount_percent', 'tax_rate', 'tax_amount', 'subtotal', 'total', 'sort_order',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function creditNote()
    {
        return $this->belongsTo(PurchaseCreditNote::class, 'purchase_credit_note_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
