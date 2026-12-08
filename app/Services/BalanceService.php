<?php

namespace App\Services;

use App\Models\InstallmentOccurrence;
use App\Models\Participant;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\ReceiptApplication;
use App\Models\RecurrenceOccurrence;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type ExpenseRow array{
 *     key: string,
 *     source_type: 'purchase'|'purchase_allocation'|'installment_occurrence'|'installment_allocation'|'recurrence_occurrence',
 *     source_id: int,
 *     purchased_at: string,
 *     due_date: string|null,
 *     amount_cents: int,
 *     payer_id: int,
 *     participant_id: int|null,
 *     description: string,
 *     payment_method_type: string|null
 * }
 * @phpstan-type OutstandingExpenseRow array{
 *     key: string,
 *     source_type: 'purchase'|'purchase_allocation'|'installment_occurrence'|'installment_allocation'|'recurrence_occurrence',
 *     source_id: int,
 *     purchased_at: string,
 *     due_date: string|null,
 *     amount_cents: int,
 *     payer_id: int,
 *     participant_id: int|null,
 *     description: string,
 *     payment_method_type: string|null,
 *     applied_cents: int,
 *     outstanding_cents: int
 * }
 * @phpstan-type ParticipantBalance array{
 *     id: int,
 *     name: string,
 *     receivableCents: int,
 *     payableCents: int,
 *     netCents: int,
 *     creditCents: int,
 *     receivableItems: list<OutstandingExpenseRow>,
 *     payableItems: list<OutstandingExpenseRow>,
 *     hasMovement: bool
 * }
 * @phpstan-type ReceiptRow array{
 *     id: int,
 *     participantId: int,
 *     participant: string|null,
 *     receivedAt: string,
 *     amountCents: int,
 *     appliedCents: int,
 *     otherAppliedCents: int,
 *     creditCents: int,
 *     note: string|null,
 *     manual: bool
 * }
 */
class BalanceService
{
    public function __construct(
        private readonly PaymentMethodInvoiceSettingService $invoiceSettings,
        private readonly BillingPeriodService $billingPeriod,
        private readonly RecurrenceService $recurrenceService,
    ) {}

    /** @param list<int> $preservedApplicationIds */
    public function reconcileParticipant(int $participantId, array $preservedApplicationIds = []): void
    {
        DB::transaction(function () use ($participantId, $preservedApplicationIds): void {
            $debts = $this->debtItems()->filter(fn (array $debt): bool => $debt['participant_id'] === $participantId)->values();
            $debtsByKey = $debts->keyBy('key');
            $validDebtKeys = $debts->pluck('key')->flip();
            $applicationsToReconcile = ReceiptApplication::query()
                ->whereHas('receipt', fn (Builder $query): Builder => $query->where('participant_id', $participantId))
                ->whereNull('superseded_at')
                ->get()
                ->filter(fn (ReceiptApplication $application): bool => ! in_array((int) $application->id, $preservedApplicationIds, true)
                    && ($application->source === 'automatic' || ! $validDebtKeys->has($application->source_type.':'.$application->source_id)));

            if ($applicationsToReconcile->isNotEmpty()) {
                $applicationsToReconcile->toQuery()->update(['superseded_at' => now()]);
            }

            $manualApplications = ReceiptApplication::query()
                ->whereHas('receipt', fn (Builder $query): Builder => $query->where('participant_id', $participantId))
                ->whereNull('superseded_at')
                ->where('source', 'manual')
                ->orderBy('id')
                ->get();
            $remainingManualDebts = $debts->mapWithKeys(fn (array $debt): array => [$debt['key'] => $debt['amount_cents']]);

            foreach ($manualApplications as $application) {
                $key = $application->source_type.':'.$application->source_id;

                if (! $remainingManualDebts->has($key)) {
                    continue;
                }

                $remaining = (int) $remainingManualDebts->get($key);
                if ($application->amount_cents <= $remaining) {
                    $remainingManualDebts->put($key, $remaining - $application->amount_cents);

                    continue;
                }

                $application->update(['superseded_at' => now()]);
                if ($remaining > 0) {
                    $this->createApplication($application->receipt_id, $debtsByKey->get($key), $remaining, 'manual');
                }
                $remainingManualDebts->put($key, 0);
            }

            $applications = ReceiptApplication::query()
                ->whereHas('receipt', fn (Builder $query): Builder => $query->where('participant_id', $participantId))
                ->whereNull('superseded_at')
                ->get()
                ->groupBy(fn (ReceiptApplication $application): string => $application->source_type.':'.$application->source_id)
                ->map(fn (Collection $rows): int => (int) $rows->sum('amount_cents'));
            $remainingDebts = $debts->mapWithKeys(fn (array $debt): array => [$debt['key'] => max(0, $debt['amount_cents'] - ($applications[$debt['key']] ?? 0))]);
            $receipts = Receipt::query()
                ->where('participant_id', $participantId)
                ->whereNull('archived_at')
                ->with(['applications' => function (HasMany $query): void {
                    $query->whereNull('superseded_at');
                }])
                ->orderBy('received_at')
                ->orderBy('id')
                ->get();

            foreach ($receipts as $receipt) {
                if ($receipt->is_manually_adjusted) {
                    continue;
                }

                $available = $receipt->amount_cents - (int) $receipt->applications
                    ->filter(fn (ReceiptApplication $application): bool => $application->superseded_at === null)
                    ->sum('amount_cents');
                foreach ($debts as $debt) {
                    if ($available <= 0) {
                        break;
                    }

                    $remaining = $remainingDebts[$debt['key']] ?? 0;
                    if ($remaining <= 0) {
                        continue;
                    }

                    $amount = min($available, $remaining);
                    $this->createApplication($receipt->id, $debt, $amount, 'automatic');
                    $available -= $amount;
                    $remainingDebts[$debt['key']] -= $amount;
                }
            }
        });
    }

    public function deleteReceipt(Receipt $receipt): void
    {
        DB::transaction(function () use ($receipt): void {
            $participantId = $receipt->participant_id;

            $receipt->delete();
            $this->reconcileParticipant($participantId);
        });
    }

    public function reconcileAll(): void
    {
        Receipt::query()->whereNull('archived_at')->pluck('participant_id')->unique()->each(fn (int $participantId) => $this->reconcileParticipant($participantId));
    }

    /** @param list<array{source_type: string, source_id: int, amount_cents: int}> $applications */
    public function replaceManualApplications(Receipt $receipt, array $applications, bool $billingOnly = true, ?CarbonInterface $billingMonth = null): void
    {
        $debts = ($billingOnly ? ($billingMonth === null ? $this->billableDebtItems() : $this->debtItemsForBillingMonth($billingMonth)) : $this->debtItems())->keyBy('key');
        $activeApplications = $receipt->applications()->get();
        $existingKeys = $activeApplications->map(fn (ReceiptApplication $application): string => $application->source_type.':'.$application->source_id);
        $debts = $debts->union($this->billableDebtItems()->filter(fn (array $debt): bool => $existingKeys->contains($debt['key']))->keyBy('key'));
        $total = 0;
        $keys = [];

        foreach ($applications as $application) {
            $key = $application['source_type'].':'.$application['source_id'];
            $debt = $debts->get($application['source_type'].':'.$application['source_id']);
            $alreadyApplied = ReceiptApplication::query()->where('source_type', $application['source_type'])->where('source_id', $application['source_id'])->where('receipt_id', '!=', $receipt->id)->whereNull('superseded_at')->sum('amount_cents');
            if (isset($keys[$key]) || ! $debt || $debt['participant_id'] !== $receipt->participant_id || $application['amount_cents'] <= 0 || $application['amount_cents'] > $debt['amount_cents'] - $alreadyApplied) {
                throw ValidationException::withMessages(['applications' => 'O recebimento só pode ser aplicado aos saldos da própria pessoa, dentro do valor devido.']);
            }

            $keys[$key] = true;
            $total += $application['amount_cents'];
        }

        $nonBillableApplied = (int) $activeApplications
            ->reject(fn (ReceiptApplication $application): bool => $debts->has($application->source_type.':'.$application->source_id))
            ->sum('amount_cents');
        $preservedApplicationIds = $activeApplications
            ->reject(fn (ReceiptApplication $application): bool => $debts->has($application->source_type.':'.$application->source_id))
            ->pluck('id')
            ->map(fn (int|string $id): int => (int) $id)
            ->all();

        if ($nonBillableApplied + $total > $receipt->amount_cents) {
            throw ValidationException::withMessages(['applications' => 'A soma das aplicações não pode superar o valor recebido.']);
        }

        $billableApplications = $activeApplications
            ->filter(fn (ReceiptApplication $application): bool => $debts->has($application->source_type.':'.$application->source_id));

        DB::transaction(function () use ($receipt, $applications, $debts, $billableApplications): void {
            $billableApplications->each(fn (ReceiptApplication $application): bool => $application->update(['superseded_at' => now()]));
            $receipt->update(['is_manually_adjusted' => true]);
            foreach ($applications as $application) {
                $this->createApplication($receipt->id, $debts->get($application['source_type'].':'.$application['source_id']), $application['amount_cents'], 'manual');
            }
        });

        $this->reconcileParticipant($receipt->participant_id, $preservedApplicationIds);
    }

    /** @return array{ownConsumptionCents: int, paidForOthersCents: int, owedToOthersCents: int} */
    public function summary(CarbonInterface $until, ?CarbonInterface $since = null): array
    {
        $selfId = $this->selfId();
        $rows = $this->expenseRows($until, $since);

        return $this->summaryFromRows($rows, $selfId);
    }

    /** @return array{ownConsumptionCents: int, paidForOthersCents: int, owedToOthersCents: int} */
    public function summaryForBillingMonth(CarbonInterface $month): array
    {
        $billingMonth = CarbonImmutable::instance($month);
        $selfId = $this->selfId();
        $rows = $this->expenseRowsForBillingMonth($billingMonth);
        $applications = $this->applicationsUntil(CarbonImmutable::today(), $rows->pluck('key')->flip());

        return [
            'ownConsumptionCents' => (int) $rows->filter(fn (array $row): bool => $row['participant_id'] === $selfId)->sum('amount_cents'),
            'paidForOthersCents' => $this->sumOutstanding($rows->filter(fn (array $row): bool => $row['payer_id'] === $selfId && $row['participant_id'] !== null && $row['participant_id'] !== $selfId), $applications),
            'owedToOthersCents' => $this->sumOutstanding($rows->filter(fn (array $row): bool => $row['payer_id'] !== null && $row['payer_id'] !== $selfId && $row['participant_id'] === $selfId), $applications),
        ];
    }

    /** @param Collection<int, ExpenseRow> $rows
     * @return array{ownConsumptionCents: int, paidForOthersCents: int, owedToOthersCents: int}
     */
    private function summaryFromRows(Collection $rows, int $selfId): array
    {
        return [
            'ownConsumptionCents' => (int) $rows->filter(fn (array $row): bool => $row['participant_id'] === $selfId)->sum('amount_cents'),
            'paidForOthersCents' => (int) $rows->filter(fn (array $row): bool => $row['payer_id'] === $selfId && $row['participant_id'] !== null && $row['participant_id'] !== $selfId)->sum('amount_cents'),
            'owedToOthersCents' => (int) $rows->filter(fn (array $row): bool => $row['payer_id'] !== null && $row['payer_id'] !== $selfId && $row['participant_id'] === $selfId)->sum('amount_cents'),
        ];
    }

    /** @return list<ParticipantBalance> */
    public function participantBalances(CarbonInterface $until, ?CarbonInterface $since = null): array
    {
        $selfId = $this->selfId();
        $rows = $this->expenseRows($until, $since);

        return $this->participantBalancesFromRows($rows, $until, $since, $selfId, $this->debtItems()->pluck('key')->flip());
    }

    /** @return list<ParticipantBalance> */
    public function participantBalancesForBillingMonth(CarbonInterface $month): array
    {
        $billingMonth = CarbonImmutable::instance($month);
        $selfId = $this->selfId();
        $rows = $this->expenseRowsForBillingMonth($billingMonth);

        return $this->participantBalancesFromRows(
            $rows,
            CarbonImmutable::today(),
            null,
            $selfId,
            $rows->pluck('key')->flip(),
        );
    }

    public function settleInvoiceForParticipant(int $participantId, CarbonInterface $month): Receipt
    {
        return DB::transaction(function () use ($participantId, $month): Receipt {
            $debts = $this->debtItemsForBillingMonth($month)
                ->filter(fn (array $debt): bool => $debt['participant_id'] === $participantId)
                ->values();
            $applications = $this->applicationsUntil(CarbonImmutable::now(), $debts->pluck('key')->flip());
            $outstandingDebts = $debts
                ->map(fn (array $debt): array => $this->itemWithOutstanding($debt, $applications))
                ->filter(fn (array $debt): bool => $debt['outstanding_cents'] > 0)
                ->values();
            $amountCents = (int) $outstandingDebts->sum('outstanding_cents');

            if ($amountCents <= 0) {
                throw ValidationException::withMessages(['settlement' => 'Esta pessoa não tem valores pendentes nesta fatura.']);
            }

            $receipt = Receipt::create([
                'participant_id' => $participantId,
                'received_at' => CarbonImmutable::now()->toDateString(),
                'amount_cents' => $amountCents,
                'note' => 'Quitação integral da fatura '.$month->format('m/Y'),
                'is_manually_adjusted' => true,
            ]);

            foreach ($outstandingDebts as $debt) {
                $this->createApplication($receipt->id, $debt, $debt['outstanding_cents'], 'manual');
            }

            return $receipt;
        });
    }

    /** @param Collection<int, ExpenseRow> $rows
     * @return list<ParticipantBalance>
     */
    private function participantBalancesFromRows(Collection $rows, CarbonInterface $until, ?CarbonInterface $since, int $selfId, Collection $debtKeys): array
    {
        $applications = $this->applicationsUntil($until, $debtKeys);
        $receiptBalances = $this->receiptBalancesUntil($until);
        $receiptMovements = $this->receiptMovements($until, $since);

        return Participant::query()->where('id', '!=', $selfId)->orderBy('name')->get()->map(function (Participant $participant) use ($rows, $applications, $receiptBalances, $receiptMovements, $selfId): array {
            $receivableItems = $rows->filter(fn (array $row): bool => $row['payer_id'] === $selfId && $row['participant_id'] === $participant->id)->map(fn (array $row): array => $this->itemWithOutstanding($row, $applications))->values();
            $payableItems = $rows->filter(fn (array $row): bool => $row['payer_id'] === $participant->id && $row['participant_id'] === $selfId)->map(fn (array $row): array => $this->itemWithOutstanding($row, $applications))->values();
            $receivable = (int) $receivableItems->sum('outstanding_cents');
            $payable = (int) $payableItems->sum('outstanding_cents');
            $receiptBalance = $receiptBalances->get($participant->id);
            $credit = max(0, (int) ($receiptBalance?->received_amount_cents ?? 0) - (int) ($receiptBalance?->applied_amount_cents ?? 0));

            return [
                'id' => $participant->id,
                'name' => $participant->name,
                'receivableCents' => $receivable,
                'payableCents' => $payable,
                'netCents' => $receivable - $payable,
                'creditCents' => $credit,
                'receivableItems' => $receivableItems->all(),
                'payableItems' => $payableItems->all(),
                'hasMovement' => $receivableItems->isNotEmpty() || $payableItems->isNotEmpty() || (int) ($receiptMovements->get($participant->id) ?? 0) > 0,
            ];
        })->values()->all();
    }

    /** @return list<ReceiptRow> */
    public function receipts(CarbonInterface $until, ?Collection $applicationKeys = null): array
    {
        $query = Receipt::query()->whereNull('archived_at')->whereDate('received_at', '<=', $until);

        if ($applicationKeys !== null) {
            $query->whereHas('applications', function (Builder $query) use ($applicationKeys): void {
                $query->whereNull('superseded_at');
                $this->whereApplicationKeys($query, $applicationKeys);
            });
        }

        return $query->with(['participant:id,name', 'applications' => function (HasMany $query): void {
            $query->whereNull('superseded_at');
        }])->orderByDesc('received_at')->orderByDesc('id')->get()->map(function (Receipt $receipt) use ($applicationKeys): array {
            $totalAppliedCents = (int) $receipt->applications->sum('amount_cents');
            $appliedCents = $applicationKeys === null
                ? $totalAppliedCents
                : (int) $receipt->applications
                    ->filter(fn (ReceiptApplication $application): bool => $applicationKeys->has($application->source_type.':'.$application->source_id))
                    ->sum('amount_cents');

            return [
                'id' => $receipt->id,
                'participantId' => $receipt->participant_id,
                'participant' => $receipt->participant?->name,
                'receivedAt' => $receipt->received_at->toDateString(),
                'amountCents' => $receipt->amount_cents,
                'appliedCents' => $appliedCents,
                'otherAppliedCents' => max(0, $totalAppliedCents - $appliedCents),
                'creditCents' => max(0, $receipt->amount_cents - $totalAppliedCents),
                'note' => $receipt->note,
                'manual' => $receipt->is_manually_adjusted,
            ];
        })->all();
    }

    /** @return list<ReceiptRow> */
    public function receiptsForBillingMonth(CarbonInterface $month): array
    {
        $applicationKeys = $this->debtItemsForBillingMonth($month)->pluck('key')->flip();

        return $this->receipts(CarbonImmutable::today(), $applicationKeys);
    }

    /**
     * Return the complete historical debt queue for receipt reconciliation.
     *
     * This query must not be bounded to a billing month: oldest-debt
     * reconciliation needs earlier calendar periods before it can reach a
     * later debt, and truncating the queue would apply receipts incorrectly.
     * Invoice-oriented callers use billableDebtItems() instead.
     *
     * @return Collection<int, ExpenseRow>
     */
    public function debtItems(): Collection
    {
        $selfId = $this->selfId();

        return $this->expenseRows()
            ->filter(fn (array $row): bool => $row['payer_id'] === $selfId && $row['participant_id'] !== null && $row['participant_id'] !== $selfId)
            ->sortBy([['purchased_at', 'asc'], ['source_id', 'asc']])
            ->values();
    }

    /**
     * Return only debt rows that belong to the invoice-oriented balances flow.
     *
     * The general debt queue intentionally remains unbounded and includes every
     * payment method: automatic receipt reconciliation must see the complete
     * historical queue to preserve oldest-debt application order.
     */
    public function billableDebtItems(): Collection
    {
        return $this->debtItems()->filter(fn (array $debt): bool => $this->isBillableDebt($debt))->values();
    }

    /** @return Collection<int, ExpenseRow> */
    public function debtItemsForBillingMonth(CarbonInterface $month): Collection
    {
        $selfId = $this->selfId();

        return $this->expenseRowsForBillingMonth($month)
            ->filter(fn (array $row): bool => $this->isBillableDebt($row) && $row['payer_id'] === $selfId && $row['participant_id'] !== null && $row['participant_id'] !== $selfId)
            ->sortBy([['purchased_at', 'asc'], ['source_id', 'asc']])
            ->values();
    }

    /** @return Collection<int, ExpenseRow> */
    public function debtItemsForCalendarMonth(CarbonInterface $month): Collection
    {
        $calendarMonth = CarbonImmutable::instance($month);
        $start = $calendarMonth->startOfMonth()->toDateString();
        $until = $calendarMonth->endOfMonth()->toDateString();

        return $this->debtItems()
            ->filter(fn (array $row): bool => $row['purchased_at'] >= $start && $row['purchased_at'] <= $until)
            ->values();
    }

    /** @return Collection<int, ExpenseRow> */
    private function expenseRows(?CarbonInterface $until = null, ?CarbonInterface $since = null, ?string $invoiceMonth = null): Collection
    {
        $selfId = $this->selfId();
        $rows = collect();
        $dueDateFrom = $invoiceMonth === null ? null : CarbonImmutable::parse($invoiceMonth.'-01')->startOfMonth();
        $dueDateUntil = $dueDateFrom?->endOfMonth();
        $purchases = $this->applyExpenseDateBounds(Purchase::query()->active()->whereNotNull('payment_method_id'), $until, $since, $dueDateFrom, $dueDateUntil)
            ->with(['paymentMethod:id,type,closing_day', 'paymentMethod.invoiceSettings:id,payment_method_id,closing_day,due_day,effective_from,retired_at', 'allocations'])
            ->get();
        foreach ($purchases as $purchase) {
            if ($invoiceMonth !== null && ! $this->belongsToInvoice($purchase, $invoiceMonth)) {
                continue;
            }

            if ($purchase->allocations->isEmpty()) {
                $rows->push($this->row('purchase', $purchase->id, $purchase->purchased_at, $purchase->amount_cents, $purchase->payer_id ?? $selfId, $purchase->participant_id ?? $selfId, $purchase->description, $purchase->paymentMethod?->type, $this->dueDate($purchase)));

                continue;
            }
            foreach ($purchase->allocations as $allocation) {
                $rows->push($this->row('purchase_allocation', $allocation->id, $purchase->purchased_at, $allocation->amount_cents, $purchase->payer_id ?? $selfId, $allocation->participant_id ?? $selfId, $purchase->description, $purchase->paymentMethod?->type, $this->dueDate($purchase)));
            }
        }
        foreach ($this->applyExpenseDateBounds(InstallmentOccurrence::query()->whereNull('archived_at')->whereNotNull('payment_method_id'), $until, $since, $dueDateFrom, $dueDateUntil)
            ->with(['paymentMethod:id,type,closing_day', 'paymentMethod.invoiceSettings:id,payment_method_id,closing_day,due_day,effective_from,retired_at', 'allocations'])
            ->get() as $occurrence) {
            if ($invoiceMonth !== null && ! $this->belongsToInvoice($occurrence, $invoiceMonth)) {
                continue;
            }

            if ($occurrence->allocations->isEmpty()) {
                $rows->push($this->row('installment_occurrence', $occurrence->id, $occurrence->purchased_at, $occurrence->amount_cents, $occurrence->payer_id ?? $selfId, $occurrence->participant_id ?? $selfId, $occurrence->description, $occurrence->paymentMethod?->type, $this->dueDate($occurrence)));

                continue;
            }

            foreach ($occurrence->allocations as $allocation) {
                $rows->push($this->row('installment_allocation', $allocation->id, $occurrence->purchased_at, $allocation->amount_cents, $occurrence->payer_id ?? $selfId, $allocation->participant_id ?? $occurrence->participant_id ?? $selfId, $occurrence->description, $occurrence->paymentMethod?->type, $this->dueDate($occurrence)));
            }
        }
        foreach ($this->applyExpenseDateBounds(RecurrenceOccurrence::query()->whereNull('archived_at')->whereNotNull('payment_method_id'), $until, $since, $dueDateFrom, $dueDateUntil)
            ->with(['paymentMethod:id,type,closing_day', 'paymentMethod.invoiceSettings:id,payment_method_id,closing_day,due_day,effective_from,retired_at'])
            ->get() as $occurrence) {
            if ($invoiceMonth !== null && ! $this->belongsToInvoice($occurrence, $invoiceMonth)) {
                continue;
            }

            $rows->push($this->row('recurrence_occurrence', $occurrence->id, $occurrence->purchased_at, $occurrence->amount_cents, $occurrence->payer_id ?? $selfId, $occurrence->participant_id ?? $selfId, $occurrence->description, $occurrence->paymentMethod?->type, $this->dueDate($occurrence)));
        }

        return $rows;
    }

    /** @return Collection<int, ExpenseRow> */
    private function expenseRowsForBillingMonth(CarbonInterface $month): Collection
    {
        $billingMonth = CarbonImmutable::instance($month);
        $this->recurrenceService->ensureOccurrencesForRange(
            $billingMonth->subMonthsNoOverflow(2)->startOfMonth(),
            $billingMonth->addMonthsNoOverflow(2)->endOfMonth(),
        );

        $sourceFrom = $billingMonth->subMonthsNoOverflow(2)->startOfMonth();
        $sourceUntil = $billingMonth->addMonthsNoOverflow(2)->endOfMonth();

        return $this->expenseRows($sourceUntil, $sourceFrom, $billingMonth->format('Y-m'));
    }

    private function applyExpenseDateBounds(Builder $query, ?CarbonInterface $until, ?CarbonInterface $since, ?CarbonInterface $dueDateFrom, ?CarbonInterface $dueDateUntil): Builder
    {
        if ($since === null && $until === null && $dueDateFrom === null) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($until, $since, $dueDateFrom, $dueDateUntil): void {
            $query->where(function (Builder $query) use ($until, $since): void {
                $query->when($since !== null, fn (Builder $query): Builder => $query->whereDate('purchased_at', '>=', $since))
                    ->when($until !== null, fn (Builder $query): Builder => $query->whereDate('purchased_at', '<=', $until));
            });

            if ($dueDateFrom !== null && $dueDateUntil !== null) {
                $query->orWhereBetween('due_date', [$dueDateFrom->toDateString(), $dueDateUntil->toDateString()]);
            }
        });
    }

    private function belongsToInvoice(Purchase|InstallmentOccurrence|RecurrenceOccurrence $item, string $selectedMonth): bool
    {
        return $this->billingPeriod->date($item->paymentMethod, $item->purchased_at, $item->due_date)?->format('Y-m') === $selectedMonth;
    }

    /** @return Collection<string, int> */
    private function applicationsUntil(CarbonInterface $until, ?Collection $debtKeys = null): Collection
    {
        $query = ReceiptApplication::query()
            ->whereNull('superseded_at')
            ->whereHas('receipt', fn (Builder $query): Builder => $query->whereNull('archived_at')->whereDate('received_at', '<=', $until));

        if ($debtKeys !== null) {
            $this->whereApplicationKeys($query, $debtKeys);
        }

        return $query->get()->groupBy(fn (ReceiptApplication $application): string => $application->source_type.':'.$application->source_id)->map(fn (Collection $rows): int => (int) $rows->sum('amount_cents'));
    }

    /** @return Collection<int, object> */
    private function receiptBalancesUntil(CarbonInterface $until): Collection
    {
        $applicationTotals = ReceiptApplication::query()
            ->whereNull('superseded_at')
            ->select('receipt_id')
            ->selectRaw('SUM(amount_cents) as applied_amount_cents')
            ->groupBy('receipt_id');

        return Receipt::query()
            ->leftJoinSub($applicationTotals, 'receipt_application_totals', fn (JoinClause $join): JoinClause => $join->on('receipts.id', '=', 'receipt_application_totals.receipt_id'))
            ->whereNull('receipts.archived_at')
            ->whereDate('receipts.received_at', '<=', $until)
            ->select('receipts.participant_id')
            ->selectRaw('SUM(receipts.amount_cents) as received_amount_cents')
            ->selectRaw('COALESCE(SUM(receipt_application_totals.applied_amount_cents), 0) as applied_amount_cents')
            ->selectRaw('COUNT(receipts.id) as receipt_count')
            ->groupBy('receipts.participant_id')
            ->get()
            ->keyBy('participant_id');
    }

    private function whereApplicationKeys(Builder $query, Collection $debtKeys): void
    {
        if ($debtKeys->isEmpty()) {
            $query->whereKey(0);

            return;
        }

        $keysBySourceType = $debtKeys->keys()->groupBy(fn (string $key): string => explode(':', $key, 2)[0]);
        $query->where(function (Builder $query) use ($keysBySourceType): void {
            foreach ($keysBySourceType as $sourceType => $keys) {
                $sourceIds = $keys->map(fn (string $key): int => (int) explode(':', $key, 2)[1])->values();
                $query->orWhere(fn (Builder $query): Builder => $query->where('source_type', $sourceType)->whereIn('source_id', $sourceIds));
            }
        });
    }

    /** @return Collection<int, int> */
    private function receiptMovements(CarbonInterface $until, ?CarbonInterface $since): Collection
    {
        return Receipt::query()
            ->whereNull('archived_at')
            ->whereDate('received_at', '<=', $until)
            ->when($since, fn (Builder $query, CarbonInterface $start): Builder => $query->whereDate('received_at', '>=', $start))
            ->select('participant_id')
            ->selectRaw('COUNT(id) as receipt_count')
            ->groupBy('participant_id')
            ->get()
            ->pluck('receipt_count', 'participant_id');
    }

    /** @param ExpenseRow $row @return OutstandingExpenseRow */
    private function itemWithOutstanding(array $row, Collection $applications): array
    {
        return [...$row, 'applied_cents' => $applications[$row['key']] ?? 0, 'outstanding_cents' => max(0, $row['amount_cents'] - ($applications[$row['key']] ?? 0))];
    }

    /** @param Collection<int, ExpenseRow> $rows */
    private function sumOutstanding(Collection $rows, Collection $applications): int
    {
        return (int) $rows->sum(fn (array $row): int => max(0, $row['amount_cents'] - ($applications[$row['key']] ?? 0)));
    }

    /** @return ExpenseRow */
    private function row(string $sourceType, int $sourceId, CarbonInterface $date, int $amountCents, int $payerId, ?int $participantId, string $description, ?string $paymentMethodType, ?CarbonInterface $dueDate): array
    {
        return ['key' => $sourceType.':'.$sourceId, 'source_type' => $sourceType, 'source_id' => $sourceId, 'purchased_at' => $date->toDateString(), 'due_date' => $dueDate?->toDateString(), 'amount_cents' => $amountCents, 'payer_id' => $payerId, 'participant_id' => $participantId, 'description' => $description, 'payment_method_type' => $paymentMethodType];
    }

    private function isBillableDebt(array $row): bool
    {
        return $row['payment_method_type'] !== null;
    }

    private function dueDate(Purchase|InstallmentOccurrence|RecurrenceOccurrence $item): ?CarbonInterface
    {
        if ($item->paymentMethod?->type === PaymentMethod::TYPE_LOAN) {
            return $item->due_date;
        }

        if ($item->paymentMethod?->type !== PaymentMethod::TYPE_CREDIT) {
            return null;
        }

        $details = $this->invoiceSettings->detailsFor($item->paymentMethod, $item->purchased_at);

        return $details === null ? null : ($details['dueDate'] ?? $details['closingDate']);
    }

    /** @param ExpenseRow $debt */
    private function createApplication(int $receiptId, array $debt, int $amountCents, string $source): void
    {
        ReceiptApplication::create(['receipt_id' => $receiptId, 'source_type' => $debt['source_type'], 'source_id' => $debt['source_id'], 'purchase_allocation_id' => $debt['source_type'] === 'purchase_allocation' ? $debt['source_id'] : null, 'amount_cents' => $amountCents, 'source' => $source]);
    }

    private function selfId(): int
    {
        return (int) Participant::query()->where('is_default', true)->value('id');
    }
}
