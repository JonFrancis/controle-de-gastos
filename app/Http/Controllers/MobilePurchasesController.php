<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\User;
use App\Services\MobileSnapshotStatus;
use App\Services\PurchaseListingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MobilePurchasesController extends Controller
{
    public function __invoke(Request $request, PurchaseListingService $listingService, MobileSnapshotStatus $snapshotStatus): Response
    {
        $month = $this->validMonth($request->query('month'));
        $account = $request->user();
        abort_unless($account instanceof User, 403);

        $defaultParticipantId = (int) Participant::query()->where('is_default', true)->value('id');
        $participantId = $account->mobile_role === User::MOBILE_ROLE_PARTICIPANT ? (int) $account->participant_id : null;
        $listing = $listingService->forMonth($month, 'invoice', $defaultParticipantId, participantId: $participantId, ensureOccurrences: false);
        $items = $listing['purchases']->map(fn ($purchase): array => $listingService->purchaseData($purchase, $defaultParticipantId, $participantId))
            ->concat($listing['occurrences']->map(fn ($occurrence): array => $listingService->occurrenceData($occurrence, $defaultParticipantId, $participantId)))
            ->sortByDesc('purchasedAt')
            ->map(fn (array $item): array => [
                'key' => $item['type'].':'.$item['id'],
                'date' => $item['purchasedAt'],
                'description' => $item['description'],
                'amountCents' => $item['amountCents'],
                'participant' => $item['participant'],
                'category' => $item['category'],
                'paymentMethod' => $item['paymentMethod'],
                'origin' => $item['origin'],
            ])
            ->values();

        $invoiceGroups = $listing['invoiceGroups']->map(fn (array $group): array => [
            'paymentMethod' => $group['paymentMethod'],
            'color' => $group['color'],
            'closingDate' => $group['closingDate'],
            'dueDate' => $group['dueDate'],
            'totalCents' => $group['totalCents'],
        ])->values();

        return Inertia::render('Mobile/Purchases', [
            'accountName' => $account->name,
            'role' => $participantId === null ? 'owner' : 'participant',
            'selectedMonth' => $month,
            'items' => $items,
            'invoiceGroups' => $invoiceGroups,
            'totalCents' => (int) $items->sum('amountCents'),
            'lastSyncedAt' => $snapshotStatus->syncedAt()?->toIso8601String(),
        ]);
    }

    private function validMonth(mixed $value): string
    {
        $candidate = (string) $value;

        if (preg_match('/^\d{4}-\d{2}$/', $candidate) !== 1) {
            return now()->format('Y-m');
        }

        try {
            $month = Carbon::createFromFormat('!Y-m', $candidate);
        } catch (\Throwable) {
            return now()->format('Y-m');
        }

        return $month->format('Y-m') === $candidate ? $candidate : now()->format('Y-m');
    }
}
