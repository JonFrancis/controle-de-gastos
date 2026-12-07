import { Head } from '@inertiajs/react';
import MonthPicker from './MonthPicker';
import { formatDate, formatMoney, formatSyncedAt } from './monthNavigation';

type Movement = { key: string; date: string; description: string; category: string | null; amountCents: number; kind: 'expense' | 'receipt' };
type Props = {
    accountName: string;
    role: 'owner' | 'participant';
    selectedMonth: string;
    summary: { totalDisbursedCents?: number; ownConsumptionCents: number; outstandingCents?: number; totalReceiptsCents?: number; monthBalanceCents?: number; salaryCents?: number | null; participantName?: string };
    recentMovements: Movement[];
    lastSyncedAt: string | null;
};

function Metric({ label, value, detail, accent = false }: { label: string; value: string; detail?: string; accent?: boolean }) {
    return <article className="rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] p-5 shadow-[0_12px_30px_rgba(65,48,34,0.05)]">
        <p className="text-sm text-[#766b5d]">{label}</p>
        <p className={`mt-2 font-serif text-2xl font-semibold ${accent ? 'text-[#315b37]' : 'text-[#302b24]'}`}>{value}</p>
        {detail && <p className="mt-1 text-xs text-[#8b8072]">{detail}</p>}
    </article>;
}

export default function Overview({ accountName, role, selectedMonth, summary, recentMovements, lastSyncedAt }: Props) {
    return <>
        <Head title="Visão geral" />
        <header className="mb-5"><p className="text-sm font-medium text-[#4F844D]">Olá, {accountName}</p><h1 className="mt-1 text-3xl font-bold tracking-tight">Visão geral</h1></header>
        <MonthPicker month={selectedMonth} path="/mobile" />
        <p className="mt-3 text-center text-xs text-[#8b8072]">{formatSyncedAt(lastSyncedAt)}</p>
        {role === 'owner' ? <section aria-label="Resumo do mês" className="mt-5 grid gap-3 sm:grid-cols-2">
            <Metric label="Total pago" value={formatMoney(summary.totalDisbursedCents ?? 0)} accent />
            <Metric label="Minha parte" value={formatMoney(summary.ownConsumptionCents)} />
            <Metric label="Recebimentos" value={formatMoney(summary.totalReceiptsCents ?? 0)} />
            <Metric label="Saldo do mês" value={formatMoney(summary.monthBalanceCents ?? 0)} detail={summary.salaryCents == null ? 'Recebimentos menos despesas pagas' : `Salário configurado: ${formatMoney(summary.salaryCents)}`} />
        </section> : <section aria-label="Resumo do mês" className="mt-5 grid gap-3">
            <Metric label={`Sua parte na fatura · ${summary.participantName ?? 'compras'}`} value={formatMoney(summary.ownConsumptionCents)} detail="Valor devido antes dos pagamentos registrados" accent />
            <Metric label="Falta pagar" value={formatMoney(summary.outstandingCents ?? 0)} detail="Depois dos pagamentos registrados no PC" />
        </section>}
        <section className="mt-7">
            <div className="mb-3 flex items-center justify-between"><h2 className="text-lg font-bold">Movimentações recentes</h2><span className="text-xs text-[#8b8072]">{recentMovements.length}</span></div>
            <div className="overflow-hidden rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] shadow-sm">
                {recentMovements.length === 0 && <p className="px-5 py-8 text-center text-sm text-[#8b8072]">Nenhuma movimentação neste mês.</p>}
                {recentMovements.map((item, index) => <article key={item.key} className={`flex items-center gap-3 px-4 py-4 ${index > 0 ? 'border-t border-[#594c43]/[0.08]' : ''}`}>
                    <span aria-hidden="true" className={`grid h-10 w-10 shrink-0 place-items-center rounded-2xl ${item.kind === 'receipt' ? 'bg-[#e0edd9] text-[#315b37]' : 'bg-[#f1ebdf] text-[#594c43]'}`}>{item.kind === 'receipt' ? '+' : '−'}</span>
                    <div className="min-w-0 flex-1"><p className="truncate text-sm font-semibold">{item.description}</p><p className="mt-1 truncate text-xs text-[#8b8072]">{formatDate(item.date)}{item.category ? ` · ${item.category}` : ''}</p></div>
                    <strong className={`shrink-0 text-sm ${item.kind === 'receipt' ? 'text-[#315b37]' : 'text-[#594c43]'}`}>{item.kind === 'receipt' ? '+' : '−'}{formatMoney(item.amountCents)}</strong>
                </article>)}
            </div>
        </section>
    </>;
}
