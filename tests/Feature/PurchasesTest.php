<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CardInvoicePayment;
use App\Models\Category;
use App\Models\Installment;
use App\Models\InstallmentAllocation;
use App\Models\Participant;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\ReceiptApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurchasesTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_purchase_flow_starts_with_type_selector_and_simple_form_has_its_own_route(): void
    {
        $this->get('/purchases/create')->assertInertia(fn (Assert $page) => $page->component('Purchases/TypeSelector'));
        $this->get('/purchases/create/simple')->assertInertia(fn (Assert $page) => $page->component('Purchases/Form'));
    }

    public function test_purchase_can_be_created_with_amount_stored_in_cents(): void
    {
        [$payer, $participant, $method, $category] = $this->catalogs();

        $this->post('/purchases', ['purchased_at' => '2026-10-12', 'description' => 'Mercado', 'card_name' => 'SUPERMERCADO TESTE', 'amount' => '123,45', 'payer_id' => $payer->id, 'payment_method_id' => $method->id])->assertRedirect();
        $this->assertDatabaseHas('purchases', ['description' => 'Mercado', 'card_name' => 'SUPERMERCADO TESTE', 'amount_cents' => 12345, 'archived_at' => null]);
    }

    public function test_loan_purchase_requires_and_persists_its_registered_due_date(): void
    {
        $payer = Participant::query()->where('is_default', true)->firstOrFail();
        $loan = PaymentMethod::create(['name' => 'Empréstimo', 'type' => PaymentMethod::TYPE_LOAN]);

        $this->post('/purchases', [
            'purchased_at' => '2026-09-12',
            'description' => 'Empréstimo para Maria',
            'amount' => '123,45',
            'payer_id' => $payer->id,
            'payment_method_id' => $loan->id,
        ])->assertSessionHasErrors('due_date');

        $this->post('/purchases', [
            'purchased_at' => '2026-09-12',
            'description' => 'Empréstimo para Maria',
            'amount' => '123,45',
            'payer_id' => $payer->id,
            'payment_method_id' => $loan->id,
            'due_date' => '2026-10-20',
        ])->assertRedirect();

        $purchase = Purchase::query()->where('description', 'Empréstimo para Maria')->firstOrFail();
        $this->assertSame(12345, $purchase->amount_cents);
        $this->assertSame('2026-10-20', $purchase->due_date->toDateString());
    }

    public function test_purchases_page_filters_active_purchases_by_month_and_total(): void
    {
        [$payer, $participant, $method, $category] = $this->catalogs();
        Purchase::create(['purchased_at' => '2026-10-12', 'description' => 'Outubro', 'amount_cents' => 10000, 'payer_id' => $payer->id, 'participant_id' => $participant->id, 'payment_method_id' => $method->id, 'category_id' => $category->id]);
        Purchase::create(['purchased_at' => '2026-09-12', 'description' => 'Setembro', 'amount_cents' => 20000, 'payer_id' => $payer->id, 'participant_id' => $participant->id, 'payment_method_id' => $method->id, 'category_id' => $category->id]);

        $this->get('/purchases?month=2026-10&view=calendar')->assertInertia(fn (Assert $page) => $page->component('Purchases/Index')->where('selectedMonth', '2026-10')->where('monthTotalCents', 10000)->has('purchases', 1)->where('purchases.0.description', 'Outubro'));
    }

    public function test_credit_invoice_payment_is_scoped_to_its_cycle_and_does_not_change_purchase_or_receipt_totals(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-10-01 12:00:00');
        $payer = Participant::query()->where('is_default', true)->firstOrFail();
        $card = PaymentMethod::create(['name' => 'Cartão Azul', 'type' => PaymentMethod::TYPE_CREDIT, 'closing_day' => 10]);
        $card->invoiceSettings()->firstOrFail()->update(['due_day' => 5]);
        $purchase = Purchase::create([
            'purchased_at' => '2026-10-12',
            'description' => 'Compra na fatura',
            'amount_cents' => 12500,
            'payer_id' => $payer->id,
            'payment_method_id' => $card->id,
        ]);

        $this->patch("/card-invoices/2026-12/payment-methods/{$card->id}/cycles/2026-11-10", [
            'paid' => true,
        ])->assertRedirect(route('purchases.index', ['month' => '2026-12', 'view' => 'invoice', 'payment_method_id' => $card->id, 'closing_date' => '2026-11-10']));

        $payment = CardInvoicePayment::query()->firstOrFail();
        $this->assertModelExists($payment);
        $this->assertSame($card->id, $payment->payment_method_id);
        $this->assertSame('2026-11-10', $payment->closing_date->toDateString());
        $this->assertSame('2026-10-01 12:00:00', $payment->paid_at->toDateTimeString());
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => CardInvoicePayment::class,
            'action' => AuditLog::ACTION_UPDATE,
        ]);
        $this->assertDatabaseHas('purchases', ['id' => $purchase->id, 'amount_cents' => 12500]);
        $this->assertDatabaseCount('receipts', 0);
        $this->patch("/card-invoices/2026-12/payment-methods/{$card->id}/cycles/2026-11-10", ['paid' => true])
            ->assertRedirect(route('purchases.index', ['month' => '2026-12', 'view' => 'invoice', 'payment_method_id' => $card->id, 'closing_date' => '2026-11-10']));
        $this->assertSame(1, AuditLog::query()->where('auditable_type', CardInvoicePayment::class)->where('action', AuditLog::ACTION_UPDATE)->count());
        $this->get('/purchases?month=2026-12&view=invoice')->assertInertia(fn (Assert $page) => $page
            ->where('monthTotalCents', 12500)
            ->where('invoiceGroups.0.paymentMethodType', PaymentMethod::TYPE_CREDIT)
            ->where('invoiceGroups.0.isPaid', true)
            ->where('invoiceGroups.0.totalCents', 12500));

        $this->patch("/card-invoices/2026-12/payment-methods/{$card->id}/cycles/2026-11-10", [
            'paid' => false,
        ])->assertRedirect(route('purchases.index', ['month' => '2026-12', 'view' => 'invoice', 'payment_method_id' => $card->id, 'closing_date' => '2026-11-10']));

        $this->assertNull($payment->fresh()->paid_at);
        $this->assertSame(2, AuditLog::query()->where('auditable_type', CardInvoicePayment::class)->where('action', AuditLog::ACTION_UPDATE)->count());
        $this->assertDatabaseHas('purchases', ['id' => $purchase->id, 'amount_cents' => 12500]);
    }

    public function test_pix_loan_charged_to_a_credit_card_remains_only_part_of_the_card_invoice(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-10-01 12:00:00');
        $payer = Participant::query()->where('is_default', true)->firstOrFail();
        $sister = Participant::create(['name' => 'Irmã']);
        $card = PaymentMethod::create(['name' => 'Cartão Azul', 'type' => PaymentMethod::TYPE_CREDIT, 'closing_day' => 10]);
        $card->invoiceSettings()->firstOrFail()->update(['due_day' => 5]);
        $purchase = Purchase::create([
            'purchased_at' => '2026-10-12',
            'description' => 'Pix emprestado à irmã no cartão',
            'amount_cents' => 300000,
            'payer_id' => $payer->id,
            'participant_id' => $sister->id,
            'payment_method_id' => $card->id,
        ]);

        $this->patch("/card-invoices/2026-12/payment-methods/{$card->id}/cycles/2026-11-10", ['paid' => true])
            ->assertRedirect(route('purchases.index', ['month' => '2026-12', 'view' => 'invoice', 'payment_method_id' => $card->id, 'closing_date' => '2026-11-10']));

        $this->get('/purchases?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->has('invoiceGroups', 1)
            ->where('invoiceGroups.0.paymentMethodType', PaymentMethod::TYPE_CREDIT)
            ->where('invoiceGroups.0.totalCents', 300000)
            ->where('invoiceGroups.0.isPaid', true));
        $this->assertDatabaseHas('purchases', ['id' => $purchase->id, 'participant_id' => $sister->id, 'amount_cents' => 300000]);
        $this->assertDatabaseCount('installments', 0);
        $this->assertDatabaseCount('installment_occurrences', 0);
        $this->assertDatabaseCount('receipts', 0);
        $this->assertDatabaseCount('card_invoice_payments', 1);
    }

    public function test_credit_invoice_payment_status_does_not_bleed_across_cards_or_cycles(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-10-01 12:00:00');
        $payer = Participant::query()->where('is_default', true)->firstOrFail();
        $firstCard = PaymentMethod::create(['name' => 'Cartão Azul', 'type' => PaymentMethod::TYPE_CREDIT, 'closing_day' => 10]);
        $firstCard->invoiceSettings()->firstOrFail()->update(['due_day' => 5]);
        $secondCard = PaymentMethod::create(['name' => 'Cartão Verde', 'type' => PaymentMethod::TYPE_CREDIT, 'closing_day' => 15]);
        $secondCard->invoiceSettings()->firstOrFail()->update(['due_day' => 5]);
        Purchase::create(['purchased_at' => '2026-10-12', 'description' => 'Fatura de dezembro', 'amount_cents' => 10000, 'payer_id' => $payer->id, 'payment_method_id' => $firstCard->id]);
        Purchase::create(['purchased_at' => '2026-11-12', 'description' => 'Fatura de janeiro', 'amount_cents' => 20000, 'payer_id' => $payer->id, 'payment_method_id' => $firstCard->id]);
        Purchase::create(['purchased_at' => '2026-10-20', 'description' => 'Outro cartão em dezembro', 'amount_cents' => 30000, 'payer_id' => $payer->id, 'payment_method_id' => $secondCard->id]);

        $this->patch("/card-invoices/2026-12/payment-methods/{$firstCard->id}/cycles/2026-11-10", ['paid' => true])
            ->assertRedirect(route('purchases.index', ['month' => '2026-12', 'view' => 'invoice', 'payment_method_id' => $firstCard->id, 'closing_date' => '2026-11-10']));

        $this->get('/purchases?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->has('invoiceGroups', 2)
            ->where('invoiceGroups.0.paymentMethod', 'Cartão Azul')
            ->where('invoiceGroups.0.closingDate', '2026-11-10')
            ->where('invoiceGroups.0.isPaid', true)
            ->where('invoiceGroups.1.paymentMethod', 'Cartão Verde')
            ->where('invoiceGroups.1.isPaid', false));
        $this->get('/purchases?month=2027-01')->assertInertia(fn (Assert $page) => $page
            ->has('invoiceGroups', 1)
            ->where('invoiceGroups.0.paymentMethodId', $firstCard->id)
            ->where('invoiceGroups.0.closingDate', '2026-12-10')
            ->where('invoiceGroups.0.isPaid', false));
    }

    public function test_debit_pix_and_cash_monthly_closings_do_not_allow_bank_invoice_payment(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-10-01 12:00:00');
        $payer = Participant::query()->where('is_default', true)->firstOrFail();

        foreach ([PaymentMethod::TYPE_DEBIT, PaymentMethod::TYPE_PIX, PaymentMethod::TYPE_CASH] as $type) {
            $method = PaymentMethod::create(['name' => ucfirst($type), 'type' => $type]);
            Purchase::create(['purchased_at' => '2026-12-05', 'description' => ucfirst($type), 'amount_cents' => 1000, 'payer_id' => $payer->id, 'payment_method_id' => $method->id]);

            $this->patch("/card-invoices/2026-12/payment-methods/{$method->id}/cycles/2026-12-31", ['paid' => true])->assertNotFound();
        }

        $this->assertDatabaseCount('card_invoice_payments', 0);
        $this->get('/purchases?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->has('invoiceGroups', 3)
            ->where('invoiceGroups.0.isPaid', null)
            ->where('invoiceGroups.1.isPaid', null)
            ->where('invoiceGroups.2.isPaid', null));
    }

    public function test_invoice_page_shows_due_alerts_for_unpaid_invoices_at_the_five_day_boundary(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-15 23:59:00');
        $payer = Participant::query()->where('is_default', true)->firstOrFail();
        $loanCategory = Category::create(['name' => 'Empréstimo']);
        $cards = [];

        foreach ([14, 15, 16, 19, 20, 22] as $dueDay) {
            $card = PaymentMethod::create([
                'name' => "Cartão dia {$dueDay}",
                'type' => PaymentMethod::TYPE_CREDIT,
                'closing_day' => 10,
            ]);
            $card->invoiceSettings()->firstOrFail()->update(['effective_from' => '2026-01-01', 'due_day' => $dueDay]);
            Purchase::create([
                'purchased_at' => '2026-11-11',
                'description' => "Compra com vencimento dia {$dueDay}",
                'amount_cents' => 1000 + $dueDay,
                'payer_id' => $payer->id,
                'payment_method_id' => $card->id,
                'category_id' => $dueDay === 14 ? $loanCategory->id : null,
            ]);
            $cards[$dueDay] = $card;

            if ($dueDay === 22) {
                CardInvoicePayment::create([
                    'payment_method_id' => $card->id,
                    'closing_date' => '2026-12-10',
                    'paid_at' => now(),
                ]);
            }
        }

        foreach ([PaymentMethod::TYPE_DEBIT, PaymentMethod::TYPE_PIX, PaymentMethod::TYPE_CASH] as $type) {
            $method = PaymentMethod::create(['name' => ucfirst($type), 'type' => $type]);
            Purchase::create([
                'purchased_at' => '2026-12-05',
                'description' => ucfirst($type),
                'amount_cents' => 500,
                'payer_id' => $payer->id,
                'payment_method_id' => $method->id,
            ]);
        }

        $this->get('/purchases?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->has('dueAlerts', 5)
            ->where('dueAlerts.0.type', 'card_invoice')
            ->where('dueAlerts.0.paymentMethod', 'Cartão dia 14')
            ->where('dueAlerts.0.dueDate', '2026-12-14')
            ->where('dueAlerts.0.closingDate', '2026-12-10')
            ->where('dueAlerts.0.daysUntilDue', -1)
            ->where('dueAlerts.0.severity', 'urgent')
            ->where('dueAlerts.1.dueDate', '2026-12-15')
            ->where('dueAlerts.1.daysUntilDue', 0)
            ->where('dueAlerts.1.severity', 'urgent')
            ->where('dueAlerts.2.dueDate', '2026-12-16')
            ->where('dueAlerts.2.daysUntilDue', 1)
            ->where('dueAlerts.2.severity', 'urgent')
            ->where('dueAlerts.3.dueDate', '2026-12-19')
            ->where('dueAlerts.3.daysUntilDue', 4)
            ->where('dueAlerts.3.severity', 'urgent')
            ->where('dueAlerts.4.dueDate', '2026-12-20')
            ->where('dueAlerts.4.daysUntilDue', 5)
            ->where('dueAlerts.4.severity', 'upcoming'));

        $this->get("/purchases?month=2026-12&payment_method_id={$cards[19]->id}&closing_date=2026-12-10")
            ->assertInertia(fn (Assert $page) => $page
                ->has('dueAlerts', 1)
                ->where('dueAlerts.0.paymentMethodId', $cards[19]->id)
                ->where('dueAlerts.0.closingDate', '2026-12-10'));

        $this->get('/purchases?month=2027-01')->assertInertia(fn (Assert $page) => $page->has('dueAlerts', 0));
        $this->get('/purchases?month=2026-12&view=calendar')->assertInertia(fn (Assert $page) => $page->has('dueAlerts', 0));
    }

    public function test_due_alerts_only_include_obligations_in_the_selected_payment_method_context(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-15 12:00:00');
        $payer = Participant::query()->where('is_default', true)->firstOrFail();
        $card = PaymentMethod::create(['name' => 'Cartão específico', 'type' => PaymentMethod::TYPE_CREDIT, 'closing_day' => 10]);
        $card->invoiceSettings()->firstOrFail()->update(['effective_from' => '2026-01-01', 'due_day' => 20]);
        Purchase::create([
            'purchased_at' => '2026-11-11',
            'description' => 'Compra do cartão',
            'amount_cents' => 10000,
            'payer_id' => $payer->id,
            'payment_method_id' => $card->id,
        ]);
        $loan = PaymentMethod::create(['name' => 'Empréstimo selecionado', 'type' => PaymentMethod::TYPE_LOAN]);
        $installment = Installment::create([
            'start_date' => '2026-12-01',
            'due_date' => '2026-12-18',
            'description' => 'Parcela de outro contexto',
            'total_cents' => 8000,
            'installment_count' => 1,
            'payer_id' => $payer->id,
            'payment_method_id' => $loan->id,
        ]);
        $occurrence = $installment->occurrences()->create([
            'installment_number' => 1,
            'purchased_at' => '2026-12-01',
            'due_date' => '2026-12-18',
            'description' => $installment->description,
            'amount_cents' => 8000,
            'payer_id' => $payer->id,
            'payment_method_id' => $loan->id,
        ]);

        $this->get('/purchases?month=2026-12')->assertInertia(fn (Assert $page) => $page->has('dueAlerts', 2));
        $this->get("/purchases?month=2026-12&payment_method_id={$card->id}&closing_date=2026-12-10")
            ->assertInertia(fn (Assert $page) => $page
                ->has('dueAlerts', 1)
                ->where('dueAlerts.0.type', 'card_invoice')
                ->where('dueAlerts.0.paymentMethodId', $card->id));
        $this->get("/purchases?month=2026-12&payment_method_id={$loan->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->has('dueAlerts', 1)
                ->where('dueAlerts.0.type', 'loan_installment')
                ->where('dueAlerts.0.occurrenceId', $occurrence->id));
    }

    public function test_loan_due_alerts_respect_the_selected_month_and_ignore_participant_receipts(): void
    {
        $this->withoutVite();
        $this->travelTo('2026-12-15 23:59:00');
        $self = Participant::query()->where('is_default', true)->firstOrFail();
        $participant = Participant::create(['name' => 'Pessoa devedora']);
        $loan = PaymentMethod::create(['name' => 'Empréstimo direto', 'type' => PaymentMethod::TYPE_LOAN]);
        $installment = Installment::create([
            'start_date' => '2026-12-01',
            'due_date' => '2026-12-15',
            'description' => 'Empréstimo da reforma',
            'total_cents' => 20000,
            'installment_count' => 2,
            'payer_id' => $self->id,
            'participant_id' => $participant->id,
            'payment_method_id' => $loan->id,
        ]);
        $firstOccurrence = $installment->occurrences()->create([
            'installment_number' => 1,
            'purchased_at' => '2026-12-01',
            'due_date' => '2026-12-15',
            'description' => $installment->description,
            'amount_cents' => 10000,
            'payer_id' => $self->id,
            'participant_id' => $participant->id,
            'payment_method_id' => $loan->id,
        ]);
        $secondOccurrence = $installment->occurrences()->create([
            'installment_number' => 2,
            'purchased_at' => '2026-12-01',
            'due_date' => '2027-01-15',
            'description' => $installment->description,
            'amount_cents' => 10000,
            'payer_id' => $self->id,
            'participant_id' => $participant->id,
            'payment_method_id' => $loan->id,
        ]);
        $allocation = InstallmentAllocation::factory()
            ->forOccurrence($firstOccurrence)
            ->forParticipant($participant)
            ->create(['amount_cents' => 10000]);
        $receipt = Receipt::create([
            'participant_id' => $participant->id,
            'received_at' => '2026-12-14',
            'amount_cents' => 10000,
        ]);
        ReceiptApplication::create([
            'receipt_id' => $receipt->id,
            'source_type' => 'installment_allocation',
            'source_id' => $allocation->id,
            'amount_cents' => 10000,
            'source' => 'manual',
        ]);

        $this->get('/purchases?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->has('dueAlerts', 1)
            ->where('dueAlerts.0.type', 'loan_installment')
            ->where('dueAlerts.0.occurrenceId', $firstOccurrence->id)
            ->where('dueAlerts.0.paymentMethod', 'Empréstimo direto')
            ->where('dueAlerts.0.description', 'Empréstimo da reforma')
            ->where('dueAlerts.0.installmentNumber', 1)
            ->where('dueAlerts.0.installmentCount', 2)
            ->where('dueAlerts.0.dueDate', '2026-12-15')
            ->where('dueAlerts.0.daysUntilDue', 0)
            ->where('dueAlerts.0.severity', 'urgent'));
        $this->get("/installments?occurrence={$firstOccurrence->id}")->assertInertia(fn (Assert $page) => $page->where('focusOccurrenceId', $firstOccurrence->id));
        $this->get('/purchases?month=2027-01')->assertInertia(fn (Assert $page) => $page
            ->has('dueAlerts', 1)
            ->where('dueAlerts.0.occurrenceId', $secondOccurrence->id)
            ->where('dueAlerts.0.dueDate', '2027-01-15'));

        $this->patch("/installment-occurrences/{$firstOccurrence->id}/bank-payment", ['paid' => true])->assertRedirect('/installments');
        $this->get('/purchases?month=2026-12')->assertInertia(fn (Assert $page) => $page->has('dueAlerts', 0));
        $this->assertDatabaseHas('receipt_applications', [
            'receipt_id' => $receipt->id,
            'source_id' => $allocation->id,
            'superseded_at' => null,
        ]);
    }

    public function test_card_invoice_payment_rejects_a_month_that_is_not_a_real_calendar_month(): void
    {
        $card = PaymentMethod::create(['name' => 'Cartão Azul', 'type' => PaymentMethod::TYPE_CREDIT, 'closing_day' => 10]);

        $this->patch("/card-invoices/2026-13/payment-methods/{$card->id}/cycles/2026-11-10", ['paid' => true])->assertNotFound();

        $this->assertDatabaseCount('card_invoice_payments', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_purchase_can_be_edited_archived_and_restored_without_deletion(): void
    {
        [$payer, $participant, $method, $category] = $this->catalogs();
        $purchase = Purchase::create(['purchased_at' => '2026-10-12', 'description' => 'Mercado', 'card_name' => 'MERCADO', 'amount_cents' => 10000, 'payer_id' => $payer->id, 'participant_id' => $participant->id, 'payment_method_id' => $method->id, 'category_id' => $category->id]);

        $this->patch("/purchases/{$purchase->id}", ['purchased_at' => '2026-10-13', 'description' => 'Mercado atualizado', 'card_name' => 'MERCADO NOVO', 'amount' => '110,00', 'payer_id' => $payer->id, 'participant_id' => $participant->id, 'payment_method_id' => $method->id, 'category_id' => $category->id])->assertRedirect('/');
        $this->assertDatabaseHas('purchases', ['id' => $purchase->id, 'description' => 'Mercado atualizado', 'card_name' => 'MERCADO NOVO', 'amount_cents' => 11000]);

        $this->patch("/purchases/{$purchase->id}/archive")->assertRedirect('/');
        $this->assertNotNull($purchase->fresh()->archived_at);
        $this->get('/purchases?month=2026-10&view=calendar')->assertInertia(fn (Assert $page) => $page->has('purchases', 0)->where('monthTotalCents', 0));

        $this->patch("/purchases/{$purchase->id}/restore")->assertRedirect('/');
        $this->assertNull($purchase->fresh()->archived_at);
    }

    public function test_purchase_can_be_deleted_permanently_with_its_division(): void
    {
        [$payer, $participant, $method, $category] = $this->catalogs();
        $purchase = Purchase::create(['purchased_at' => '2026-10-12', 'description' => 'Compra para excluir', 'amount_cents' => 10000, 'payer_id' => $payer->id, 'participant_id' => $participant->id, 'payment_method_id' => $method->id, 'category_id' => $category->id]);
        $purchase->allocations()->create(['participant_id' => $participant->id, 'amount_cents' => 10000]);

        $this->delete("/purchases/{$purchase->id}")
            ->assertRedirect('/')
            ->assertSessionHas('success', 'Compra excluída com sucesso.');

        $this->assertDatabaseMissing('purchases', ['id' => $purchase->id]);
        $this->assertDatabaseMissing('purchase_allocations', ['purchase_id' => $purchase->id]);
    }

    public function test_purchase_creation_opens_division_and_division_selects_participants_and_category(): void
    {
        [$payer, $participant, $method, $category] = $this->catalogs();

        $response = $this->post('/purchases', ['purchased_at' => '2026-10-14', 'description' => 'Compra minha', 'card_name' => 'LOJA', 'amount' => '25,00', 'payer_id' => $payer->id, 'payment_method_id' => $method->id]);
        $purchase = Purchase::query()->where('description', 'Compra minha')->firstOrFail();
        $response->assertRedirect("/purchases/{$purchase->id}/allocations/edit");

        $this->assertDatabaseHas('purchases', ['description' => 'Compra minha', 'payer_id' => $payer->id, 'participant_id' => null, 'category_id' => null]);
        $this->put("/purchases/{$purchase->id}/allocations", ['allocation_mode' => 'amount', 'allocations' => [['participant_id' => $payer->id, 'category_id' => $category->id, 'amount' => '25,00']]])->assertRedirect('/');
        $this->assertDatabaseHas('purchase_allocations', ['purchase_id' => $purchase->id, 'participant_id' => $payer->id, 'category_id' => $category->id, 'amount_cents' => 2500]);

        $this->assertDatabaseMissing('purchase_allocations', ['purchase_id' => $purchase->id, 'participant_id' => $participant->id, 'category_id' => $category->id]);
    }

    /** @return array{0: Participant, 1: Participant, 2: PaymentMethod, 3: Category} */
    private function catalogs(): array
    {
        $payer = Participant::query()->where('is_default', true)->firstOrFail();
        $participant = Participant::create(['name' => 'Maria']);
        $method = PaymentMethod::create(['name' => 'Pix', 'type' => PaymentMethod::TYPE_PIX]);
        $category = Category::create(['name' => 'Casa']);

        return [$payer, $participant, $method, $category];
    }
}
