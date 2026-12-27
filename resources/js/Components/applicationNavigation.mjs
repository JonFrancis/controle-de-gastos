export const mobilePrimaryNavigationLabels = ['Visão Geral', 'Compras', 'Saldos', 'Análise'];

export function isApplicationNavigationItemActive(pathname, href) {
    if (href === '/settings/catalogs') {
        return pathname === href
            || (pathname.startsWith('/settings/')
                && !pathname.startsWith('/settings/mobile-access')
                && !pathname.startsWith('/settings/independent-accounts'));
    }

    return pathname === href || (href !== '/' && pathname.startsWith(href));
}

export function mobilePrimaryNavigationItems(items) {
    return mobilePrimaryNavigationLabels
        .map((label) => items.find((item) => item.label === label))
        .filter((item) => item !== undefined);
}

export function isMobileMoreNavigationActive(items) {
    return !mobilePrimaryNavigationItems(items).some((item) => item.isActive);
}

export function mobileLayoutNavigationItems(canAccessFullWorkspace) {
    if (canAccessFullWorkspace) {
        return [{ label: 'Completo', href: '/', icon: '☷' }];
    }

    return [
        { label: 'Visão geral', href: '/mobile', icon: '⌂' },
        { label: 'Compras', href: '/mobile/compras', icon: 'R$' },
        { label: 'Viagens', href: '/mobile/viagens', icon: '✈' },
    ];
}
