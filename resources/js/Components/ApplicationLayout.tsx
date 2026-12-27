import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import ApplicationSidebar, { useApplicationSidebarState } from './ApplicationSidebar';
import MobileApplicationNavigation from './MobileApplicationNavigation';
import { isApplicationNavigationItemActive } from './applicationNavigation.mjs';

const navigationItems = [
    { label: 'Visão Geral', href: '/', icon: '⌂' },
    { label: 'Compras', href: '/purchases', icon: 'R$' },
    { label: 'Parcelamentos', href: '/installments', icon: '∑' },
    { label: 'Recorrentes', href: '/recurrences', icon: '↻' },
    { label: 'Viagens', href: '/trips', icon: '✈' },
    { label: 'Saldos', href: '/balances', icon: '±' },
    { label: 'Análise', href: '/analysis', icon: '◎' },
    { label: 'Exportações', href: '/exports', icon: '↗' },
    { label: 'Configurações', href: '/settings/catalogs', icon: '⚙' },
    { label: 'Acesso pelo celular', href: '/settings/mobile-access', icon: '▣' },
];

export default function ApplicationLayout({ children }: { children: ReactNode }) {
    const { url, props } = usePage<{ mobileRole?: string | null }>();
    const pathname = url.split('?')[0];
    const [isSidebarExpanded, toggleSidebar] = useApplicationSidebarState();
    const isOwner = props.mobileRole === 'owner';
    const canAccessFullWorkspace = isOwner || props.mobileRole === 'standalone';
    const visibleNavigationItems = [
        ...navigationItems.filter((item) => item.href !== '/settings/mobile-access' || isOwner),
        ...(isOwner ? [{ label: 'Contas independentes', href: '/settings/independent-accounts', icon: '◎' }] : []),
        ...(canAccessFullWorkspace ? [{ label: 'Voltar à área móvel', href: '/mobile', icon: '▣' }] : []),
    ];
    const sidebarItems = visibleNavigationItems.map((item) => ({
        ...item,
        isActive: isApplicationNavigationItemActive(pathname, item.href),
    }));

    return <div className="app-content dashboard-dark min-h-screen bg-[#f6f1e8] text-[#302b24]">
        <ApplicationSidebar items={sidebarItems} isExpanded={isSidebarExpanded} onToggle={toggleSidebar} brandHref="/" />
        <div className={`min-h-screen ${isSidebarExpanded ? 'pl-0 md:pl-64' : 'pl-0 md:pl-20'}`}>
            <div className="mx-auto min-h-screen max-w-[1480px] px-0 pb-24 pt-0 sm:pb-28 md:px-8 md:py-6 md:pb-0 lg:px-10 lg:py-8">
                <MobileApplicationNavigation items={sidebarItems} />
                {children}
            </div>
        </div>
    </div>;
}
