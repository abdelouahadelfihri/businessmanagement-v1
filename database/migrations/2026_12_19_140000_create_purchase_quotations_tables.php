<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The request for prices: what we want to buy
        Schema::create('purchase_quotations', function (Blueprint $table) {
            $table->id();
            $table->string('quotation_number', 50)->unique();
            $table->foreignId('purchase_request_id')->nullable()->constrained('purchase_requests')->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->date('date');
            $table->date('response_deadline')->nullable();
            $table->date('expected_date')->nullable();
            $table->string('currency', 3)->default('MAD');
            $table->string('status', 20)->default('draft')->index();
            $table->text('notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_quotation_id')->constrained('purchase_quotations')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->string('description');
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 15, 3);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // One row per invited supplier, with the answer
        Schema::create('purchase_quotation_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_quotation_id')->constrained('purchase_quotations')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->string('status', 20)->default('waiting');
            $table->string('reference', 100)->nullable();
            $table->date('received_date')->nullable();
            $table->date('valid_until')->nullable();
            $table->unsignedInteger('delivery_days')->nullable();
            $table->string('payment_terms', 150)->nullable();
            $table->decimal('shipping_cost', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['purchase_quotation_id', 'supplier_id'], 'quotation_supplier_unique');
        });

        // No row for a line = the supplier did not quote that product
        Schema::create('purchase_quotation_offer_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_quotation_offer_id')->constrained('purchase_quotation_offers', 'id', 'quotation_offer_lines_offer_fk')->cascadeOnDelete();
            $table->foreignId('purchase_quotation_line_id')->constrained('purchase_quotation_lines', 'id', 'quotation_offer_lines_line_fk')->cascadeOnDelete();
            $table->decimal('unit_price', 12, 2);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0); // after discount, before VAT
            $table->timestamps();
            $table->unique(['purchase_quotation_offer_id', 'purchase_quotation_line_id'], 'quotation_offer_line_unique');
        });

        // The order form accepts 3 decimals but the column kept 2 (raw SQL: doctrine/dbal is not installed)
        DB::statement('ALTER TABLE purchase_order_lines MODIFY quantity DECIMAL(15,3) NOT NULL');
    }

    public function down(): void
    {
        // purchase_order_lines.quantity stays widened: narrowing it could lose data
        Schema::dropIfExists('purchase_quotation_offer_lines');
        Schema::dropIfExists('purchase_quotation_offers');
        Schema::dropIfExists('purchase_quotation_lines');
        Schema::dropIfExists('purchase_quotations');
    }
};
