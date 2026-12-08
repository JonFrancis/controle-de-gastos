<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePurchaseRequest;
use App\Http\Requests\UpdatePurchaseRequest;
use App\Models\AuditLog;
use App\Models\CardInvoicePayment;
use App\Models\Category;
use App\Models\InstallmentOccurrence;
use App\Models\Participant;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\RecurrenceOccurrence;
use App\Services\AuditService;
use App\Services\BalanceService;
use App\Services\PaymentMethodInvoiceSettingService;
use App\Services\PurchaseListingService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends Controller
{
    public function index(Request $request, PurchaseListingService $purchaseListingService, PaymentMethodInvoiceSettingService $invoiceSettings): Response
    {
        $selectedMonth = $this->validMonth($request->query('month'));
        $view = $request->query('view') === 'calendar' ? 'calendar' : 'invoice';
        $selfId = Participant::query()->where('is_default', true)->value('id');
        $paymentMethodId = $request->integer('payment_method_id') ?: null;
        $paymentMethod = $view === 'invoice' && $paymentMethodId !== null
            ? PaymentMethod::query()->with(['latestInvoiceSetting', 'invoiceSettings'])->find($paymentMethodId)
            : null;
        $validatedClosingDate = $this->validClosingDate($request->query('closing_date'));
        $requestedClosingDate = $validatedClosingDate?->toDateString();
        $closingDay = $paymentMethod?->latestInvoiceSetting?->closing_day ?? $paymentMethod?->closing_day;

        if ($paymentMethod !== null && $validatedClosingDate !== null) {
            $closingDay = $invoiceSettings->forDate($paymentMethod, $validatedClosingDate)?->closing_day ?? $closingDay;
        }

        $purchaseListing = $purchaseListingService->forMonth(
            $selectedMonth,
            $view,
            $selfId,
            $paymentMethodId,
            $requestedClosingDate,
            $closingDay,
        );
        $closingDate = $purchaseListing['resolvedClosingDate'];
        $month = $purchaseListing['month'];
        $purchases = $purchaseListing['purchases'];
        $occurrences = $purchaseListing['occurrences'];
        $invoiceGroups = $purchaseListing['invoiceGroups'];
        $creditInvoiceGroups = $invoiceGroups->filter(fn (array $group): bool => $group['paymentMethodType'] === PaymentMethod::TYPE_CREDIT);
        $paymentStatuses = CardInvoicePayment::query()
            ->whereIn('payment_method_id', $creditInvoiceGroups->pluck('paymentMethodId')->unique())
            ->get(['payment_method_id', 'closing_date', 'paid_at'])
            ->filter(fn (CardInvoicePayment $payment): bool => $creditInvoiceGroups->contains(fn (array $group): bool => $group['paymentMethodId'] === $payment->payment_method_id && $group['closingDate'] === $payment->closing_date->toDateString()))
            ->keyBy(fn (CardInvoicePayment $payment): string => $payment->payment_method_id.'-'.$payment->closing_date->toDateString());
        $invoiceGroups = $invoiceGroups->map(fn (array $group): array => [
            ...$group,
            'isPaid' => $group['paymentMethodType'] === PaymentMethod::TYPE_CREDIT
                ? $paymentStatuses->get($group['paymentMethodId'].'-'.$group['closingDate'])?->paid_at !== null
                : null,
        ]);

        return Inertia::render('Purchases/Index', [
            'monthLabel' => $view === 'invoice'
                ? 'Faturas com vencimento em '.ucfirst($month->locale('pt_BR')->translatedFormat('F \d\e Y'))
                : 'Movimentação de '.ucfirst($month->locale('pt_BR')->translatedFormat('F \d\e Y')),
            'selectedMonth' => $selectedMonth,
            'view' => $view,
            'invoiceContext' => $view === 'invoice' ? [
                'paymentMethodId' => $paymentMethodId,
                'closingDate' => $closingDate,
                'closingDay' => $closingDay,
            ] : null,
            'monthTotalCents' => (int) ($view === 'invoice' ? $invoiceGroups->sum('totalCents') : $purchases->sum('amount_cents') + $occurrences->sum('amount_cents')),
            'purchases' => $view === 'calendar' ? $purchases->map(fn (Purchase $purchase): array => $purchaseListingService->purchaseData($purchase, $selfId))->values() : [],
            'occurrences' => $view === 'calendar' ? $occurrences->map(fn ($occurrence): array => $purchaseListingService->occurrenceData($occurrence, $selfId))->values() : [],
            'invoiceGroups' => $invoiceGroups,
            'dueAlerts' => $view === 'invoice' ? $this->dueAlerts($invoiceGroups, $occurrences, $paymentMethodId) : collect(),
            'flash' => ['success' => session('success')],
            'navigationBases' => [
                'overview' => route('dashboard', [], false),
                'purchases' => route('purchases.index', [], false),
                'create' => route('purchases.create', [], false),
                'installments' => route('installments.index', [], false),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Purchases/TypeSelector');
    }

    public function createSimple(): Response
    {
        return Inertia::render('Purchases/Form', ['purchase' => null, ...$this->catalogs()]);
    }

    public function store(StorePurchaseRequest $request, AuditService $audit): RedirectResponse
    {
        $purchase = Purchase::create($this->data($request->validated(), true));
        $audit->record('create', $purchase, newValues: $purchase->getAttributes());

        return to_route('purchases.allocations.edit', $purchase);
    }

    public function edit(Purchase $purchase): Response
    {
        return Inertia::render('Purchases/Form', [
            'purchase' => $purchase->load(['payer:id,name', 'participant:id,name', 'paymentMethod:id,name', 'category:id,name']),
            ...$this->catalogs(),
        ]);
    }

    public function update(UpdatePurchaseRequest $request, Purchase $purchase, BalanceService $balanceService, AuditService $audit): RedirectResponse
    {
        $this->updateAndAudit($purchase, $this->data($request->validated()), 'update', $audit);
        $balanceService->reconcileAll();

        return to_route('dashboard');
    }

    public function archive(Purchase $purchase, AuditService $audit): RedirectResponse
    {
        $this->updateAndAudit($purchase, ['archived_at' => now()], 'archive', $audit);

        return to_route('dashboard')->with('success', 'Compra arquivada com sucesso.');
    }

    public function destroy(Purchase $purchase, AuditService $audit): RedirectResponse
    {
        $oldValues = $purchase->getAttributes();
        $purchase->delete();
        $audit->record(AuditLog::ACTION_DELETE, $purchase, oldValues: $oldValues);

        return to_route('dashboard')->with('success', 'Compra excluída com sucesso.');
    }

    public function restore(Purchase $purchase, AuditService $audit): RedirectResponse
    {
        $this->updateAndAudit($purchase, ['archived_at' => null], 'restore', $audit);

        return to_route('dashboard');
    }

    private function data(array $data, bool $creating = false): array
    {
        $data['amount_cents'] = (int) round(((float) $data['amount']) * 100);
        $data['due_date'] = PaymentMethod::query()->whereKey($data['payment_method_id'])->value('type') === PaymentMethod::TYPE_LOAN
            ? ($data['due_date'] ?? null)
            : null;
        unset($data['amount']);

        if ($creating) {
            $data['participant_id'] = null;
            $data['category_id'] = null;
        } else {
            unset($data['participant_id'], $data['category_id']);
        }

        return $data;
    }

    /** @param array<string, mixed> $changes */
    private function updateAndAudit(Purchase $purchase, array $changes, string $action, AuditService $audit): void
    {
        $oldValues = $purchase->getAttributes();
        $purchase->update($changes);
        $audit->record($action, $purchase, $oldValues, $purchase->fresh()->getAttributes());
    }

    /** @return array{participants: Collection<int, Participant>, categories: Collection<int, Category>, paymentMethods: Collection<int, PaymentMethod>} */
    private function catalogs(): array
    {
        return [
            'participants' => Participant::query()->where('active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'is_default']),
            'categories' => Category::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'paymentMethods' => PaymentMethod::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'type']),
        ];
    }

    private function validMonth(mixed $value): string
    {
        $candidate = (string) $value;

        if (! preg_match('/^\d{4}-\d{2}$/', $candidate)) {
            return now()->format('Y-m');
        }

        try {
            $month = Carbon::createFromFormat('!Y-m', $candidate);
        } catch (\Throwable) {
            return now()->format('Y-m');
        }

        return $month->format('Y-m') === $candidate ? $candidate : now()->format('Y-m');
    }

    private function validClosingDate(mixed $value): ?CarbonImmutable
    {
        $candidate = (string) $value;

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $candidate);
        } catch (\Throwable) {
            return null;
        }

        return $date !== false && $date->format('Y-m-d') === $candidate ? $date : null;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $invoiceGroups
     * @param  Collection<int, InstallmentOccurrence|RecurrenceOccurrence>  $occurrences
     * @return Collection<int, array{type: 'card_invoice'|'loan_installment', paymentMethod: string, dueDate: string, amountCents: int, daysUntilDue: int, severity: 'urgent'|'upcoming', paymentMethodId?: int, closingDate?: string, periodStart?: string, periodEnd?: string, occurrenceId?: int, description?: string, installmentNumber?: int, installmentCount?: int}>
     */
    private function dueAlerts(Collection $invoiceGroups, Collection $occurrences, ?int $paymentMethodId): Collection
    {
        $timezoneName = config('app.timezone');
        $timezone = new DateTimeZone($timezoneName);
        $today = new DateTimeImmutable(now($timezoneName)->toDateString(), $timezone);

        $cardAlerts = $invoiceGroups
            ->filter(fn (array $group): bool => $group['paymentMethodType'] === PaymentMethod::TYPE_CREDIT && $group['isPaid'] === false && $group['dueDate'] !== null)
            ->map(function (array $group) use ($today, $timezone): array {
                $dueDateStatus = $this->dueDateStatus($group['dueDate'], $today, $timezone);

                return [
                    'type' => 'card_invoice',
                    'paymentMethodId' => $group['paymentMethodId'],
                    'paymentMethod' => $group['paymentMethod'],
                    'closingDate' => $group['closingDate'],
                    'periodStart' => $group['periodStart'],
                    'periodEnd' => $group['periodEnd'],
                    'dueDate' => $group['dueDate'],
                    'amountCents' => $group['totalCents'],
                    ...$dueDateStatus,
                ];
            });

        $loanAlerts = $occurrences
            ->filter(fn (InstallmentOccurrence|RecurrenceOccurrence $occurrence): bool => $occurrence instanceof InstallmentOccurrence
                && ($paymentMethodId === null || (int) $occurrence->payment_method_id === $paymentMethodId)
                && $occurrence->paymentMethod?->type === PaymentMethod::TYPE_LOAN
                && $occurrence->due_date !== null
                && $occurrence->paid_to_bank_at === null)
            ->map(function (InstallmentOccurrence $occurrence) use ($today, $timezone): array {
                $dueDate = $occurrence->due_date->toDateString();
                $dueDateStatus = $this->dueDateStatus($dueDate, $today, $timezone);

                return [
                    'type' => 'loan_installment',
                    'occurrenceId' => $occurrence->id,
                    'paymentMethod' => $occurrence->paymentMethod->name,
                    'description' => $occurrence->description,
                    'installmentNumber' => $occurrence->installment_number,
                    'installmentCount' => $occurrence->installment->installment_count,
                    'dueDate' => $dueDate,
                    'amountCents' => $occurrence->amount_cents,
                    ...$dueDateStatus,
                ];
            });

        return $cardAlerts
            ->concat($loanAlerts)
            ->sortBy(fn (array $alert): string => $alert['dueDate'].'-'.$alert['type'].'-'.$alert['paymentMethod'])
            ->values();
    }

    /**
     * @return array{daysUntilDue: int, severity: 'urgent'|'upcoming'}
     */
    private function dueDateStatus(string $dueDate, DateTimeImmutable $today, DateTimeZone $timezone): array
    {
        $daysUntilDue = (int) $today->diff(new DateTimeImmutable($dueDate, $timezone))->format('%r%a');

        return [
            'daysUntilDue' => $daysUntilDue,
            'severity' => $daysUntilDue < 5 ? 'urgent' : 'upcoming',
        ];
    }
}
