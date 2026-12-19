<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('purchase_credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('credit_note_number', 50)->unique();
            $table->string('supplier_credit_number', 100)->nullable();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('purchase_return_id')->nullable()->constrained('purchase_returns')->nullOnDelete();
            $table->foreignId('purchase_invoice_id')->nullable()->constrained('purchase_invoices')->nullOnDelete();
            $table->date('date');
            $table->string('currency', 3)->default('MAD');
            $table->string('reason_type', 50);
            $table->text('reason')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('amount_applied', 15, 2)->default(0);
            $table->decimal('amount_refunded', 15, 2)->default(0);
            $table->string('refund_method', 50)->nullable();
            $table->date('refunded_at')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->text('notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_credit_note_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_credit_note_id')->constrained('purchase_credit_notes')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products');
            $table->string('description');
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Which invoices a credit note was used on, and for how much
        Schema::create('purchase_credit_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_credit_note_id')->constrained('purchase_credit_notes')->cascadeOnDelete();
            $table->foreignId('purchase_invoice_id')->constrained('purchase_invoices');
            $table->decimal('amount', 15, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->decimal('amount_credited', 15, 2)->default(0)->after('amount_paid');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoices', fn(Blueprint $table) => $table->dropColumn('amount_credited'));
        Schema::dropIfExists('purchase_credit_allocations');
        Schema::dropIfExists('purchase_credit_note_lines');
        Schema::dropIfExists('purchase_credit_notes');
    }
};
