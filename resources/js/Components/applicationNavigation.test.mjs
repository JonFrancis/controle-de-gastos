import assert from 'node:assert/strict';
import test from 'node:test';
import {
    isApplicationNavigationItemActive,
    mobileLayoutNavigationItems,
    isMobileMoreNavigationActive,
    mobilePrimaryNavigationItems,
} from './applicationNavigation.mjs';

const items = [
    { label: 'Visão Geral', href: '/', icon: '⌂', isActive: false },
    { label: 'Compras', href: '/purchases', icon: 'R$', isActive: false },
    { label: 'Parcelamentos', href: '/installments', icon: '∑', isActive: false },
    { label: 'Saldos', href: '/balances', icon: '±', isActive: false },
    { label: 'Análise', href: '/analysis', icon: '◎', isActive: false },
];

test('mobile primary navigation keeps its four destinations in the expected order', () => {
    assert.deepEqual(mobilePrimaryNavigationItems(items).map(({ label }) => label), [
        'Visão Geral',
        'Compras',
        'Saldos',
        'Análise',
    ]);
});

test('the More destination is active when the current screen is outside the primary navigation', () => {
    assert.equal(isMobileMoreNavigationActive(items), true);
    assert.equal(isMobileMoreNavigationActive(items.map((item) => ({
        ...item,
        isActive: item.label === 'Compras',
    }))), false);
});

test('settings subroutes stay associated with the settings navigation item', () => {
    assert.equal(isApplicationNavigationItemActive('/settings/backups', '/settings/catalogs'), true);
    assert.equal(isApplicationNavigationItemActive('/settings/mobile-access', '/settings/catalogs'), false);
    assert.equal(isApplicationNavigationItemActive('/settings/mobile-access', '/settings/mobile-access'), true);
    assert.equal(isApplicationNavigationItemActive('/purchases/12/edit', '/purchases'), true);
    assert.equal(isApplicationNavigationItemActive('/analysis', '/'), false);
});

test('full workspace accounts only see the Complete shortcut in the mobile area navigation', () => {
    assert.deepEqual(mobileLayoutNavigationItems(true), [
        { label: 'Completo', href: '/', icon: '☷' },
    ]);
});

test('mobile-only accounts keep their overview, purchases, and trips shortcuts', () => {
    assert.deepEqual(mobileLayoutNavigationItems(false), [
        { label: 'Visão geral', href: '/mobile', icon: '⌂' },
        { label: 'Compras', href: '/mobile/compras', icon: 'R$' },
        { label: 'Viagens', href: '/mobile/viagens', icon: '✈' },
    ]);
});
