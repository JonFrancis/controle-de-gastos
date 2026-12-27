export type ApplicationNavigationItem = {
    label: string;
    href: string;
    icon: string;
    isActive: boolean;
};

export const mobilePrimaryNavigationLabels: readonly ['Visão Geral', 'Compras', 'Saldos', 'Análise'];
export function isApplicationNavigationItemActive(pathname: string, href: string): boolean;
export function mobilePrimaryNavigationItems(items: ApplicationNavigationItem[]): ApplicationNavigationItem[];
export function isMobileMoreNavigationActive(items: ApplicationNavigationItem[]): boolean;
