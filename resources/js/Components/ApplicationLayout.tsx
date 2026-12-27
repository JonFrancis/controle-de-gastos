import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import ApplicationSidebar, { useApplicationSidebarState } from './ApplicationSidebar';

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
        isActive: pathname === item.href || (item.href !== '/' && pathname.startsWith(item.href)) || (item.href === '/settings/catalogs' && pathname.startsWith('/settings/')),
    }));

    return <div className="app-content dashboard-dark min-h-screen bg-[#f6f1e8] text-[#302b24]">
        <ApplicationSidebar items={sidebarItems} isExpanded={isSidebarExpanded} onToggle={toggleSidebar} brandHref="/" />
        <div className={`min-h-screen ${isSidebarExpanded ? 'pl-16 md:pl-64' : 'pl-16 md:pl-20'}`}>
            <div className="mx-auto min-h-screen max-w-[1480px] px-4 py-6 sm:px-8 lg:px-10 lg:py-8">{children}</div>
        </div>
    </div>;
}
