<?php

namespace App\Services\Finance;

use App\Models\Finance\Payment;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Sales\SaleInvoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds and deletes payments, and keeps the paid amount, balance and status of the invoice in step. */
class InvoicePaymentService
{
    /** @param array{amount: mixed, payment_date: mixed, payment_method?: ?string, reference?: ?string} $data */
    public function record(SaleInvoice|PurchaseInvoice $invoice, array $data): Payment
    {
        return DB::transaction(function () use ($invoice, $data) {
            // Locked: another payment or a credit note may be lowering the balance at the same time
            $invoice = $invoice::lockForUpdate()->findOrFail($invoice->id);
            $amount = round((float) $data['amount'], 2);

            if (! $this->acceptsPayments($invoice)) {
                $this->refuse($invoice instanceof SaleInvoice
                    ? 'Payments can only be recorded on issued invoices that are not fully paid.'
                    : 'Payments can only be recorded on validated invoices that are not fully paid.');
            }
            $balance = $this->balance($invoice);
            if ($amount > $balance) {
                $this->refuse('The amount cannot exceed the balance due (' . number_format($balance, 2) . ').');
            }

            $payment = Payment::create([
                'payable_type' => $invoice::class,
                'payable_id' => $invoice->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'payment_method' => $data['payment_method'] ?? null,
                'reference' => $data['reference'] ?? null,
                'created_by' => Auth::id(),
            ]);

            if ($payment->payment_method) {
                // Sales invoices keep the label, purchase invoices the key
                $invoice->payment_method = $invoice instanceof SaleInvoice ? $payment->method_label : $payment->payment_method;
            }
            $this->changePaid($invoice, $amount);

            return $payment;
        });
    }

    public function delete(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $invoice = $payment->payable_type::lockForUpdate()->find($payment->payable_id);
            $payment = Payment::lockForUpdate()->findOrFail($payment->id); // refused when just deleted by someone else
            $payment->delete();

            if ($invoice) {
                $this->changePaid($invoice, -(float) $payment->amount);
            }
        });
    }

    public function acceptsPayments(SaleInvoice|PurchaseInvoice $invoice): bool
    {
        $open = $invoice instanceof SaleInvoice
            ? in_array($invoice->status, ['issued', 'partial'], true)
            : $invoice->status === 'validated';

        return $open && $this->balance($invoice) > 0;
    }

    public function balance(SaleInvoice|PurchaseInvoice $invoice): float
    {
        return $invoice instanceof SaleInvoice
            ? round((float) $invoice->total - (float) $invoice->amount_paid, 2)
            : $invoice->balance_due;
    }

    private function changePaid(SaleInvoice|PurchaseInvoice $invoice, float $change): void
    {
        $invoice->amount_paid = max(0, round((float) $invoice->amount_paid + $change, 2));
        $lastPayment = Payment::where('payable_type', $invoice::class)->where('payable_id', $invoice->id)->max('payment_date');

        if ($invoice instanceof SaleInvoice) {
            $balance = $this->balance($invoice);
            $invoice->balance_due = max(0, $balance);
            $invoice->status = $balance <= 0 ? 'paid' : ((float) $invoice->amount_paid > 0 ? 'partial' : 'issued');
            $invoice->paid_at = $balance <= 0 ? $lastPayment : null;
        } else {
            $invoice->refreshPaymentStatus();
            $invoice->paid_at = $lastPayment;
        }
        $invoice->save();
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['amount' => $message]);
    }
}
