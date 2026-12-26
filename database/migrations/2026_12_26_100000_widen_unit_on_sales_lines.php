<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Quotation lines accept units of 30 characters, but the documents that follow kept only 20.
 * An order copies its unit to its deliveries, invoices and returns, so all four are widened.
 *
 * Raw ALTER ... MODIFY is used because doctrine/dbal is not installed.
 */
return new class extends Migration {
    private const TABLES = ['sales_order_lines', 'sale_delivery_lines', 'sales_invoice_lines', 'sales_return_lines'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} MODIFY unit VARCHAR(30) NULL");
        }
    }

    /** Refused by the database while units longer than 20 characters exist: shorten them first. */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} MODIFY unit VARCHAR(20) NULL");
        }
    }
};
