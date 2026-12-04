<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\PurchaseAllocation;
use App\Models\Receipt;
use App\Models\ReceiptApplication;
use App\Services\BalanceService;
use App\Services\ExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingMonthConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_distinguishes_total_expenses_from_the_users_disbursement(): void
    {
        $self = Participant::query()->where('is_default', true)->firstOrFail();
        $other = Participant::create(['name' => 'Outra pessoa', 'active' => true]);
        $pix = PaymentMethod::create(['name' => 'Pix', 'type' => 'pix']);
        foreach ([[$self, 10000], [$other, 20000]] as [$payer, $amount]) {
            Purchase::create(['purchased_at' => '2026-12-01', 'description' => 'Despesa', 'amount_cents' => $amount, 'payer_id' => $payer->id, 'participant_id' => $self->id, 'payment_method_id' => $pix->id]);
        }
        $export = app(ExportService::class);
        $data = $export->data($export->selection(['mode' => 'billing', 'month' => '2026-12']));
        $this->assertSame(30000, $data['summary']['purchaseTotalCents']);
        $this->assertSame(10000, $data['summary']['totalDisbursedCents']);
        $this->assertSame($data['analysis']['summary']['totalDisbursedCents'], $data['summary']['totalDisbursedCents']);
    }

    public function test_receipt_spanning_months_can_be_edited_and_only_its_selected_share_is_exported(): void
    {
        $this->withoutVite();
        $self = Participant::query()->where('is_default', true)->firstOrFail();
        $other = Participant::create(['name' => 'Outra pessoa', 'active' => true]);
        $pix = PaymentMethod::create(['name' => 'Pix', 'type' => 'pix']);
        $purchases = [];
        foreach (['2026-11-01', '2026-12-01'] as $date) {
            $purchase = Purchase::create(['purchased_at' => $date, 'description' => 'Despesa', 'amount_cents' => 5000, 'payer_id' => $self->id, 'participant_id' => $other->id, 'payment_method_id' => $pix->id]);
            $purchases[] = $purchase->allocations()->create(['participant_id' => $other->id, 'amount_cents' => 5000]);
        }
        $receipt = Receipt::create(['participant_id' => $other->id, 'received_at' => '2026-12-02', 'amount_cents' => 10000]);
        app(BalanceService::class)->reconcileParticipant($other->id);
        Receipt::create(['participant_id' => $other->id, 'received_at' => '2027-01-01', 'amount_cents' => 90000]);
        $this->get("/receipts/{$receipt->id}/edit?month=2026-12")->assertInertia(fn (Assert $page) => $page->has('debts', 2));
        $this->put("/receipts/{$receipt->id}/applications?month=2026-12", ['applications' => array_map(fn (PurchaseAllocation $allocation): array => ['source_type' => 'purchase_allocation', 'source_id' => $allocation->id, 'amount' => '50,00'], $purchases)])->assertSessionHasNoErrors();
        $this->assertSame(10000, (int) $receipt->applications()->sum('amount_cents'));
        $export = app(ExportService::class);
        $data = $export->data($export->selection(['mode' => 'billing', 'month' => '2026-12']));
        $this->assertSame(1, $data['counts']['receipts']);
        $this->assertSame(5000, $data['summary']['receiptTotalCents']);
        $this->assertSame(5000, $data['receipts'][0]['billing_applied_cents']);
        $this->assertSame(10000, $data['receipts'][0]['amount_cents']);
        $this->put("/receipts/{$receipt->id}/applications?month=2026-12", ['applications' => [['source_type' => 'purchase_allocation', 'source_id' => $purchases[1]->id, 'amount' => '50,00']]])->assertSessionHasNoErrors();
        $this->assertSame(5000, (int) $receipt->applications()->sum('amount_cents'));
        $this->assertFalse($receipt->applications()->where('source_id', $purchases[0]->id)->exists());
    }

    public function test_monthly_screens_select_the_same_credit_and_cash_expenses(): void
    {
        $this->withoutVite();
        $self = Participant::query()->where('is_default', true)->firstOrFail();
        $card = PaymentMethod::create(['name' => 'Cartão', 'type' => 'credit', 'closing_day' => 5]);
        $card->latestInvoiceSetting()->update(['due_day' => 10, 'effective_from' => '2026-01-01']);
        $debit = PaymentMethod::create(['name' => 'Débito', 'type' => 'debit']);
        foreach ([['2026-11-06', 10000, $card], ['2026-12-06', 90000, $card], ['2026-12-15', 2000, $debit], ['2026-11-15', 8000, $debit]] as [$date, $amount, $method]) {
            Purchase::create(['purchased_at' => $date, 'description' => 'Despesa de conferência', 'amount_cents' => $amount, 'payer_id' => $self->id, 'participant_id' => $self->id, 'payment_method_id' => $method->id]);
        }
        foreach (['/', '/analysis', '/balances'] as $path) {
            $this->get($path.'?month=2026-12')->assertSuccessful()->assertInertia(fn (Assert $page) => $page->where('selectedMonth', '2026-12')->where('summary.ownConsumptionCents', 12000));
        }
        $this->get('/exports?month=2026-12')->assertSuccessful()->assertInertia(fn (Assert $page) => $page->where('summary.totalDisbursedCents', 12000)->where('mode', 'billing'));
        $this->get('/analysis')->assertInertia(fn (Assert $page) => $page->where('selectedMonth', '2026-12')->where('summary.ownConsumptionCents', 12000));
        $this->get('/purchases?month=2026-12')->assertSuccessful()->assertInertia(fn (Assert $page) => $page->where('monthTotalCents', 12000));
    }

    public function test_billing_pages_and_exports_apply_receipts_received_after_the_selected_invoice(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-15 12:00:00');
        $self = Participant::query()->where('is_default', true)->firstOrFail();
        $maria = Participant::create(['name' => 'Maria']);
        $card = PaymentMethod::create(['name' => 'Cartão novembro', 'type' => 'credit', 'closing_day' => 5]);
        $card->latestInvoiceSetting()->update(['due_day' => 10, 'effective_from' => '2026-01-01']);
        $purchase = Purchase::create(['purchased_at' => '2026-10-06', 'description' => 'Dívida de novembro', 'amount_cents' => 30000, 'payer_id' => $self->id, 'payment_method_id' => $card->id]);
        $allocation = $purchase->allocations()->create(['participant_id' => $maria->id, 'amount_cents' => 30000]);
        $receipt = Receipt::create(['participant_id' => $maria->id, 'received_at' => '2026-12-01', 'amount_cents' => 10000]);
        ReceiptApplication::create(['receipt_id' => $receipt->id, 'source_type' => 'purchase_allocation', 'source_id' => $allocation->id, 'purchase_allocation_id' => $allocation->id, 'amount_cents' => 10000, 'source' => 'manual']);

        $this->get('/analysis?month=2026-11')
            ->assertInertia(fn (Assert $page) => $page
                ->where('participants.0.grossCents', 30000)
                ->where('participants.0.abatementsCents', 10000)
                ->where('participants.0.finalCents', 20000));

        $this->get('/balances?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('summary.paidForOthersCents', 20000)
            ->where('participants.0.receivableCents', 20000));

        $this->get('/?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('personChart.balances.0.netCents', 20000)
            ->where('personChart.balances.0.amountCents', 20000));

        $export = app(ExportService::class);
        $data = $export->data($export->selection(['mode' => 'billing', 'month' => '2026-11']));

        $this->assertSame(20000, $data['analysis']['participants'][0]['finalCents']);
    }

    public function test_invoice_receipts_show_only_the_amount_applied_to_the_selected_invoice(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-15 12:00:00');
        $self = Participant::query()->where('is_default', true)->firstOrFail();
        $maria = Participant::create(['name' => 'Maria']);
        $card = PaymentMethod::create(['name' => 'Cartão por fatura', 'type' => 'credit', 'closing_day' => 5]);
        $card->latestInvoiceSetting()->update(['due_day' => 10, 'effective_from' => '2026-01-01']);
        $novemberPurchase = Purchase::create(['purchased_at' => '2026-10-06', 'description' => 'Fatura de novembro', 'amount_cents' => 30000, 'payer_id' => $self->id, 'payment_method_id' => $card->id]);
        $novemberAllocation = $novemberPurchase->allocations()->create(['participant_id' => $maria->id, 'amount_cents' => 30000]);
        $decemberPurchase = Purchase::create(['purchased_at' => '2026-11-06', 'description' => 'Fatura de dezembro', 'amount_cents' => 100000, 'payer_id' => $self->id, 'payment_method_id' => $card->id]);
        $decemberAllocation = $decemberPurchase->allocations()->create(['participant_id' => $maria->id, 'amount_cents' => 100000]);
        $receiptAcrossInvoices = Receipt::create(['participant_id' => $maria->id, 'received_at' => '2026-12-01', 'amount_cents' => 20000]);
        ReceiptApplication::create(['receipt_id' => $receiptAcrossInvoices->id, 'source_type' => 'purchase_allocation', 'source_id' => $novemberAllocation->id, 'purchase_allocation_id' => $novemberAllocation->id, 'amount_cents' => 10000, 'source' => 'manual']);
        ReceiptApplication::create(['receipt_id' => $receiptAcrossInvoices->id, 'source_type' => 'purchase_allocation', 'source_id' => $decemberAllocation->id, 'purchase_allocation_id' => $decemberAllocation->id, 'amount_cents' => 5000, 'source' => 'manual']);
        $receiptForDecember = Receipt::create(['participant_id' => $maria->id, 'received_at' => '2026-12-02', 'amount_cents' => 50000]);
        ReceiptApplication::create(['receipt_id' => $receiptForDecember->id, 'source_type' => 'purchase_allocation', 'source_id' => $decemberAllocation->id, 'purchase_allocation_id' => $decemberAllocation->id, 'amount_cents' => 50000, 'source' => 'manual']);

        $this->get('/balances?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->has('receipts', 1)
            ->where('receipts.0.id', $receiptAcrossInvoices->id)
            ->where('receipts.0.amountCents', 20000)
            ->where('receipts.0.appliedCents', 10000)
            ->where('receipts.0.otherAppliedCents', 5000)
            ->where('receipts.0.creditCents', 5000));

        $this->get('/balances?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->has('receipts', 2)
            ->where('receipts.0.id', $receiptForDecember->id)
            ->where('receipts.0.appliedCents', 50000)
            ->where('receipts.0.otherAppliedCents', 0)
            ->where('receipts.1.id', $receiptAcrossInvoices->id)
            ->where('receipts.1.appliedCents', 5000)
            ->where('receipts.1.otherAppliedCents', 10000));
    }

    public function test_dashboard_keeps_unapplied_credit_separate_from_the_selected_invoice_balance(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-15 12:00:00');
        $self = Participant::query()->where('is_default', true)->firstOrFail();
        $maria = Participant::create(['name' => 'Maria']);
        $card = PaymentMethod::create(['name' => 'Cartão com crédito', 'type' => 'credit', 'closing_day' => 5]);
        $card->latestInvoiceSetting()->update(['due_day' => 10, 'effective_from' => '2026-01-01']);
        $purchase = Purchase::create(['purchased_at' => '2026-10-06', 'description' => 'Fatura de novembro', 'amount_cents' => 30000, 'payer_id' => $self->id, 'payment_method_id' => $card->id]);
        $allocation = $purchase->allocations()->create(['participant_id' => $maria->id, 'amount_cents' => 30000]);
        Receipt::create(['participant_id' => $maria->id, 'received_at' => '2026-11-01', 'amount_cents' => 5000]);
        $receipt = Receipt::create(['participant_id' => $maria->id, 'received_at' => '2026-12-01', 'amount_cents' => 10000]);
        ReceiptApplication::create(['receipt_id' => $receipt->id, 'source_type' => 'purchase_allocation', 'source_id' => $allocation->id, 'purchase_allocation_id' => $allocation->id, 'amount_cents' => 10000, 'source' => 'manual']);

        $this->get('/balances?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('participants.0.name', 'Maria')
            ->where('participants.0.receivableCents', 20000)
        );

        $this->get('/?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('view', 'invoice')
            ->has('personChart.balances', 1)
            ->where('personChart.balances.0.name', 'Maria')
            ->where('personChart.balances.0.netCents', 20000)
            ->where('personChart.balances.0.creditCents', 5000)
            ->where('personChart.balances.0.amountCents', 20000));
    }
}
