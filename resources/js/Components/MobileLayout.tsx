import { Form, Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import InstallMobileApp from './InstallMobileApp';

export default function MobileLayout({ children }: { children: ReactNode }) {
    const { url, props } = usePage<{ mobileRole?: string | null }>();
    const pathname = url.split('?')[0];
    const canAccessFullWorkspace = props.mobileRole === 'owner' || props.mobileRole === 'standalone';

    return <div className="min-h-screen bg-[#f6f1e8] text-[#302b24]">
        <Head>
            <meta name="theme-color" content="#3BD936" />
            <meta name="apple-mobile-web-app-capable" content="yes" />
            <meta name="apple-mobile-web-app-title" content="Gastos" />
            <link rel="manifest" href="/manifest.webmanifest" />
            <link rel="apple-touch-icon" href="/icons/mobile-app-192.png" />
        </Head>
        <header className="sticky top-0 z-20 border-b border-[#594c43]/10 bg-[#f6f1e8]/95 px-5 py-3 backdrop-blur">
            <div className="mx-auto flex max-w-xl items-center justify-between gap-3">
                <Link href="/mobile" className="flex min-w-0 items-center gap-3" aria-label="Controle de Gastos — visão geral">
                    <span className="grid h-10 w-10 shrink-0 place-items-center rounded-2xl bg-[#3BD936] font-black text-[#17351e]">CG</span>
                    <span className="min-w-0"><span className="block font-semibold leading-tight">Controle de Gastos</span><span className="block truncate text-xs text-[#766b5d]">visão geral, compras e viagens</span></span>
                </Link>
                <Form action="/mobile/logout" method="post">
                    <button type="submit" className="rounded-xl px-3 py-2 text-sm font-semibold text-[#766b5d] hover:bg-white" aria-label="Sair">Sair</button>
                </Form>
            </div>
        </header>
        <main className="mx-auto min-h-[calc(100dvh-9rem)] max-w-xl px-5 pb-28 pt-5"><div className="mb-4"><InstallMobileApp /></div>{children}</main>
        <nav aria-label="Navegação principal" className="fixed inset-x-0 bottom-0 z-30 border-t border-[#594c43]/10 bg-[#fffdf8]/95 px-5 pb-[max(env(safe-area-inset-bottom),0.65rem)] pt-2 shadow-[0_-10px_28px_rgba(65,48,34,0.08)] backdrop-blur">
            <div className={`mx-auto grid max-w-xl ${canAccessFullWorkspace ? 'grid-cols-4' : 'grid-cols-3'} gap-2`}>
                <Link href="/mobile" aria-current={pathname === '/mobile' ? 'page' : undefined} className={`flex min-h-14 flex-col items-center justify-center rounded-2xl text-xs font-semibold ${pathname === '/mobile' ? 'bg-[#e0edd9] text-[#24452b]' : 'text-[#766b5d]'}`}>
                    <span aria-hidden="true" className="text-lg leading-5">⌂</span>Visão geral
                </Link>
                <Link href="/mobile/compras" aria-current={pathname === '/mobile/compras' ? 'page' : undefined} className={`flex min-h-14 flex-col items-center justify-center rounded-2xl text-xs font-semibold ${pathname === '/mobile/compras' ? 'bg-[#e0edd9] text-[#24452b]' : 'text-[#766b5d]'}`}>
                    <span aria-hidden="true" className="text-lg leading-5">R$</span>Compras
                </Link>
                <Link href="/mobile/viagens" aria-current={pathname === '/mobile/viagens' ? 'page' : undefined} className={`flex min-h-14 flex-col items-center justify-center rounded-2xl text-xs font-semibold ${pathname === '/mobile/viagens' ? 'bg-[#e0edd9] text-[#24452b]' : 'text-[#766b5d]'}`}>
                    <span aria-hidden="true" className="text-lg leading-5">✈</span>Viagens
                </Link>
                {canAccessFullWorkspace && <Link href="/" className="flex min-h-14 flex-col items-center justify-center rounded-2xl text-xs font-semibold text-[#766b5d]" aria-label="Abrir todas as funcionalidades">
                    <span aria-hidden="true" className="text-lg leading-5">☷</span>Completo
                </Link>}
            </div>
        </nav>
    </div>;
}
