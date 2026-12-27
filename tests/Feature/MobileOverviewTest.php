<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\PurchaseAllocation;
use App\Models\Receipt;
use App\Models\ReceiptApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MobileOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_participant_sees_invoice_amount_and_remaining_after_recorded_payments(): void
    {
        $self = Participant::query()->where('is_default', true)->firstOrFail();
        $sister = Participant::create(['name' => 'Irmã']);
        $card = PaymentMethod::create(['name' => 'Cartão', 'type' => PaymentMethod::TYPE_CREDIT, 'closing_day' => 5]);
        $card->latestInvoiceSetting()->update(['due_day' => 10, 'effective_from' => '2026-01-01']);
        $purchase = Purchase::create([
            'purchased_at' => '2026-11-06',
            'description' => 'Compra de dezembro',
            'amount_cents' => 413438,
            'payer_id' => $self->id,
            'payment_method_id' => $card->id,
        ]);
        $allocation = PurchaseAllocation::create([
            'purchase_id' => $purchase->id,
            'participant_id' => $sister->id,
            'amount_cents' => 413438,
        ]);
        $account = User::factory()->create([
            'name' => 'Suzy',
            'username' => 'suzy',
            'mobile_role' => User::MOBILE_ROLE_PARTICIPANT,
            'participant_id' => $sister->id,
        ]);

        $this->actingAs($account)->get('/mobile?month=2026-12')
            ->assertInertia(fn (Assert $page) => $page
                ->where('mobileRole', User::MOBILE_ROLE_PARTICIPANT)
                ->where('summary.ownConsumptionCents', 413438)
                ->where('summary.outstandingCents', 413438));

        $receipt = Receipt::create(['participant_id' => $sister->id, 'received_at' => '2026-12-07', 'amount_cents' => 413438]);
        ReceiptApplication::create([
            'receipt_id' => $receipt->id,
            'source_type' => 'purchase_allocation',
            'source_id' => $allocation->id,
            'purchase_allocation_id' => $allocation->id,
            'amount_cents' => 413438,
            'source' => 'manual',
        ]);

        $this->actingAs($account)->get('/mobile?month=2026-12')
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.ownConsumptionCents', 413438)
                ->where('summary.outstandingCents', 0));
    }

    public function test_owner_mobile_page_shares_role_for_full_workspace_navigation(): void
    {
        $owner = User::factory()->create([
            'mobile_role' => User::MOBILE_ROLE_OWNER,
        ]);

        $this->actingAs($owner)->get('/mobile')
            ->assertInertia(fn (Assert $page) => $page
                ->where('mobileRole', User::MOBILE_ROLE_OWNER));
    }
}
