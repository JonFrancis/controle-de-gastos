import { Form, Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import InstallMobileApp from './InstallMobileApp';

export default function MobileLayout({ children }: { children: ReactNode }) {
    const { url } = usePage();
    const pathname = url.split('?')[0];

    return <div className="dashboard-dark min-h-screen bg-[#f6f1e8] text-[#302b24]">
        <Head>
            <meta name="theme-color" content="#151a15" />
            <meta name="apple-mobile-web-app-capable" content="yes" />
            <meta name="apple-mobile-web-app-title" content="Gastos" />
            <link rel="manifest" href="/manifest.webmanifest" />
            <link rel="apple-touch-icon" href="/icons/mobile-app-192.png" />
        </Head>
        <header className="sticky top-0 z-20 border-b border-white/10 bg-[#151a15]/95 px-5 py-3 backdrop-blur">
            <div className="mx-auto flex max-w-xl items-center justify-between gap-3">
                <Link href="/mobile" className="flex min-w-0 items-center gap-3" aria-label="Controle de Gastos — visão geral">
                    <span className="grid h-10 w-10 shrink-0 place-items-center rounded-2xl bg-[#3BD936] font-black text-[#17351e]">CG</span>
                    <span className="min-w-0"><span className="block font-semibold leading-tight text-[#e8e5d8]">Controle de Gastos</span><span className="block truncate text-xs text-[#aaa392]">visão geral, compras e viagens</span></span>
                </Link>
                <Form action="/mobile/logout" method="post">
                    <button type="submit" className="min-h-11 rounded-xl px-3 py-2 text-sm font-semibold text-[#aaa392] hover:bg-white/5 hover:text-[#e8e5d8]" aria-label="Sair">Sair</button>
                </Form>
            </div>
        </header>
        <main className="mx-auto min-h-[calc(100dvh-9rem)] max-w-xl px-5 pb-28 pt-5"><div className="mb-4"><InstallMobileApp /></div>{children}</main>
        <nav aria-label="Navegação principal" className="fixed inset-x-0 bottom-0 z-30 border-t border-white/10 bg-[#151a15]/95 px-3 pb-[max(env(safe-area-inset-bottom),0.5rem)] pt-2 shadow-[0_-10px_28px_rgba(0,0,0,0.35)] backdrop-blur">
            <div className="mx-auto grid max-w-xl grid-cols-3 gap-2">
                <Link href="/mobile" aria-current={pathname === '/mobile' ? 'page' : undefined} className={`flex min-h-14 flex-col items-center justify-center rounded-2xl text-xs font-semibold ${pathname === '/mobile' ? 'bg-[#293429] text-[#a8d29b]' : 'text-[#aaa392]'}`}>
                    <span aria-hidden="true" className="text-lg leading-5">⌂</span>Visão geral
                </Link>
                <Link href="/mobile/compras" aria-current={pathname === '/mobile/compras' ? 'page' : undefined} className={`flex min-h-14 flex-col items-center justify-center rounded-2xl text-xs font-semibold ${pathname === '/mobile/compras' ? 'bg-[#293429] text-[#a8d29b]' : 'text-[#aaa392]'}`}>
                    <span aria-hidden="true" className="text-lg leading-5">R$</span>Compras
                </Link>
                <Link href="/mobile/viagens" aria-current={pathname === '/mobile/viagens' ? 'page' : undefined} className={`flex min-h-14 flex-col items-center justify-center rounded-2xl text-xs font-semibold ${pathname === '/mobile/viagens' ? 'bg-[#293429] text-[#a8d29b]' : 'text-[#aaa392]'}`}>
                    <span aria-hidden="true" className="text-lg leading-5">✈</span>Viagens
                </Link>
            </div>
        </nav>
    </div>;
}
