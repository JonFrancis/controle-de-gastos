import { Head } from '@inertiajs/react';
import MonthPicker from './MonthPicker';
import { formatDate, formatMoney, formatSyncedAt } from './monthNavigation';

type Purchase = { key: string; date: string; description: string; amountCents: number; participant: string | null; category: string | null; paymentMethod: string | null; origin: string };
type InvoiceGroup = { paymentMethod: string; color: string; closingDate: string; dueDate: string | null; totalCents: number };
type Props = { accountName: string; role: 'owner' | 'participant'; selectedMonth: string; items: Purchase[]; invoiceGroups: InvoiceGroup[]; totalCents: number; lastSyncedAt: string | null };

const sourceNames: Record<string, string> = { manual: 'Compra', installment: 'Parcela', recurrence: 'Recorrente' };

export default function Purchases({ accountName, selectedMonth, items, invoiceGroups, totalCents, lastSyncedAt }: Props) {
    return <>
        <Head title="Compras" />
        <header className="mb-5"><p className="text-sm font-medium text-[#4F844D]">{accountName}</p><h1 className="mt-1 text-3xl font-bold tracking-tight">Compras</h1></header>
        <MonthPicker month={selectedMonth} path="/mobile/compras" />
        <p className="mt-3 text-xs text-[#8b8072]">{formatSyncedAt(lastSyncedAt)}</p>
        <section className="mt-5 rounded-3xl bg-[#24452b] p-5 text-white shadow-[0_12px_28px_rgba(36,69,43,0.18)]">
            <p className="text-sm text-white/70">Total no período</p><p className="mt-1 font-serif text-3xl font-semibold">{formatMoney(totalCents)}</p><p className="mt-1 text-xs text-white/60">{items.length} compra(s)</p>
        </section>
        {invoiceGroups.length > 0 && <section className="mt-5"><h2 className="mb-3 font-bold">Totais por fatura</h2><div className="grid gap-2">{invoiceGroups.map((group) => <article key={`${group.paymentMethod}-${group.closingDate}`} className="flex items-center justify-between gap-3 rounded-2xl border border-[#594c43]/10 bg-[#fffdf8] px-4 py-3"><div className="min-w-0"><p className="truncate text-sm font-semibold">{group.paymentMethod}</p><p className="mt-1 text-xs text-[#8b8072]">Fecha {formatDate(group.closingDate)}{group.dueDate ? ` · vence ${formatDate(group.dueDate)}` : ''}</p></div><strong className="shrink-0 text-sm" style={{ color: group.color }}>{formatMoney(group.totalCents)}</strong></article>)}</div></section>}
        <section className="mt-6">
            <h2 className="mb-3 text-lg font-bold">Lançamentos</h2>
            <div className="overflow-hidden rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] shadow-sm">
                {items.length === 0 && <p className="px-5 py-8 text-center text-sm text-[#8b8072]">Nenhuma compra neste período.</p>}
                {items.map((item, index) => <article key={item.key} className={`flex items-start gap-3 px-4 py-4 ${index > 0 ? 'border-t border-[#594c43]/[0.08]' : ''}`}>
                    <span aria-hidden="true" className="grid h-10 w-10 shrink-0 place-items-center rounded-2xl bg-[#f1ebdf] text-sm font-bold text-[#594c43]">{item.origin === 'manual' ? 'R$' : item.origin === 'installment' ? '≋' : '↻'}</span>
                    <div className="min-w-0 flex-1"><p className="break-words text-sm font-semibold">{item.description}</p><p className="mt-1 text-xs text-[#8b8072]">{formatDate(item.date)} · {sourceNames[item.origin] ?? 'Compra'}</p><p className="mt-1 truncate text-xs text-[#8b8072]">{[item.category, item.paymentMethod, item.participant].filter(Boolean).join(' · ')}</p></div>
                    <strong className="shrink-0 pt-1 text-sm text-[#594c43]">{formatMoney(item.amountCents)}</strong>
                </article>)}
            </div>
        </section>
    </>;
}
