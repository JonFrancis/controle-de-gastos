<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTripExpenseRequest;
use App\Http\Requests\StoreTripRequest;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TripsController extends Controller
{
    public function index(Request $request): Response
    {
        $trips = Trip::query()
            ->with(['expenses' => fn ($query) => $query->orderByDesc('id')])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Trip $trip): array => [
                'id' => $trip->id,
                'name' => $trip->name,
                'totalSpentCents' => (int) $trip->expenses->sum('amount_cents'),
                'userShareCents' => (int) $trip->expenses->sum('user_share_cents'),
                'expenses' => $trip->expenses->map(fn (TripExpense $expense): array => [
                    'id' => $expense->id,
                    'description' => $expense->description,
                    'amountCents' => $expense->amount_cents,
                    'isEqualSplit' => $expense->is_equal_split,
                    'userShareCents' => $expense->user_share_cents,
                ])->values()->all(),
            ])
            ->values();

        $recipient = User::query()
            ->where('mobile_role', User::MOBILE_ROLE_PARTICIPANT)
            ->with('participant')
            ->first()?->participant?->name;
        $account = $request->user();
        $viewerIsOwner = ! ($account instanceof User) || $account->isMobileOwner();
        $isMobile = $request->routeIs('mobile.trips.*');

        return Inertia::render($isMobile ? 'Mobile/Trips' : 'Trips', [
            'trips' => $trips->all(),
            'totalSpentCents' => (int) $trips->sum('totalSpentCents'),
            'totalUserShareCents' => (int) $trips->sum('userShareCents'),
            'viewerIsOwner' => $viewerIsOwner,
            'recipientName' => $recipient ?? 'sua irmã',
            'endpoint' => $isMobile ? '/mobile/viagens' : '/trips',
        ]);
    }

    public function store(StoreTripRequest $request): RedirectResponse
    {
        Trip::query()->create($request->validated());

        return to_route($this->indexRoute($request))->with('success', 'Viagem criada.');
    }

    public function storeExpense(StoreTripExpenseRequest $request, Trip $trip): RedirectResponse
    {
        $data = $request->validated();
        $amountCents = $this->toCents($data['amount']);
        $isEqualSplit = $request->boolean('is_equal_split');
        $userShareCents = $isEqualSplit
            ? intdiv($amountCents + 1, 2)
            : $this->toCents($data['user_share']);

        $trip->expenses()->create([
            'description' => $data['description'],
            'amount_cents' => $amountCents,
            'is_equal_split' => $isEqualSplit,
            'user_share_cents' => $userShareCents,
        ]);

        return to_route($this->indexRoute($request))->with('success', 'Gasto adicionado à viagem.');
    }

    public function destroy(Request $request, Trip $trip): RedirectResponse
    {
        $trip->delete();

        return to_route($this->indexRoute($request))->with('success', 'Viagem excluída.');
    }

    public function destroyExpense(Request $request, Trip $trip, TripExpense $expense): RedirectResponse
    {
        $expense->delete();

        return to_route($this->indexRoute($request))->with('success', 'Gasto removido da viagem.');
    }

    private function indexRoute(Request $request): string
    {
        return $request->routeIs('mobile.trips.*') ? 'mobile.trips.index' : 'trips.index';
    }

    private function toCents(string|int|float $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
