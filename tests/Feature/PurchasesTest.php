<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CardInvoicePayment;
use App\Models\Category;
use App\Models\Participant;
use App\Models\PaymentMethod;
use App\Models\Purchase;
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
