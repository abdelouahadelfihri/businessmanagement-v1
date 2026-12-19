<?php

namespace App\Traits;

use App\Models\MasterData\WarehouseStock;

trait StockHelper
{
    public function updateStock($productId, $warehouseId, $qty, $type)
    {
        $stock = WarehouseStock::firstOrCreate(
            [
                'product_id' => $productId,
                'warehouse_id' => $warehouseId
            ],
            [
                'quantity' => 0
            ]
        );

        // increment / decrement run in SQL, so simultaneous updates cannot overwrite each other
        if ($type === 'in') {
            $stock->increment('quantity', $qty);
        } else {
            $stock->decrement('quantity', $qty);
        }
    }
}