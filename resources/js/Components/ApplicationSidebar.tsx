import { Link } from '@inertiajs/react';
import { useState } from 'react';
import ApplicationNavigationIcon from './ApplicationNavigationIcon';

const sidebarPreferenceKey = 'controle-de-gastos.sidebar-expanded';

export type ApplicationSidebarItem = {
    label: string;
    href: string;
    icon: string;
    isActive: boolean;
};

type ApplicationSidebarProps = {
    items: ApplicationSidebarItem[];
    isExpanded: boolean;
    onToggle: () => void;
    brandHref?: string;
    zIndexClassName?: 'z-20' | 'z-30';
};

function readSidebarPreference(): boolean {
    if (typeof window === 'undefined') {
        return true;
    }

    try {
        return window.localStorage.getItem(sidebarPreferenceKey) !== 'collapsed';
    } catch {
        return true;
    }
}

function writeSidebarPreference(isExpanded: boolean): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(sidebarPreferenceKey, isExpanded ? 'expanded' : 'collapsed');
    } catch { }
}

export function useApplicationSidebarState(): [boolean, () => void] {
    const [isExpanded, setIsExpanded] = useState(readSidebarPreference);

    const toggle = () => {
        setIsExpanded((currentIsExpanded) => {
            const nextIsExpanded = !currentIsExpanded;
            writeSidebarPreference(nextIsExpanded);

            return nextIsExpanded;
        });
    };

    return [isExpanded, toggle];
}

function BrandMark({ isExpanded }: { isExpanded: boolean }) {
    const sizeClasses = isExpanded ? 'h-11 w-11' : 'h-11 w-11 md:h-8 md:w-8 md:text-xs';

    return <span className={`grid ${sizeClasses} shrink-0 place-items-center rounded-2xl bg-[#3BD936] font-black tracking-tight text-[#17351e] shadow-[0_8px_18px_rgba(59,217,54,0.2)]`}>CG</span>;
}

export default function ApplicationSidebar({ items, isExpanded, onToggle, brandHref, zIndexClassName = 'z-30' }: ApplicationSidebarProps) {
    const desktopAlignment = isExpanded ? 'md:justify-start md:px-3' : 'md:justify-center md:px-2';
    const desktopBrandAlignment = isExpanded ? 'md:justify-start md:px-2' : 'md:justify-center md:px-0';
    const desktopLabelVisibility = isExpanded ? 'md:inline' : 'md:hidden';
    const desktopWidth = isExpanded ? 'md:w-64 md:px-5 md:py-6' : 'md:w-20 md:px-2 md:py-6';
    const desktopHeaderAlignment = isExpanded ? 'md:justify-between' : 'md:justify-center md:gap-1 md:px-0';
    const toggleSize = isExpanded ? 'h-9 w-9' : 'h-9 w-9 md:h-7 md:w-7';
    const toggleIconSize = isExpanded ? 'h-5 w-5' : 'h-5 w-5 md:h-4 md:w-4';
    const mainNavigation = (
        <nav id="application-primary-navigation" className="mt-8 min-h-0 flex-1 space-y-1.5 overflow-y-auto md:mt-10 md:space-y-2" aria-label="Navegação principal">
            {items.map(({ label, href, icon, isActive }) => (
                <Link key={href} href={href} aria-label={label} aria-current={isActive ? 'page' : undefined} title={label} className={`flex items-center justify-center gap-3 rounded-xl px-2 py-3 text-sm transition ${desktopAlignment} ${isActive ? 'bg-[#e0edd9] font-semibold text-[#24452b] shadow-[inset_3px_0_0_#3BD936]' : 'text-[#776d60] hover:bg-white/70 hover:text-[#302b24]'}`}>
                    <span aria-hidden="true" className={`grid h-8 w-8 shrink-0 place-items-center rounded-xl text-base ${isActive ? 'bg-white/75 text-[#315b37]' : 'text-[#594c43]'}`}><ApplicationNavigationIcon name={icon} /></span>
                    <span className={`hidden ${desktopLabelVisibility}`}>{label}</span>
                </Link>
            ))}
        </nav>
    );
    const brand = brandHref ? (
        <Link href={brandHref} aria-label="Controle de Gastos — visão geral" className={`flex items-center justify-center gap-3 px-1 ${desktopBrandAlignment}`}>
            <BrandMark isExpanded={isExpanded} />
            <span className={`hidden min-w-0 ${isExpanded ? 'md:block' : 'md:hidden'}`}><span className="block truncate font-semibold text-[#302b24]">Controle de Gastos</span><span className="block text-xs text-[#766b5d]">seu dinheiro, mais claro</span></span>
        </Link>
    ) : (
        <div className={`flex items-center justify-center gap-3 px-1 ${desktopBrandAlignment}`}>
            <BrandMark isExpanded={isExpanded} />
            <span className={`hidden min-w-0 ${isExpanded ? 'md:block' : 'md:hidden'}`}><span className="block truncate font-semibold text-[#302b24]">Controle de Gastos</span><span className="block text-xs text-[#766b5d]">seu dinheiro, mais claro</span></span>
        </div>
    );

    return (
        <aside className={`app-sidebar fixed inset-y-0 left-0 ${zIndexClassName} hidden w-16 flex-col border-r border-[#594c43]/15 bg-[#f1ebdf] px-2 py-5 shadow-[8px_0_28px_rgba(65,48,34,0.04)] md:flex ${desktopWidth}`}>
            <div className={`flex shrink-0 items-center justify-center gap-3 px-1 ${desktopHeaderAlignment}`}>
                {brand}
                <button type="button" onClick={onToggle} aria-label={isExpanded ? 'Recolher menu' : 'Expandir menu'} aria-expanded={isExpanded} aria-controls="application-primary-navigation" title={isExpanded ? 'Recolher menu' : 'Expandir menu'} className={`hidden ${toggleSize} shrink-0 place-items-center rounded-xl text-[#594c43] transition hover:bg-white/70 hover:text-[#302b24] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F844D] md:grid`}>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" className={toggleIconSize}>
                        <path d={isExpanded ? 'm14 18-6-6 6-6' : 'm10 18 6-6-6-6'} />
                    </svg>
                </button>
            </div>
            {mainNavigation}
        </aside>
    );
}
