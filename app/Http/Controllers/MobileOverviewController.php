<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Receipt;
use App\Models\User;
use App\Services\MobileSnapshotStatus;
use App\Services\MonthlyAnalysisService;
use App\Services\PurchaseListingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MobileOverviewController extends Controller
{
    public function __invoke(Request $request, MonthlyAnalysisService $analysis, PurchaseListingService $purchases, MobileSnapshotStatus $snapshotStatus): Response
    {
        $month = $this->validMonth($request->query('month'));
        $account = $request->user();
        abort_unless($account instanceof User, 403);

        $defaultParticipantId = (int) Participant::query()->where('is_default', true)->value('id');
        $participantId = $account->mobile_role === User::MOBILE_ROLE_PARTICIPANT ? (int) $account->participant_id : null;
        $analysisResult = $analysis->analyze($month, 'invoice');
        if ($participantId === null) {
            $summary = $analysisResult['summary'];
            $monthDate = Carbon::createFromFormat('!Y-m', $month);
            $receipts = Receipt::query()->whereNull('archived_at')
                ->whereBetween('received_at', [$monthDate->copy()->startOfMonth(), $monthDate->copy()->endOfMonth()]);
            $receiptsCents = (int) (clone $receipts)->sum('amount_cents');
            $recentReceipts = (clone $receipts)->orderByDesc('received_at')->limit(8)->get()
                ->map(fn (Receipt $receipt): array => [
                    'key' => 'receipt:'.$receipt->id,
                    'date' => $receipt->received_at->toDateString(),
                    'description' => $receipt->note ?: 'Recebimento',
                    'category' => null,
                    'amountCents' => $receipt->amount_cents,
                    'kind' => 'receipt',
                ]);
            $recentMovements = collect($analysisResult['purchaseReview'])->map(fn (array $item): array => [
                'key' => $item['key'],
                'date' => $item['date'],
                'description' => $item['description'],
                'category' => $item['categoryName'],
                'amountCents' => $item['amountCents'],
                'kind' => 'expense',
            ])->concat($recentReceipts)->sortByDesc('date')->take(6)->values();

            $overview = [
                'totalDisbursedCents' => $summary['totalDisbursedCents'],
                'ownConsumptionCents' => $summary['ownConsumptionCents'],
                'totalReceiptsCents' => $receiptsCents,
                'monthBalanceCents' => $receiptsCents - $summary['totalDisbursedCents'],
                'salaryCents' => $summary['salaryCents'],
            ];
        } else {
            $participant = Participant::query()->findOrFail($participantId);
            $participantBalance = collect($analysisResult['participants'])->firstWhere('id', $participantId);
            $listing = $purchases->forMonth($month, 'invoice', $defaultParticipantId, participantId: $participantId, ensureOccurrences: false);
            $personalItems = $listing['purchases']->map(fn ($purchase): array => $purchases->purchaseData($purchase, $defaultParticipantId, $participantId))
                ->concat($listing['occurrences']->map(fn ($occurrence): array => $purchases->occurrenceData($occurrence, $defaultParticipantId, $participantId)));
            $recentMovements = $personalItems->map(fn (array $item): array => [
                'key' => $item['type'].':'.$item['id'],
                'date' => $item['purchasedAt'],
                'description' => $item['description'],
                'category' => $item['category'],
                'amountCents' => $item['amountCents'],
                'kind' => 'expense',
            ])->sortByDesc('date')->take(6)->values();
            $overview = [
                'ownConsumptionCents' => (int) ($participantBalance['grossCents'] ?? 0),
                'outstandingCents' => max(0, (int) ($participantBalance['grossCents'] ?? 0) - (int) ($participantBalance['abatementsCents'] ?? 0)),
                'participantName' => $participant->name,
            ];
        }

        return Inertia::render('Mobile/Overview', [
            'accountName' => $account->name,
            'role' => $participantId === null ? 'owner' : 'participant',
            'selectedMonth' => $month,
            'summary' => $overview,
            'recentMovements' => $recentMovements,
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
