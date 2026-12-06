import { Form, Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Occurrence = { id: number; number: number; purchasedAt: string; dueDate: string | null; paidToBankAt: string | null; amountCents: number; isAdjusted: boolean; archivedAt: string | null };
type Installment = { id: number; startDate: string; description: string; cardName: string | null; totalCents: number; installmentCount: number; payer: string | null; participant: string | null; paymentMethod: string | null; paymentMethodType: string | null; category: string | null; archivedAt: string | null; occurrences: Occurrence[] };
type Props = { installments: Installment[]; focusOccurrenceId: number | null; flash?: { success?: string } };

export default function InstallmentsIndex({ installments, focusOccurrenceId, flash }: Props) {
    return <><Head title="Parcelamentos" /><main className="min-h-screen bg-slate-950 px-5 py-6 text-white sm:px-8 lg:px-12 lg:py-10"><div className="mx-auto max-w-5xl"><div className="flex flex-wrap items-center justify-between gap-3"><Link href="/" className="text-sm text-emerald-300">← Voltar para visão geral</Link><Link href="/purchases/create" className="rounded-xl border border-emerald-300/30 px-4 py-2.5 text-sm font-semibold text-emerald-300">＋ Nova compra</Link></div><header className="mt-6"><p className="text-sm font-medium text-emerald-300">Planejamento</p><h1 className="mt-1 text-3xl font-bold tracking-tight">Parcelamentos</h1><p className="mt-2 text-sm text-slate-400">Consulte as parcelas cadastradas e os ajustes feitos em ocorrências específicas.</p></header>{flash?.success && <p role="status" className="mt-5 rounded-xl border border-emerald-300/20 bg-emerald-300/10 px-4 py-3 text-sm text-emerald-200">{flash.success}</p>}<section className="mt-8 space-y-4">{installments.length === 0 && <div className="rounded-3xl border border-dashed border-white/10 px-5 py-16 text-center"><p className="text-sm text-slate-400">Nenhum parcelamento cadastrado.</p><p className="mt-2 text-xs text-slate-500">Use o botão Nova compra na tela inicial para cadastrar um parcelamento.</p></div>}{installments.map((installment) => <InstallmentCard key={installment.id} installment={installment} focusOccurrenceId={focusOccurrenceId} />)}</section></div></main></>;
}

function InstallmentCard({ installment, focusOccurrenceId }: { installment: Installment; focusOccurrenceId: number | null }) {
    const activeOccurrences = installment.occurrences.filter((occurrence) => occurrence.archivedAt === null);
    const shouldFocusOccurrence = installment.occurrences.some((occurrence) => occurrence.id === focusOccurrenceId);
    const [isExpanded, setIsExpanded] = useState(shouldFocusOccurrence);
    const scheduleId = `installment-schedule-${installment.id}`;

    useEffect(() => {
        if (shouldFocusOccurrence) {
            setIsExpanded(true);
        }
    }, [shouldFocusOccurrence]);

    useEffect(() => {
        if (focusOccurrenceId !== null && shouldFocusOccurrence && isExpanded) {
            document.getElementById(`installment-occurrence-${focusOccurrenceId}`)?.scrollIntoView({ block: 'center' });
        }
    }, [focusOccurrenceId, isExpanded, shouldFocusOccurrence]);

    return <article className={`rounded-3xl border bg-slate-900/70 p-6 ${installment.archivedAt ? 'border-white/5 opacity-70' : 'border-white/10'}`}>
        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
            <div>
                <div className="flex flex-wrap items-center gap-2">
                    <h2 className="font-semibold text-white">{installment.description}</h2>
                    {installment.archivedAt && <span className="rounded-full bg-slate-700 px-2 py-1 text-xs text-slate-400">Encerrado</span>}
                </div>
                <p className="mt-1 text-sm text-slate-400">{installment.paymentMethod ?? 'Sem forma'} · {installment.paymentMethodType === 'loan' ? 'empréstimo direto do banco · primeira devolução em' : installment.paymentMethodType === 'credit' ? 'fatura do cartão · primeira compra em' : 'início em'} {formatDate(installment.paymentMethodType === 'loan' ? installment.occurrences[0]?.dueDate ?? installment.startDate : installment.startDate)} · {installment.participant ?? 'Eu'}</p>
                <p className="mt-1 text-xs text-slate-500">{installment.cardName ? `Fatura: ${installment.cardName} · ` : ''}{installment.category ? `Categoria: ${installment.category} · ` : ''}{installment.installmentCount} parcelas · total {formatMoney(installment.totalCents)}</p>
            </div>
            <div className="flex flex-wrap items-center gap-4">
                {installment.occurrences.length > 0 && <button type="button" aria-expanded={isExpanded} aria-controls={scheduleId} onClick={() => setIsExpanded((expanded) => !expanded)} className="text-xs font-semibold text-emerald-300 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-emerald-300">{isExpanded ? 'Recolher cronograma' : 'Ver cronograma completo'}</button>}
                {!installment.archivedAt && <Form action={`/installments/${installment.id}/archive`} method="patch" onBefore={() => window.confirm(`Encerrar ${installment.description}? As parcelas passadas serão preservadas.`)}><button className="text-xs font-semibold text-amber-300">Encerrar</button></Form>}
                <Form action={`/installments/${installment.id}`} method="delete" onBefore={() => window.confirm(`Excluir ${installment.description}? Todas as parcelas e seus rateios serão removidos definitivamente.`)}><button className="text-xs font-semibold text-red-300">Excluir</button></Form>
            </div>
        </div>
        <div id={scheduleId} hidden={!isExpanded}>
            <div className="mt-5 grid gap-2 sm:grid-cols-2">
                {installment.occurrences.map((occurrence) => {
                    const isLoan = installment.paymentMethodType === 'loan';
                    const isPaidToBank = occurrence.paidToBankAt !== null;

                    return <div key={occurrence.id} id={`installment-occurrence-${occurrence.id}`} className={`rounded-xl border px-3 py-2.5 ${occurrence.archivedAt ? 'border-white/5 bg-white/[0.01] text-slate-600' : 'border-white/5 bg-white/[0.03]'}`}>
                        <div className="flex items-center justify-between gap-3">
                            <div>
                                <p className="text-sm text-slate-200">Parcela {occurrence.number}/{installment.installmentCount}</p>
                                <p className="text-xs text-slate-500">{formatDate(isLoan ? occurrence.dueDate ?? occurrence.purchasedAt : occurrence.purchasedAt)}{occurrence.isAdjusted ? ' · ajustada' : ''}</p>
                            </div>
                            <div className="flex items-center gap-3">
                                <strong className="text-sm text-white">{formatMoney(occurrence.amountCents)}</strong>
                                {occurrence.archivedAt === null && <Link href={`/installment-occurrences/${occurrence.id}/edit`} className="text-xs font-semibold text-emerald-300">{occurrence.number === 1 ? 'Ajustar cronograma' : 'Ajustar parcela'}</Link>}
                            </div>
                        </div>
                        {isLoan && occurrence.archivedAt === null && <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-white/5 pt-3">
                            <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${isPaidToBank ? 'bg-emerald-300/10 text-emerald-200' : 'bg-amber-300/10 text-amber-200'}`}>
                                {isPaidToBank ? 'Paga ao banco' : 'Pendente no banco'}
                            </span>
                            <Form action={`/installment-occurrences/${occurrence.id}/bank-payment`} method="patch">
                                {({ processing }) => <>
                                    <input type="hidden" name="paid" value={isPaidToBank ? '0' : '1'} />
                                    <button type="submit" disabled={processing} className="rounded-lg border border-emerald-300/25 px-3 py-2 text-xs font-semibold text-emerald-200 transition hover:bg-emerald-300/10 disabled:cursor-wait disabled:opacity-50">
                                        {isPaidToBank ? 'Desfazer marcação' : 'Marcar como paga ao banco'}
                                    </button>
                                </>}
                            </Form>
                        </div>}
                    </div>;
                })}
            </div>
            <p className="mt-4 text-xs text-slate-500">{activeOccurrences.length} parcela(s) ativa(s) no calendário.</p>
        </div>
    </article>;
}

function formatMoney(cents: number): string { return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(cents / 100); }
function formatDate(value: string): string { return new Intl.DateTimeFormat('pt-BR').format(new Date(`${value}T12:00:00`)); }
