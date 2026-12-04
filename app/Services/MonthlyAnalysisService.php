<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Category;
use App\Models\InstallmentOccurrence;
use App\Models\Participant;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\ReceiptApplication;
use App\Models\RecurrenceOccurrence;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MonthlyAnalysisService
{
    public function __construct(
        private readonly InvoiceCycleService $invoiceCycleService,
        private readonly BillingPeriodService $billingPeriod,
        private readonly PaymentMethodInvoiceSettingService $invoiceSettings,
    ) {}

    /** @return array<string, mixed> */
    public function analyze(string $selectedMonth, string $view, ?int $movementCategoryId = null): array
    {
        $month = Carbon::createFromFormat('!Y-m', $selectedMonth);
        $range = $view === 'invoice'
            ? $this->invoiceCycleService->sourceRangeForInvoiceMonth($month)
            : ['start' => $month->copy()->startOfMonth(), 'end' => $month->copy()->endOfMonth()];
        $periodStart = $range['start'];
        $periodEnd = $range['end'];
        $items = $this->items($periodStart, $periodEnd, $view === 'invoice' ? $selectedMonth : null)
            ->filter(fn (array $item): bool => $view !== 'invoice' || $this->inInvoice($item, $selectedMonth))
            ->values();

        return $this->buildAnalysis($items, $periodStart, $periodEnd, $movementCategoryId);
    }

    /** @return array<string, mixed> */
    public function analyzeRange(?CarbonInterface $periodStart, ?CarbonInterface $periodEnd): array
    {
        return $this->buildAnalysis($this->items($periodStart, $periodEnd), $periodStart, $periodEnd);
    }

    /** @return list<array{name: string, amountCents: int}> */
    public function invoiceCategoryTotals(string $selectedMonth): array
    {
        $month = Carbon::createFromFormat('!Y-m', $selectedMonth);
        $range = $this->invoiceCycleService->sourceRangeForInvoiceMonth($month);
        $items = $this->items($range['start'], $range['end'], $selectedMonth)
            ->filter(fn (array $item): bool => $this->inInvoice($item, $selectedMonth));
        $chargeableItems = $items->reject(fn (array $item): bool => $this->isPending($item))->values();

        return $this->groupOwnRows($chargeableItems, $this->selfId(), 'categoryName');
    }

    /** @param Collection<int, array<string, mixed>> $items */
    private function participantTotals(Collection $items): array
    {
        $totals = $items->groupBy('participantId')->map(fn (Collection $rows): int => (int) $rows->sum('amountCents'));
        $names = Participant::query()->whereIn('id', $totals->keys())->pluck('name', 'id');

        return $totals->map(fn (int $amountCents, int|string $participantId): array => [
            'id' => (int) $participantId,
            'name' => (string) $names->get($participantId),
            'amountCents' => $amountCents,
        ])->sortByDesc('amountCents')->values()->all();
    }

    /** @param Collection<int, array<string, mixed>> $items */
    private function buildAnalysis(Collection $items, ?CarbonInterface $periodStart, ?CarbonInterface $periodEnd, ?int $movementCategoryId = null): array
    {
        $chargeableItems = $items->reject(fn (array $item): bool => $this->isPending($item))->values();
        $selfId = $this->selfId();
        $participants = $this->participantRows($chargeableItems, $selfId, $periodEnd);
        $ownSummary = $this->ownSummary($items, $selfId);
        $movementCategories = $this->movementCategories($chargeableItems, $selfId);
        $selectedMovementCategoryId = $movementCategoryId !== null && Category::query()->whereKey($movementCategoryId)->exists()
            ? $movementCategoryId
            : null;

        return [
            'summary' => $this->summary($chargeableItems, $selfId),
            'participantExpenses' => $this->participantTotals($chargeableItems),
            'participants' => $participants,
            'ownSummary' => $ownSummary,
            'fullMessage' => $this->fullMessage($participants),
            'categories' => $this->groupOwnRows($chargeableItems, $selfId, 'categoryName'),
            'paymentMethods' => $this->groupOwnRows($chargeableItems, $selfId, 'paymentMethodName'),
            'paymentMethodTotals' => $this->groupRows($chargeableItems, 'paymentMethodName'),
            'weeklyMovement' => $this->weeklyMovement($chargeableItems, $selfId, $selectedMovementCategoryId),
            'movementCategories' => $movementCategories,
            'selectedMovementCategoryId' => $selectedMovementCategoryId,
            'origins' => $this->origins($chargeableItems),
            'purchaseReview' => $items->groupBy('sourceKey')->map(function (Collection $rows) use ($selfId): array {
                $item = $rows->first();
                $participants = $rows->pluck('participantName')->filter()->unique()->join(', ');

                return [
                    'key' => $item['key'],
                    'date' => $item['date'],
                    'description' => $item['description'],
                    'categoryName' => $item['categoryName'],
                    'cardName' => $item['cardName'],
                    'amountCents' => $item['sourceAmountCents'],
                    'origin' => $item['origin'],
                    'paymentMethodName' => $item['paymentMethodName'],
                    'participantName' => $participants !== '' ? $participants : $item['participantName'],
                    'isOwn' => $rows->contains(fn (array $row): bool => $row['participantId'] === $selfId),
                    'pending' => $item['paymentMethodId'] === null,
                ];
            })->values()->all(),
            'pendingReview' => $items->filter(fn (array $item): bool => $item['paymentMethodId'] === null)->unique('sourceKey')->count(),
        ];
    }

    /** @param Collection<int, array<string, mixed>> $items */
    private function summary(Collection $items, int $selfId): array
    {
        $bySource = $items->unique('sourceKey');
        $ownConsumption = (int) $items->filter(fn (array $item): bool => $item['participantId'] === $selfId)->sum('amountCents');
        $paidForOthers = (int) $items->filter(fn (array $item): bool => $item['payerId'] === $selfId && $item['participantId'] !== null && $item['participantId'] !== $selfId)->sum('amountCents');
        $salaryCents = AppSetting::query()->find(1)?->monthly_salary_cents;

        return [
            'ownConsumptionCents' => $ownConsumption,
            'paidForOthersCents' => $paidForOthers,
            'totalDisbursedCents' => (int) $bySource->filter(fn (array $item): bool => $item['payerId'] === $selfId)->sum('sourceAmountCents'),
            'salaryCents' => $salaryCents,
            'salaryRemainingCents' => $salaryCents === null ? null : $salaryCents - $ownConsumption,
        ];
    }

    /** @param Collection<int, array<string, mixed>> $items */
    private function participantRows(Collection $items, int $selfId, ?CarbonInterface $balanceUntil): array
    {
        $billableItems = $items->filter(fn (array $item): bool => $item['payerId'] === $selfId);
        $sourceKeysByType = $billableItems->pluck('key')->map(fn (string $sourceKey): array => explode(':', $sourceKey, 2))->groupBy(fn (array $parts): string => $parts[0])->map(fn (Collection $parts): array => $parts->pluck(1)->map(fn (string $id): int => (int) $id)->all());
        $itemsByParticipant = $billableItems->groupBy('participantId');
        $applicationsQuery = ReceiptApplication::query()->whereNull('superseded_at')
            ->whereHas('receipt', fn ($query) => $query->whereNull('archived_at')->when($balanceUntil, fn ($query, CarbonInterface $until) => $query->whereDate('received_at', '<=', $until)));
        if ($sourceKeysByType->isNotEmpty()) {
            $applicationsQuery->where(function ($query) use ($sourceKeysByType): void {
                foreach ($sourceKeysByType as $sourceType => $sourceIds) {
                    $query->orWhere(fn ($sourceQuery) => $sourceQuery->where('source_type', $sourceType)->whereIn('source_id', $sourceIds));
                }
            });
        }
        $applications = $sourceKeysByType->isEmpty() ? collect() : $applicationsQuery->with('receipt')->orderBy('receipt_id')->get();
        $appliedBySource = $applications
            ->groupBy(fn (ReceiptApplication $application): string => $application->source_type.':'.$application->source_id)
            ->map(fn (Collection $rows): int => (int) $rows->sum('amount_cents'));
        $abatementsByParticipant = $applications
            ->groupBy(fn (ReceiptApplication $application): string => $application->receipt->participant_id.':'.$application->receipt_id)
            ->map(function (Collection $rows): array {
                $receipt = $rows->first()->receipt;

                return [
                    'participantId' => $receipt->participant_id,
                    'date' => $receipt->received_at->format('Y-m-d'),
                    'amountCents' => (int) $rows->sum('amount_cents'),
                ];
            })
            ->groupBy('participantId')
            ->map(fn (Collection $rows): array => $rows->map(fn (array $abatement): array => ['date' => $abatement['date'], 'amountCents' => $abatement['amountCents']])->sortBy('date')->values()->all());

        $participantIds = $items->pluck('participantId')
            ->merge($items->pluck('payerId'))
            ->filter(fn (?int $id): bool => $id !== null && $id !== $selfId)
            ->unique();

        return Participant::query()->whereIn('id', $participantIds)->orderBy('name')->get()->map(function (Participant $participant) use ($items, $itemsByParticipant, $appliedBySource, $abatementsByParticipant, $selfId): array {
            $participantItems = $itemsByParticipant->get($participant->id, collect());
            $gross = (int) $participantItems->sum('amountCents');
            $abatements = (int) $participantItems->sum(fn (array $item): int => min($item['amountCents'], $appliedBySource[$item['key']] ?? 0));
            $payableCents = (int) $items->filter(fn (array $item): bool => $item['payerId'] === $participant->id && $item['participantId'] === $selfId)->sum('amountCents');
            $payableItems = $items->filter(fn (array $item): bool => $item['payerId'] === $participant->id && $item['participantId'] === $selfId);
            $payableAppliedCents = (int) $payableItems->sum(fn (array $item): int => min($item['amountCents'], $appliedBySource[$item['key']] ?? 0));
            $payableDetails = $payableItems->map(fn (array $item): array => [
                'date' => $item['date'],
                'description' => $item['description'],
                'amountCents' => $item['amountCents'],
                'outstandingCents' => max(0, $item['amountCents'] - ($appliedBySource[$item['key']] ?? 0)),
            ])->values()->all();
            $netFinal = $gross - $abatements - ($payableCents - $payableAppliedCents);
            $participantAbatements = $abatementsByParticipant->get($participant->id, []);
            $items = $participantItems->map(fn (array $item): array => [
                'date' => $item['date'],
                'description' => $item['description'],
                'cardName' => $item['cardName'],
                'origin' => $item['origin'],
                'amountCents' => $item['amountCents'],
                'abatementCents' => min($item['amountCents'], $appliedBySource[$item['key']] ?? 0),
                'finalCents' => max(0, $item['amountCents'] - ($appliedBySource[$item['key']] ?? 0)),
            ])->values()->all();
            $final = $netFinal;
            $status = $final > 0 ? 'chargeable' : ($final < 0 ? 'payable' : 'settled');
            $row = ['id' => $participant->id, 'name' => $participant->name, 'grossCents' => $gross, 'abatementsCents' => $abatements, 'abatements' => $participantAbatements, 'payableCents' => $payableCents, 'payableAppliedCents' => $payableAppliedCents, 'payableItems' => $payableDetails, 'finalCents' => $final, 'status' => $status, 'items' => $items];

            return [...$row, 'message' => $this->participantMessage($row)];
        })->filter(fn (array $row): bool => $row['grossCents'] > 0 || $row['abatementsCents'] > 0 || $row['finalCents'] !== 0)->values()->all();
    }

    /** @param Collection<int, array<string, mixed>> $items
     * @return array{id: int, name: string, grossCents: int, items: list<array<string, mixed>>, message: string}|null
     */
    private function ownSummary(Collection $items, int $selfId): ?array
    {
        $participantItems = $items->filter(fn (array $item): bool => $item['participantId'] === $selfId);
        if ($participantItems->isEmpty()) {
            return null;
        }

        $summaryItems = $participantItems->map(fn (array $item): array => [
            'date' => $item['date'],
            'description' => $item['description'],
            'cardName' => $item['cardName'],
            'origin' => $item['origin'],
            'amountCents' => $item['amountCents'],
            'abatementCents' => 0,
            'finalCents' => $item['amountCents'],
        ])->values()->all();
        $grossCents = (int) $participantItems->sum('amountCents');
        $name = (string) Participant::query()->whereKey($selfId)->value('name');

        return [
            'id' => $selfId,
            'name' => $name,
            'grossCents' => $grossCents,
            'items' => $summaryItems,
            'message' => "Resumo das suas compras no período — {$name}:\n".$this->messageDetails($summaryItems)."\n\nTotal: ".$this->formatMoney($grossCents),
        ];
    }

    /** @param list<array<string, mixed>> $participants */
    private function fullMessage(array $participants): string
    {
        $chargeable = collect($participants)->filter(fn (array $participant): bool => $participant['status'] === 'chargeable');
        $settled = collect($participants)->filter(fn (array $participant): bool => $participant['status'] !== 'chargeable')->pluck('name');
        $payable = collect($participants)->filter(fn (array $participant): bool => $participant['status'] === 'payable');
        $payableNote = $payable->isEmpty() ? '' : "\n\nVocê deve: ".$payable->map(fn (array $participant): string => $participant['name'].' ('.$this->formatMoney(abs($participant['finalCents'])).')')->implode(', ').'.';
        if ($chargeable->isEmpty()) {
            return $settled->isEmpty()
                ? 'Nenhuma cobrança a enviar neste período.'
                : "Nenhuma cobrança a enviar neste período.\n\nQuitados ou sem cobrança: ".$settled->implode(', ').'.'.$payableNote;
        }

        $sections = $chargeable->map(fn (array $participant): string => $participant['name'].":\n".$this->messageDetails($participant['items']).$this->messageAbatements($participant['abatements']).$this->messagePayableItems($participant['payableItems'])."\nTotal bruto: ".$this->formatMoney($participant['grossCents'])."\nAbatimentos: ".$this->formatMoney($participant['abatementsCents']).($participant['payableCents'] > 0 ? "\nCompras suas pagas por {$participant['name']}: ".$this->formatMoney($participant['payableCents']) : '')."\nValor líquido: ".$this->formatMoney($participant['finalCents']))->implode("\n\n");

        if ($settled->isNotEmpty()) {
            $sections .= "\n\nQuitados ou sem cobrança: ".$settled->implode(', ').'.';
        }

        return "Cobranças do período:\n\n".$sections.$payableNote;
    }

    /** @param array<string, mixed> $participant */
    private function participantMessage(array $participant): string
    {
        if ($participant['status'] === 'settled') {
            return "Olá, {$participant['name']}!\n\nSua conta está quitada neste período. Nenhuma cobrança a enviar.";
        }

        if ($participant['status'] === 'payable') {
            return "Olá, {$participant['name']}!\n\nNeste período, você deve ".$this->formatMoney(abs($participant['finalCents'])).'.';
        }

        return "Olá, {$participant['name']}!\n\nSegue o resumo das suas compras no período:\n".$this->messageDetails($participant['items']).$this->messageAbatements($participant['abatements']).$this->messagePayableItems($participant['payableItems'])."\n\nTotal bruto: ".$this->formatMoney($participant['grossCents'])."\nAbatimentos: ".$this->formatMoney($participant['abatementsCents']).($participant['payableCents'] > 0 ? "\nCompras suas pagas por você: ".$this->formatMoney($participant['payableCents']) : '')."\nValor líquido: ".$this->formatMoney($participant['finalCents']);
    }

    /** @param list<array<string, mixed>> $items */
    private function messageDetails(array $items): string
    {
        return collect($items)->map(fn (array $item): string => '- '.$item['description'].' ('.Carbon::parse($item['date'])->format('d/m/Y').'): '.$this->formatMoney($item['amountCents']))->implode("\n");
    }

    /** @param list<array{date: string, amountCents: int}> $abatements */
    private function messageAbatements(array $abatements): string
    {
        if ($abatements === []) {
            return '';
        }

        return "\n\nAbatimentos recebidos:\n".collect($abatements)
            ->map(fn (array $abatement): string => '- ('.Carbon::parse($abatement['date'])->format('d/m/Y').'): '.$this->formatMoney($abatement['amountCents']))
            ->implode("\n");
    }

    /** @param list<array{date: string, description: string, amountCents: int, outstandingCents: int}> $items */
    private function messagePayableItems(array $items): string
    {
        if ($items === []) {
            return '';
        }

        return "\n\nCompras suas pagas por mim (abatidas do saldo):\n".collect($items)
            ->map(fn (array $item): string => '- '.$item['description'].' ('.Carbon::parse($item['date'])->format('d/m/Y').'): '.$this->formatMoney($item['outstandingCents']))
            ->implode("\n");
    }

    private function formatMoney(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }

    /** @param Collection<int, array<string, mixed>> $items */
    private function groupOwnRows(Collection $items, int $selfId, string $field): array
    {
        return $items->filter(fn (array $item): bool => $item['participantId'] === $selfId)->groupBy(fn (array $item): string => $item[$field] ?? 'Sem informação')->map(fn (Collection $rows, string $name): array => ['name' => $name, 'amountCents' => (int) $rows->sum('amountCents')])->sortByDesc('amountCents')->values()->all();
    }

    /** @param Collection<int, array<string, mixed>> $items */
    private function groupRows(Collection $items, string $field): array
    {
        return $items
            ->filter(fn (array $item): bool => $item[$field] !== null)
            ->groupBy(fn (array $item): string => $item[$field])
            ->map(fn (Collection $rows, string $name): array => ['name' => $name, 'amountCents' => (int) $rows->sum('amountCents')])
            ->sortByDesc('amountCents')
            ->values()
            ->all();
    }

    /** @param Collection<int, array<string, mixed>> $items */
    private function movementCategories(Collection $items, int $selfId): array
    {
        return $items
            ->filter(fn (array $item): bool => $item['participantId'] === $selfId && $item['categoryId'] !== null)
            ->map(fn (array $item): array => ['id' => $item['categoryId'], 'name' => $item['categoryName']])
            ->unique('id')
            ->sortBy('name')
            ->values()
            ->all();
    }

    /** @param Collection<int, array<string, mixed>> $items */
    private function weeklyMovement(Collection $items, int $selfId, ?int $categoryId): array
    {
        return $items
            ->filter(fn (array $item): bool => $item['participantId'] === $selfId)
            ->when($categoryId !== null, fn (Collection $rows) => $rows->filter(fn (array $item): bool => $item['categoryId'] === $categoryId))
            ->groupBy(fn (array $item): int => intdiv(Carbon::parse($item['date'])->day - 1, 7) + 1)
            ->map(fn (Collection $rows, int $week): array => ['week' => $week, 'label' => 'Semana '.$week, 'amountCents' => (int) $rows->sum('amountCents')])
            ->sortKeys()
            ->values()
            ->all();
    }

    /** @param Collection<int, array<string, mixed>> $items */
    private function origins(Collection $items): array
    {
        return $items->unique('sourceKey')->groupBy('origin')->map(fn (Collection $rows): array => ['amountCents' => (int) $rows->sum('sourceAmountCents'), 'count' => $rows->count()])->all() + [
            'manual' => ['amountCents' => 0, 'count' => 0],
            'installment' => ['amountCents' => 0, 'count' => 0],
            'recurrence' => ['amountCents' => 0, 'count' => 0],
        ];
    }

    /** @param array<string, mixed> $item */
    private function isPending(array $item): bool
    {
        return $item['paymentMethodId'] === null;
    }

    /** @return Collection<int, array<string, mixed>> */
    private function items(?CarbonInterface $start, ?CarbonInterface $end, ?string $invoiceMonth = null): Collection
    {
        $items = collect();
        $selfId = $this->selfId();
        $participantNames = Participant::query()->pluck('name', 'id');
        $paymentMethods = PaymentMethod::query()->with('invoiceSettings')->get(['id', 'name', 'type', 'closing_day'])->keyBy('id');
        $purchases = Purchase::query()->active()->with(['allocations.category', 'paymentMethod', 'category'])
            ->where(fn ($query) => $this->applyPeriodBounds($query, 'purchased_at', $start, $end, $invoiceMonth))
            ->orderBy('purchased_at')->orderBy('id')->get();
        foreach ($purchases as $purchase) {
            $allocations = $purchase->allocations;
            if ($allocations->isEmpty()) {
                $items->push($this->row([
                    'origin' => $purchase->origin ?: 'manual',
                    'sourceType' => 'purchase',
                    'sourceId' => $purchase->id,
                    'sourceKey' => 'purchase:'.$purchase->id,
                    'date' => $purchase->purchased_at,
                    'dueDate' => $purchase->due_date,
                    'description' => $purchase->description,
                    'cardName' => $purchase->card_name,
                    'amountCents' => $purchase->amount_cents,
                    'sourceAmountCents' => $purchase->amount_cents,
                    'payerId' => $purchase->payer_id ?? $selfId,
                    'participantId' => $purchase->participant_id ?? $selfId,
                    'categoryId' => $purchase->category_id,
                    'categoryName' => $purchase->category?->name,
                    'paymentMethodId' => $purchase->payment_method_id,
                ], $participantNames, $paymentMethods));

                continue;
            }
            foreach ($allocations as $allocation) {
                $items->push($this->row([
                    'origin' => $purchase->origin ?: 'manual',
                    'sourceType' => 'purchase_allocation',
                    'sourceId' => $allocation->id,
                    'sourceKey' => 'purchase:'.$purchase->id,
                    'date' => $purchase->purchased_at,
                    'dueDate' => $purchase->due_date,
                    'description' => $purchase->description,
                    'cardName' => $purchase->card_name,
                    'amountCents' => $allocation->amount_cents,
                    'sourceAmountCents' => $purchase->amount_cents,
                    'payerId' => $purchase->payer_id ?? $selfId,
                    'participantId' => $allocation->participant_id ?? $selfId,
                    'categoryId' => $allocation->category_id,
                    'categoryName' => $allocation->category?->name,
                    'paymentMethodId' => $purchase->payment_method_id,
                ], $participantNames, $paymentMethods));
            }
        }
        foreach (InstallmentOccurrence::query()->whereNull('archived_at')->with(['installment', 'paymentMethod', 'category', 'allocations.participant', 'allocations.category'])
            ->where(fn ($query) => $this->applyPeriodBounds($query, 'purchased_at', $start, $end, $invoiceMonth))
            ->orderBy('purchased_at')->orderBy('id')->get() as $occurrence) {
            if ($occurrence->allocations->isEmpty()) {
                $items->push($this->row([
                    'origin' => 'installment',
                    'sourceType' => 'installment_occurrence',
                    'sourceId' => $occurrence->id,
                    'sourceKey' => 'installment_occurrence:'.$occurrence->id,
                    'date' => $occurrence->purchased_at,
                    'dueDate' => $occurrence->due_date,
                    'description' => $occurrence->description,
                    'cardName' => $occurrence->card_name,
                    'amountCents' => $occurrence->amount_cents,
                    'sourceAmountCents' => $occurrence->amount_cents,
                    'payerId' => $occurrence->payer_id ?? $selfId,
                    'participantId' => $occurrence->participant_id ?? $selfId,
                    'categoryId' => $occurrence->category_id,
                    'categoryName' => $occurrence->category?->name,
                    'paymentMethodId' => $occurrence->payment_method_id,
                ], $participantNames, $paymentMethods));

                continue;
            }

            foreach ($occurrence->allocations as $allocation) {
                $items->push($this->row([
                    'origin' => 'installment',
                    'sourceType' => 'installment_allocation',
                    'sourceId' => $allocation->id,
                    'sourceKey' => 'installment_occurrence:'.$occurrence->id,
                    'date' => $occurrence->purchased_at,
                    'dueDate' => $occurrence->due_date,
                    'description' => $occurrence->description,
                    'cardName' => $occurrence->card_name,
                    'amountCents' => $allocation->amount_cents,
                    'sourceAmountCents' => $occurrence->amount_cents,
                    'payerId' => $occurrence->payer_id ?? $selfId,
                    'participantId' => $allocation->participant_id ?? $selfId,
                    'categoryId' => $allocation->category_id,
                    'categoryName' => $allocation->category?->name,
                    'paymentMethodId' => $occurrence->payment_method_id,
                ], $participantNames, $paymentMethods));
            }
        }
        foreach (RecurrenceOccurrence::query()->whereNull('archived_at')->with(['recurrence', 'paymentMethod', 'category'])
            ->where(fn ($query) => $this->applyPeriodBounds($query, 'purchased_at', $start, $end, $invoiceMonth))
            ->orderBy('purchased_at')->orderBy('id')->get() as $occurrence) {
            $items->push($this->row([
                'origin' => 'recurrence',
                'sourceType' => 'recurrence_occurrence',
                'sourceId' => $occurrence->id,
                'sourceKey' => 'recurrence_occurrence:'.$occurrence->id,
                'date' => $occurrence->purchased_at,
                'dueDate' => $occurrence->due_date,
                'description' => $occurrence->description,
                'cardName' => $occurrence->card_name,
                'amountCents' => $occurrence->amount_cents,
                'sourceAmountCents' => $occurrence->amount_cents,
                'payerId' => $occurrence->payer_id ?? $selfId,
                'participantId' => $occurrence->participant_id ?? $selfId,
                'categoryId' => $occurrence->category_id,
                'categoryName' => $occurrence->category?->name,
                'paymentMethodId' => $occurrence->payment_method_id,
            ], $participantNames, $paymentMethods));
        }

        return $items->sortBy([['date', 'asc'], ['key', 'asc']])->values();
    }

    /**
     * @param  Builder<Purchase>|Builder<InstallmentOccurrence>|Builder<RecurrenceOccurrence>  $query
     */
    private function applyPeriodBounds(Builder $query, string $dateColumn, ?CarbonInterface $start, ?CarbonInterface $end, ?string $invoiceMonth): void
    {
        $query->where(function ($query) use ($dateColumn, $start, $end, $invoiceMonth): void {
            $query->where(function ($query) use ($dateColumn, $start, $end): void {
                $query->when($start, fn ($query, CarbonInterface $periodStart) => $query->whereDate($dateColumn, '>=', $periodStart))
                    ->when($end, fn ($query, CarbonInterface $periodEnd) => $query->whereDate($dateColumn, '<=', $periodEnd));
            });

            if ($invoiceMonth !== null) {
                $invoiceStart = Carbon::createFromFormat('!Y-m', $invoiceMonth)->startOfMonth();
                $invoiceEnd = $invoiceStart->copy()->endOfMonth();
                $query->orWhereBetween('due_date', [$invoiceStart->toDateString(), $invoiceEnd->toDateString()]);
            }
        });
    }

    /** @param array<string, mixed> $item */
    private function inInvoice(array $item, string $selectedMonth): bool
    {
        return $item['invoiceMonth'] === $selectedMonth;
    }

    /**
     * @param  array{origin: string, sourceType: string, sourceId: int, sourceKey: string, date: CarbonInterface, dueDate: ?CarbonInterface, description: string, cardName: ?string, amountCents: int, sourceAmountCents: int, payerId: int, participantId: ?int, categoryId: ?int, categoryName: ?string, paymentMethodId: ?int}  $data
     * @param  Collection<int|string, string>  $participantNames
     * @param  Collection<int|string, PaymentMethod>  $paymentMethods
     * @return array<string, mixed>
     */
    private function row(array $data, Collection $participantNames, Collection $paymentMethods): array
    {
        $paymentMethod = $paymentMethods->get($data['paymentMethodId']);
        $invoiceDetails = $paymentMethod?->type === PaymentMethod::TYPE_CREDIT
            ? $this->invoiceSettings->detailsFor($paymentMethod, $data['date'])
            : null;

        $dueDate = $this->billingPeriod->date($paymentMethod, $data['date'], $data['dueDate']);

        return ['key' => $data['sourceType'].':'.$data['sourceId'], 'sourceKey' => $data['sourceKey'], 'origin' => $data['origin'], 'date' => $data['date']->toDateString(), 'description' => $data['description'], 'cardName' => $data['cardName'], 'amountCents' => $data['amountCents'], 'sourceAmountCents' => $data['sourceAmountCents'], 'payerId' => $data['payerId'], 'participantId' => $data['participantId'], 'participantName' => $participantNames->get($data['participantId']), 'categoryId' => $data['categoryId'], 'categoryName' => $data['categoryName'], 'paymentMethodName' => $paymentMethod?->name, 'paymentMethodId' => $data['paymentMethodId'], 'paymentType' => $paymentMethod?->type, 'closingDay' => $invoiceDetails === null ? null : $invoiceDetails['closingDate']->day, 'dueDay' => $invoiceDetails === null ? null : $invoiceDetails['dueDate']?->day, 'invoiceMonth' => $dueDate?->format('Y-m') ?? ($paymentMethod === null ? $data['date']->format('Y-m') : null)];
    }

    private function selfId(): int
    {
        return (int) Participant::query()->where('is_default', true)->value('id');
    }
}
