<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The order form offers "free text" lines, but the column refused lines without a product.
 *
 * Raw ALTER ... MODIFY is used because doctrine/dbal is not installed.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE purchase_order_lines MODIFY product_id BIGINT UNSIGNED NULL');
    }

    /** Refused by the database while free text lines exist: give them a product first. */
    public function down(): void
    {
        DB::statement('ALTER TABLE purchase_order_lines MODIFY product_id BIGINT UNSIGNED NOT NULL');
    }
};
