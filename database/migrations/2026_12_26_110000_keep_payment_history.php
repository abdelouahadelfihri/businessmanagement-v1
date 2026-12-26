<?php

use App\Models\Purchases\PurchaseInvoice;
use App\Models\Sales\SaleInvoice;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payments used to change only the paid amount of the invoice. They are now kept in this table,
 * so what was already paid is added as one payment per invoice.
 */
return new class extends Migration {
    private const IMPORTED = 'Paid before the payment history';

    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });

        foreach (['sales_invoices' => SaleInvoice::class, 'purchase_invoices' => PurchaseInvoice::class] as $table => $class) {
            foreach (DB::table($table)->where('amount_paid', '>', 0)->orderBy('id')->get() as $invoice) {
                $known = (float) DB::table('payments')->where('payable_type', $class)->where('payable_id', $invoice->id)->sum('amount');
                $missing = round((float) $invoice->amount_paid - $known, 2);
                if ($missing <= 0) {
                    continue;
                }
                // Sales invoices kept the label of the method, payments keep its key
                $method = array_search($invoice->payment_method, PurchaseInvoice::PAYMENT_METHODS, true) ?: $invoice->payment_method;
                DB::table('payments')->insert([
                    'payable_type' => $class,
                    'payable_id' => $invoice->id,
                    'payment_date' => substr($invoice->paid_at ?? $invoice->date, 0, 10),
                    'amount' => $missing,
                    'payment_method' => $method,
                    'reference' => self::IMPORTED,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('payments')->where('reference', self::IMPORTED)->delete();

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
