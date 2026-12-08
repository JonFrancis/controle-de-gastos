import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

type TripExpense = {
    id: number;
    description: string;
    amountCents: number;
    isEqualSplit: boolean;
    userShareCents: number;
};

type Trip = {
    id: number;
    name: string;
    totalSpentCents: number;
    userShareCents: number;
    expenses: TripExpense[];
};

export type TripManagerProps = {
    trips: Trip[];
    totalSpentCents: number;
    totalUserShareCents: number;
    viewerIsOwner: boolean;
    recipientName: string;
    endpoint: string;
    presentation?: 'expanded' | 'selectable';
    onTripSelectionChange?: (isSelected: boolean) => void;
};

const moneyFormatter = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const inputClass = 'w-full rounded-xl border border-[#594c43]/15 bg-white px-3 py-2.5 text-sm text-[#302b24] outline-none placeholder:text-[#a89d8e] focus:border-[#4F844D]';

export default function TripManager(props: TripManagerProps) {
    if (props.presentation === 'selectable') {
        return <SelectableTripManager {...props} />;
    }

    const { trips, totalSpentCents, totalUserShareCents, viewerIsOwner, recipientName, endpoint } = props;
    const shareLabel = viewerIsOwner ? 'Sua parte' : 'A receber';

    return <div className="space-y-5">
        <section aria-label="Resumo das viagens" className="grid gap-3 sm:grid-cols-2">
            <div className="rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] p-5 shadow-sm">
                <p className="text-sm text-[#766b5d]">Total gasto nas viagens</p>
                <p className="mt-2 font-serif text-2xl font-semibold text-[#302b24]">{formatMoney(totalSpentCents)}</p>
            </div>
            <div className="rounded-3xl bg-[#24452b] p-5 text-white shadow-[0_12px_28px_rgba(36,69,43,0.16)]">
                <p className="text-sm text-white/70">{viewerIsOwner ? `Você deve à ${recipientName}` : 'Total a receber'}</p>
                <p className="mt-2 font-serif text-2xl font-semibold">{formatMoney(totalUserShareCents)}</p>
            </div>
        </section>

        <CreateTripForm endpoint={endpoint} />

        {trips.length === 0 ? <section className="rounded-3xl border border-dashed border-[#594c43]/20 bg-[#fffdf8] px-5 py-9 text-center">
            <p className="font-semibold text-[#302b24]">Nenhuma viagem ainda</p>
            <p className="mt-1 text-sm text-[#8b8072]">Crie uma viagem e adicione os gastos pagos no cartão dela.</p>
        </section> : <div className="space-y-4">
            {trips.map((trip) => <section key={trip.id} className="overflow-hidden rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] shadow-sm">
                <header className="flex items-start justify-between gap-3 border-b border-[#594c43]/10 px-4 py-4 sm:px-5">
                    <div className="min-w-0">
                        <h2 className="break-words text-lg font-bold text-[#302b24]">{trip.name}</h2>
                        <p className="mt-1 text-xs text-[#8b8072]">{formatMoney(trip.totalSpentCents)} gastos · {shareLabel.toLowerCase()} {formatMoney(trip.userShareCents)}</p>
                    </div>
                    <button type="button" onClick={() => deleteTrip(endpoint, trip)} className="shrink-0 rounded-xl px-2.5 py-2 text-xs font-semibold text-[#8b8072] hover:bg-[#f1ebdf] hover:text-[#594c43]" aria-label={`Excluir a viagem ${trip.name}`}>
                        Excluir viagem
                    </button>
                </header>

                {trip.expenses.length > 0 && <div className="divide-y divide-[#594c43]/[0.08]">
                    {trip.expenses.map((expense) => <article key={expense.id} className="flex items-start gap-3 px-4 py-3.5 sm:px-5">
                        <div className="min-w-0 flex-1">
                            <p className="break-words text-sm font-semibold text-[#302b24]">{expense.description}</p>
                            <p className="mt-1 text-xs text-[#8b8072]">{expense.isEqualSplit ? 'Dividido por igual' : 'Valor combinado'} · {shareLabel.toLowerCase()} {formatMoney(expense.userShareCents)}</p>
                        </div>
                        <div className="flex shrink-0 flex-col items-end gap-1">
                            <strong className="pt-0.5 text-sm text-[#594c43]">{formatMoney(expense.amountCents)}</strong>
                            <button type="button" onClick={() => deleteExpense(endpoint, trip, expense)} className="rounded-lg px-2 py-1 text-xs font-medium text-[#8b8072] hover:bg-[#f1ebdf]" aria-label={`Excluir o gasto ${expense.description}`}>
                                Remover
                            </button>
                        </div>
                    </article>)}
                </div>}

                <AddTripExpenseForm endpoint={endpoint} trip={trip} viewerIsOwner={viewerIsOwner} />
            </section>)}
        </div>}
    </div>;
}

function SelectableTripManager({ trips, viewerIsOwner, recipientName, endpoint, onTripSelectionChange }: TripManagerProps) {
    const [selectedTripId, setSelectedTripId] = useState<number | null>(null);
    const [isCreateFormOpen, setIsCreateFormOpen] = useState(false);
    const selectedTrip = trips.find((trip) => trip.id === selectedTripId);

    if (selectedTrip) {
        return <TripDetails
            endpoint={endpoint}
            trip={selectedTrip}
            viewerIsOwner={viewerIsOwner}
            recipientName={recipientName}
            onBack={() => {
                setSelectedTripId(null);
                onTripSelectionChange?.(false);
            }}
            onTripDeleted={() => {
                setSelectedTripId(null);
                onTripSelectionChange?.(false);
            }}
        />;
    }

    return <div className="space-y-4">
        <div>
            <button
                type="button"
                aria-expanded={isCreateFormOpen}
                onClick={() => setIsCreateFormOpen((isOpen) => !isOpen)}
                className="inline-flex items-center gap-2 rounded-xl bg-[#3BD936] px-4 py-2.5 text-sm font-bold text-[#17351e] transition hover:brightness-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F844D]"
            >
                <span aria-hidden="true" className="text-lg leading-none">{isCreateFormOpen ? '×' : '+'}</span>
                {isCreateFormOpen ? 'Cancelar' : 'Criar viagem'}
            </button>
        </div>

        {isCreateFormOpen && <CreateTripForm
            endpoint={endpoint}
            compact
            onCancel={() => setIsCreateFormOpen(false)}
            onCreated={() => setIsCreateFormOpen(false)}
        />}

        {trips.length === 0 ? <section className="rounded-2xl border border-dashed border-[#594c43]/20 bg-[#fffdf8] px-5 py-7 text-center">
            <p className="font-semibold text-[#302b24]">Nenhuma viagem ainda</p>
            <p className="mt-1 text-sm text-[#8b8072]">Crie uma viagem para começar a organizar os gastos.</p>
        </section> : <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            {trips.map((trip) => <button
                key={trip.id}
                type="button"
                onClick={() => {
                    setSelectedTripId(trip.id);
                    onTripSelectionChange?.(true);
                }}
                aria-label={`Abrir detalhes da viagem ${trip.name}`}
                className="group flex min-h-20 items-center justify-between gap-3 rounded-2xl border border-[#594c43]/10 bg-[#fffdf8] p-3.5 text-left shadow-sm transition hover:-translate-y-0.5 hover:border-[#4F844D]/35 hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F844D]"
            >
                <span className="min-w-0">
                    <span className="block truncate text-sm font-bold text-[#302b24]">{trip.name}</span>
                    <span className="mt-1 block text-xs text-[#8b8072]">{trip.expenses.length === 1 ? '1 gasto' : `${trip.expenses.length} gastos`}</span>
                </span>
                <span aria-hidden="true" className="grid h-8 w-8 shrink-0 place-items-center rounded-xl bg-[#e0edd9] text-lg text-[#24452b] transition group-hover:bg-[#3BD936]">›</span>
            </button>)}
        </div>}
    </div>;
}

function TripDetails({ endpoint, trip, viewerIsOwner, recipientName, onBack, onTripDeleted }: {
    endpoint: string;
    trip: Trip;
    viewerIsOwner: boolean;
    recipientName: string;
    onBack: () => void;
    onTripDeleted: () => void;
}) {
    const shareLabel = viewerIsOwner ? 'Sua parte' : 'A receber';
    const reimbursementLabel = viewerIsOwner ? `Você deve à ${recipientName}` : 'A receber';
    const [isExpenseFormOpen, setIsExpenseFormOpen] = useState(false);

    return <div className="space-y-4">
        <header className="flex flex-wrap items-end justify-between gap-3">
            <div className="min-w-0">
                <button type="button" onClick={onBack} className="inline-flex items-center gap-2 rounded-lg py-1 text-sm font-semibold text-[#4F844D] hover:text-[#315b37] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F844D]">
                    <span aria-hidden="true">←</span> Todas as viagens
                </button>
                <h2 className="mt-2 break-words font-serif text-2xl font-semibold tracking-tight text-[#263b2b]">{trip.name}</h2>
            </div>
            <button type="button" onClick={() => deleteTrip(endpoint, trip, onTripDeleted)} className="shrink-0 rounded-xl px-2.5 py-2 text-xs font-semibold text-[#8b8072] hover:bg-[#f1ebdf] hover:text-[#594c43]" aria-label={`Excluir a viagem ${trip.name}`}>
                Excluir viagem
            </button>
        </header>

        <section aria-label="Resumo da viagem" className="grid gap-3 sm:grid-cols-2">
            <div className="rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] p-5 shadow-sm">
                <p className="text-sm text-[#766b5d]">Total gasto nesta viagem</p>
                <p className="mt-2 font-serif text-2xl font-semibold text-[#302b24]">{formatMoney(trip.totalSpentCents)}</p>
            </div>
            <div className="rounded-3xl bg-[#24452b] p-5 text-white shadow-[0_12px_28px_rgba(36,69,43,0.16)]">
                <p className="text-sm text-white/70">{reimbursementLabel}</p>
                <p className="mt-2 font-serif text-2xl font-semibold">{formatMoney(trip.userShareCents)}</p>
            </div>
        </section>

        <section className="overflow-hidden rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] shadow-sm">
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-[#594c43]/10 px-4 py-4 sm:px-5">
                <div className="min-w-0">
                    <h3 className="font-bold text-[#302b24]">Gastos da viagem</h3>
                    <p className="mt-1 text-xs text-[#8b8072]">{trip.expenses.length === 1 ? '1 gasto registrado' : `${trip.expenses.length} gastos registrados`}</p>
                </div>
                <button
                    type="button"
                    aria-expanded={isExpenseFormOpen}
                    onClick={() => setIsExpenseFormOpen((isOpen) => !isOpen)}
                    className="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-[#e0edd9] px-3 py-2 text-xs font-bold text-[#24452b] transition hover:bg-[#d2e7c8] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F844D]"
                >
                    <span aria-hidden="true" className="text-base leading-none">{isExpenseFormOpen ? '×' : '+'}</span>
                    {isExpenseFormOpen ? 'Fechar' : 'Adicionar gasto'}
                </button>
            </header>

            {trip.expenses.length === 0 ? <p className="px-4 py-6 text-sm text-[#8b8072] sm:px-5">Adicione o primeiro gasto desta viagem.</p> : <div className="divide-y divide-[#594c43]/[0.08]">
                {trip.expenses.map((expense) => <article key={expense.id} className="flex items-start gap-3 px-4 py-3.5 sm:px-5">
                    <div className="min-w-0 flex-1">
                        <p className="break-words text-sm font-semibold text-[#302b24]">{expense.description}</p>
                        <p className="mt-1 text-xs text-[#8b8072]">{expense.isEqualSplit ? 'Dividido por igual' : 'Valor combinado'} · {shareLabel.toLowerCase()} {formatMoney(expense.userShareCents)}</p>
                    </div>
                    <div className="flex shrink-0 flex-col items-end gap-1">
                        <strong className="pt-0.5 text-sm text-[#594c43]">{formatMoney(expense.amountCents)}</strong>
                        <button type="button" onClick={() => deleteExpense(endpoint, trip, expense)} className="rounded-lg px-2 py-1 text-xs font-medium text-[#8b8072] hover:bg-[#f1ebdf]" aria-label={`Excluir o gasto ${expense.description}`}>
                            Remover
                        </button>
                    </div>
                </article>)}
            </div>}

            {isExpenseFormOpen && <AddTripExpenseForm
                endpoint={endpoint}
                trip={trip}
                viewerIsOwner={viewerIsOwner}
                onCreated={() => setIsExpenseFormOpen(false)}
            />}
        </section>
    </div>;
}

function CreateTripForm({ endpoint, compact = false, onCancel, onCreated }: {
    endpoint: string;
    compact?: boolean;
    onCancel?: () => void;
    onCreated?: () => void;
}) {
    const form = useForm({ name: '' });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(endpoint, { preserveScroll: true, preserveState: true, onSuccess: () => { form.reset(); onCreated?.(); } });
    };

    return <section className="rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] p-4 shadow-sm sm:p-5">
        <div className="mb-3">
            <h2 className="font-bold text-[#302b24]">{compact ? 'Nova viagem' : 'Criar viagem'}</h2>
            {!compact && <p className="mt-1 text-xs text-[#8b8072]">Dê um nome para encontrar os gastos depois.</p>}
        </div>
        <form onSubmit={submit} className="flex flex-col gap-3 sm:flex-row sm:items-end">
            <label className="min-w-0 flex-1">
                <span className="mb-1.5 block text-sm font-medium text-[#594c43]">Nome da viagem</span>
                <input required maxLength={100} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} className={inputClass} placeholder="Ex.: Fim de semana em Curitiba" />
                <FieldError text={form.errors.name} />
            </label>
            {compact ? <div className="flex shrink-0 gap-2">
                <button type="button" onClick={onCancel} className="rounded-xl px-3 py-2.5 text-sm font-semibold text-[#766b5d] transition hover:bg-[#f1ebdf]">Cancelar</button>
                <button disabled={form.processing} className="rounded-xl bg-[#3BD936] px-4 py-2.5 text-sm font-bold text-[#17351e] transition hover:brightness-95 disabled:opacity-60">Criar viagem</button>
            </div> : <button disabled={form.processing} className="rounded-xl bg-[#3BD936] px-5 py-2.5 text-sm font-bold text-[#17351e] transition hover:brightness-95 disabled:opacity-60">Criar viagem</button>}
        </form>
    </section>;
}

function AddTripExpenseForm({ endpoint, trip, viewerIsOwner, onCreated }: { endpoint: string; trip: Trip; viewerIsOwner: boolean; onCreated?: () => void }) {
    const form = useForm({ description: '', amount: '', is_equal_split: '1', user_share: '' });
    const isEqualSplit = form.data.is_equal_split === '1';

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(`${endpoint}/${trip.id}/expenses`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                form.reset();
                onCreated?.();
            },
        });
    };

    return <form onSubmit={submit} className="border-t border-[#594c43]/10 bg-[#f8f4ed] p-4 sm:p-5">
        <h3 className="text-sm font-bold text-[#302b24]">Adicionar gasto</h3>
        <p className="mt-1 text-xs leading-5 text-[#8b8072]">Informe o nome como aparece na fatura e o valor total pago por ela.</p>

        <div className="mt-3 grid gap-3 sm:grid-cols-[minmax(0,1fr)_9rem]">
            <label className="min-w-0">
                <span className="mb-1.5 block text-sm font-medium text-[#594c43]">Nome na fatura</span>
                <input required maxLength={160} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} className={inputClass} placeholder="Ex.: RESTAURANTE CENTRAL" />
                <FieldError text={form.errors.description} />
            </label>
            <label>
                <span className="mb-1.5 block text-sm font-medium text-[#594c43]">Valor total</span>
                <input required inputMode="decimal" value={form.data.amount} onChange={(event) => form.setData('amount', event.target.value)} className={inputClass} placeholder="0,00" aria-label="Valor total do gasto" />
                <FieldError text={form.errors.amount} />
            </label>
        </div>

        <fieldset className="mt-3">
            <legend className="text-sm font-medium text-[#594c43]">Como dividir?</legend>
            <div className="mt-2 inline-flex rounded-xl bg-[#eee7db] p-1">
                <button type="button" aria-pressed={isEqualSplit} onClick={() => { form.setData('is_equal_split', '1'); form.clearErrors('user_share'); }} className={`rounded-lg px-3 py-2 text-xs font-semibold transition ${isEqualSplit ? 'bg-[#fffdf8] text-[#24452b] shadow-sm' : 'text-[#766b5d]'}`}>Por igual</button>
                <button type="button" aria-pressed={!isEqualSplit} onClick={() => form.setData('is_equal_split', '0')} className={`rounded-lg px-3 py-2 text-xs font-semibold transition ${!isEqualSplit ? 'bg-[#fffdf8] text-[#24452b] shadow-sm' : 'text-[#766b5d]'}`}>Outro valor</button>
            </div>
            <p className="mt-1 text-xs text-[#8b8072]">{isEqualSplit ? 'Sua parte será metade do valor.' : 'Informe a parte que deve ser reembolsada.'}</p>
            <FieldError text={form.errors.is_equal_split} />
        </fieldset>

        {!isEqualSplit && <label className="mt-3 block max-w-xs">
            <span className="mb-1.5 block text-sm font-medium text-[#594c43]">{viewerIsOwner ? 'Quanto você deve a ela?' : 'Quanto o titular deve devolver?'}</span>
            <input required inputMode="decimal" value={form.data.user_share} onChange={(event) => form.setData('user_share', event.target.value)} className={inputClass} placeholder="0,00" />
            <FieldError text={form.errors.user_share} />
        </label>}

        <div className="mt-4 flex justify-end">
            <button disabled={form.processing} className="rounded-xl bg-[#24452b] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#315b37] disabled:opacity-60">
                {form.processing ? 'Salvando…' : 'Adicionar gasto'}
            </button>
        </div>
    </form>;
}

function FieldError({ text }: { text?: string }) {
    return text ? <p className="mt-1 text-xs text-[#a43a32]">{text}</p> : null;
}

function formatMoney(amountCents: number): string {
    return moneyFormatter.format(amountCents / 100);
}

function deleteTrip(endpoint: string, trip: Trip, onDeleted?: () => void): void {
    if (window.confirm(`Excluir a viagem "${trip.name}" e todos os gastos dela?`)) {
        router.delete(`${endpoint}/${trip.id}`, { preserveScroll: true, onSuccess: () => onDeleted?.() });
    }
}

function deleteExpense(endpoint: string, trip: Trip, expense: TripExpense): void {
    if (window.confirm(`Remover ${expense.description} desta viagem?`)) {
        router.delete(`${endpoint}/${trip.id}/expenses/${expense.id}`, { preserveScroll: true, preserveState: true });
    }
}
