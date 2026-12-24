<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The request form treats these fields as optional, but the columns refused empty values:
 * the product of a "free text" line and the description of the request.
 *
 * Raw ALTER ... MODIFY is used because doctrine/dbal is not installed.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE purchase_request_lines MODIFY product_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE purchase_requests MODIFY description TEXT NULL');
    }

    /** Refused by the database while free text lines exist: give them a product first. */
    public function down(): void
    {
        DB::statement('ALTER TABLE purchase_request_lines MODIFY product_id BIGINT UNSIGNED NOT NULL');
        DB::statement("UPDATE purchase_requests SET description = '' WHERE description IS NULL");
        DB::statement('ALTER TABLE purchase_requests MODIFY description TEXT NOT NULL');
    }
};
