<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateObligationPaymentStatusRequest;
use App\Models\AuditLog;
use App\Models\CardInvoicePayment;
use App\Models\Participant;
use App\Models\PaymentMethod;
use App\Services\AuditService;
use App\Services\PurchaseListingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class CardInvoicePaymentController extends Controller
{
    public function update(UpdateObligationPaymentStatusRequest $request, string $month, PaymentMethod $paymentMethod, string $closingDate, PurchaseListingService $purchaseListing, AuditService $audit): RedirectResponse
    {
        abort_unless($paymentMethod->type === PaymentMethod::TYPE_CREDIT, 404);

        try {
            $selectedMonth = CarbonImmutable::createFromFormat('!Y-m', $month);
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        abort_unless($selectedMonth->format('Y-m') === $month, 404);

        $selfId = (int) Participant::query()->where('is_default', true)->value('id');
        $invoiceGroups = $purchaseListing->forMonth($month, 'invoice', $selfId, $paymentMethod->id)['invoiceGroups'];
        $invoiceExists = $invoiceGroups->contains(fn (array $group): bool => $group['paymentMethodType'] === PaymentMethod::TYPE_CREDIT && $group['closingDate'] === $closingDate);

        abort_unless($invoiceExists, 404);

        $paid = $request->boolean('paid');

        DB::transaction(function () use ($paymentMethod, $closingDate, $paid, $audit): void {
            $payment = CardInvoicePayment::query()
                ->where('payment_method_id', $paymentMethod->id)
                ->whereDate('closing_date', $closingDate)
                ->lockForUpdate()
                ->first();

            if ($payment === null && ! $paid) {
                return;
            }

            $payment ??= new CardInvoicePayment([
                'payment_method_id' => $paymentMethod->id,
                'closing_date' => $closingDate,
            ]);

            $wasPaid = $payment->paid_at !== null;

            if ($wasPaid === $paid) {
                return;
            }

            $oldValues = ['paid_at' => $payment->paid_at?->toIso8601String()];
            $payment->paid_at = $paid ? now() : null;
            $payment->save();
            $audit->record(AuditLog::ACTION_UPDATE, $payment, oldValues: $oldValues, newValues: ['paid_at' => $payment->paid_at?->toIso8601String()], metadata: [
                'type' => 'card_invoice_payment_status',
                'payment_method_id' => $paymentMethod->id,
                'closing_date' => $closingDate,
            ]);
        });

        return to_route('purchases.index', [
            'month' => $month,
            'view' => 'invoice',
            'payment_method_id' => $paymentMethod->id,
            'closing_date' => $closingDate,
        ])
            ->with('success', $paid ? 'Fatura marcada como paga integralmente.' : 'Fatura marcada como não paga.');
    }
}
