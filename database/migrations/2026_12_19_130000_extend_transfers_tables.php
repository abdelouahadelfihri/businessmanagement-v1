<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
        });

        // raw SQL: doctrine/dbal is not installed
        DB::statement("ALTER TABLE transfers MODIFY status ENUM('draft','posted','cancelled') NOT NULL DEFAULT 'draft'");
        DB::statement('ALTER TABLE transfer_lines MODIFY quantity DECIMAL(15,3) NOT NULL');
    }

    /** Fractional quantities are rounded when going back. */
    public function down(): void
    {
        DB::statement('ALTER TABLE transfer_lines MODIFY quantity INT NOT NULL');
        DB::statement("ALTER TABLE transfers MODIFY status ENUM('draft','posted','cancelled') NOT NULL DEFAULT 'posted'");

        Schema::table('transfers', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropForeign(['completed_by']);
            $table->dropColumn(['created_by', 'completed_by', 'completed_at', 'cancelled_at', 'cancellation_reason']);
        });
    }
};
