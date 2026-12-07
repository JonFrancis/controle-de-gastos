import { router } from '@inertiajs/react';
import { shiftMonth } from './monthNavigation';

export default function MonthPicker({ month, path, view }: { month: string; path: string; view?: 'calendar' | 'invoice' }) {
    const navigate = (nextMonth: string) => {
        router.get(path, { month: nextMonth, ...(view ? { view } : {}) }, { preserveScroll: true, preserveState: false });
    };

    return <div className="flex items-center justify-between gap-3 rounded-2xl border border-[#594c43]/10 bg-[#fffdf8] p-2 shadow-sm">
        <button type="button" aria-label="Mês anterior" onClick={() => navigate(shiftMonth(month, -1))} className="grid h-11 w-11 shrink-0 place-items-center rounded-xl text-xl text-[#594c43] hover:bg-[#f6f1e8]">‹</button>
        <label className="min-w-0 flex-1 text-center">
            <span className="sr-only">Selecionar mês</span>
            <input type="month" value={month} onChange={(event) => navigate(event.target.value)} className="w-full border-0 bg-transparent text-center font-semibold capitalize text-[#302b24] outline-none" />
        </label>
        <button type="button" aria-label="Próximo mês" onClick={() => navigate(shiftMonth(month, 1))} className="grid h-11 w-11 shrink-0 place-items-center rounded-xl text-xl text-[#594c43] hover:bg-[#f6f1e8]">›</button>
    </div>;
}
