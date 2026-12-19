<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings purchase returns to the same level as sales returns: reason, refund method,
 * validation / cancellation tracking, and lines linked to the receipt lines.
 *
 * Raw ALTER ... MODIFY is used because doctrine/dbal is not installed.
 */
return new class extends Migration {
    private array $returnColumns = [
        'purchase_invoice_id', 'reference', 'currency', 'reason_type', 'refund_method', 'discount_total',
        'notes', 'internal_notes', 'created_by', 'validated_by', 'validated_at',
        'cancelled_at', 'cancellation_reason',
    ];

    private array $lineColumns = [
        'purchase_receipt_line_id', 'description', 'unit', 'batch_number', 'discount_percent',
        'tax_rate', 'tax_amount', 'total', 'sort_order',
    ];

    public function up(): void
    {
        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->foreignId('purchase_invoice_id')->nullable()->after('purchase_receipt_id')
                ->constrained('purchase_invoices')->nullOnDelete();
            $table->string('reference', 100)->nullable()->after('return_number');
            $table->string('currency', 3)->default('MAD')->after('warehouse_id');
            $table->string('reason_type', 50)->nullable()->after('currency');
            $table->string('refund_method', 50)->nullable()->after('reason');
            $table->decimal('discount_total', 15, 2)->default(0)->after('subtotal');
            $table->text('notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->unsignedBigInteger('validated_by')->nullable()->index();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->index('status');
        });
        DB::statement('ALTER TABLE purchase_returns MODIFY reason TEXT NULL');

        Schema::table('purchase_return_lines', function (Blueprint $table) {
            $table->foreignId('purchase_receipt_line_id')->nullable()->after('purchase_return_id')
                ->constrained('purchase_receipt_lines')->nullOnDelete();
            $table->string('description')->nullable()->after('product_id');
            $table->string('unit', 30)->nullable()->after('description');
            $table->string('batch_number', 100)->nullable()->after('unit');
            $table->decimal('discount_percent', 5, 2)->default(0)->after('unit_price');
            $table->decimal('tax_rate', 5, 2)->default(0)->after('discount_percent');
            $table->decimal('tax_amount', 15, 2)->default(0)->after('tax_rate');
            $table->decimal('total', 15, 2)->default(0)->after('subtotal');
            $table->unsignedInteger('sort_order')->default(0);
        });
        DB::statement('ALTER TABLE purchase_return_lines MODIFY quantity DECIMAL(15,3) NOT NULL');
        // receipts accept free-text lines without a product
        DB::statement('ALTER TABLE purchase_return_lines MODIFY product_id BIGINT UNSIGNED NULL');
    }

    /** Types stay widened: narrowing them back could lose data. */
    public function down(): void
    {
        Schema::table('purchase_return_lines', function (Blueprint $table) {
            $table->dropForeign(['purchase_receipt_line_id']);
            $table->dropColumn($this->lineColumns);
        });

        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->dropForeign(['purchase_invoice_id']);
            $table->dropIndex(['status']);
            $table->dropColumn($this->returnColumns);
        });
    }
};
