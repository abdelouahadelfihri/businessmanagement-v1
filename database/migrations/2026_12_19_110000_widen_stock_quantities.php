<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Documents accept quantities with 3 decimals, but the stock balance was an INT and
 * the movements kept 2 decimals, so fractional quantities were rounded.
 *
 * Raw ALTER ... MODIFY is used because doctrine/dbal is not installed.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE warehouse_stocks MODIFY quantity DECIMAL(15,3) NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE stock_movements MODIFY quantity DECIMAL(15,3) NOT NULL');
    }

    /** Fractional quantities are rounded when going back. */
    public function down(): void
    {
        DB::statement('ALTER TABLE stock_movements MODIFY quantity DECIMAL(10,2) NOT NULL');
        DB::statement('ALTER TABLE warehouse_stocks MODIFY quantity INT NOT NULL DEFAULT 0');
    }
};
