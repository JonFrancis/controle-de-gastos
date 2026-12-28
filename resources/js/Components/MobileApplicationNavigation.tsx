import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import ApplicationNavigationIcon from './ApplicationNavigationIcon';
import type { ApplicationNavigationItem } from './applicationNavigation.mjs';
import { isMobileMoreNavigationActive, mobilePrimaryNavigationItems } from './applicationNavigation.mjs';

type Props = {
    items: ApplicationNavigationItem[];
    brandHref?: string;
};

export default function MobileApplicationNavigation({ items, brandHref = '/' }: Props) {
    const [isOpen, setIsOpen] = useState(false);
    const openerRef = useRef<HTMLButtonElement>(null);
    const panelRef = useRef<HTMLElement>(null);
    const primaryItems = mobilePrimaryNavigationItems(items);
    const isMoreActive = isMobileMoreNavigationActive(items);

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        panelRef.current?.querySelector<HTMLElement>('a, button')?.focus();

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                setIsOpen(false);

                return;
            }

            if (event.key !== 'Tab' || !panelRef.current) {
                return;
            }

            const focusable = Array.from(panelRef.current.querySelectorAll<HTMLElement>('a[href], button:not(:disabled)'));
            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (!first || !last) {
                return;
            }

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', handleKeyDown);
            openerRef.current?.focus();
        };
    }, [isOpen]);

    const closeMenu = () => setIsOpen(false);

    return <>
        <nav aria-label="Navegação principal para celular" className="app-mobile-bottom-nav fixed inset-x-0 bottom-0 z-30 border-t border-white/10 bg-[#151a15]/95 px-1.5 pt-1.5 pb-[max(env(safe-area-inset-bottom),0.5rem)] shadow-[0_-10px_28px_rgba(0,0,0,0.35)] backdrop-blur md:hidden">
            <div className="mx-auto grid max-w-xl grid-cols-5 gap-1">
                {primaryItems.map((item) => (
                    <Link
                        key={item.href}
                        href={item.href}
                        aria-current={item.isActive ? 'page' : undefined}
                        className={`flex min-h-14 min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 text-[10px] leading-tight transition ${item.isActive ? 'bg-[#293429] font-semibold text-[#a8d29b]' : 'text-[#aaa392] hover:bg-white/5 hover:text-[#e8e5d8]'}`}
                    >
                        <span aria-hidden="true" className="text-base leading-5"><ApplicationNavigationIcon name={item.icon} /></span>
                        <span className="max-w-full text-center leading-[1.05] whitespace-normal">{item.label}</span>
                    </Link>
                ))}
                <button
                    ref={openerRef}
                    type="button"
                    aria-label="Mais opções de navegação"
                    aria-expanded={isOpen}
                    aria-controls="mobile-application-navigation"
                    onClick={() => setIsOpen(true)}
                    className={`flex min-h-14 min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 text-[10px] leading-tight transition ${isMoreActive ? 'bg-[#293429] font-semibold text-[#a8d29b]' : 'text-[#aaa392] hover:bg-white/5 hover:text-[#e8e5d8]'}`}
                >
                    <span aria-hidden="true" className="text-base leading-5">⋯</span>
                    <span>Mais</span>
                </button>
            </div>
        </nav>

        {isOpen && <div className="fixed inset-0 z-50 bg-black/70 md:hidden">
            <button type="button" aria-label="Fechar menu" onClick={closeMenu} className="absolute inset-0 h-full w-full cursor-default" />
            <aside
                ref={panelRef}
                id="mobile-application-navigation"
                role="dialog"
                aria-modal="true"
                aria-label="Menu principal"
                className="app-mobile-drawer relative flex h-full w-[min(20rem,88vw)] flex-col overflow-y-auto border-r border-white/10 bg-[#1a2119] p-4 shadow-2xl"
            >
                <div className="mb-4 flex items-center justify-between gap-3 border-b border-white/10 pb-4">
                    <Link href={brandHref} onClick={closeMenu} aria-label="Controle de Gastos — visão geral" className="flex min-w-0 items-center gap-3">
                        <span aria-hidden="true" className="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-[#3BD936] text-xs font-black tracking-tight text-[#17351e]">CG</span>
                        <span className="min-w-0"><span className="block truncate text-sm font-semibold text-[#e8e5d8]">Controle de Gastos</span><span className="block text-xs text-[#aaa392]">seu dinheiro, mais claro</span></span>
                    </Link>
                    <button type="button" onClick={closeMenu} aria-label="Fechar menu" className="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-white/10 text-xl text-[#d1b99f] hover:bg-white/5">×</button>
                </div>
                <nav id="mobile-application-navigation-links" aria-label="Todas as telas" className="grid gap-1.5">
                    {items.map((item) => <Link
                        key={item.href}
                        href={item.href}
                        onClick={closeMenu}
                        aria-current={item.isActive ? 'page' : undefined}
                        className={`flex min-h-11 items-center gap-3 rounded-xl px-3 py-2.5 text-sm transition ${item.isActive ? 'bg-[#293429] font-semibold text-[#a8d29b] shadow-[inset_3px_0_0_#3BD936]' : 'text-[#d1d3c8] hover:bg-white/5 hover:text-[#e8e5d8]'}`}
                    >
                        <span aria-hidden="true" className={`grid h-8 w-8 shrink-0 place-items-center rounded-lg text-sm ${item.isActive ? 'bg-[#20271f] text-[#a8d29b]' : 'bg-white/5 text-[#aaa392]'}`}><ApplicationNavigationIcon name={item.icon} /></span>
                        <span>{item.label}</span>
                    </Link>)}
                </nav>
            </aside>
        </div>}
    </>;
}
