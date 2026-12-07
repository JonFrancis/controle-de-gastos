import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InstallMobileApp from '../../Components/InstallMobileApp';

type Props = { accountsConfigured: boolean; hasSnapshot: boolean; desktopMode?: boolean };
type LoginData = { username: string; password: string };

export default function Login({ accountsConfigured, hasSnapshot, desktopMode = false }: Props) {
    const form = useForm<LoginData>({ username: '', password: '' });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(desktopMode ? '/desktop/login' : '/mobile/login', { onFinish: () => form.reset('password') });
    };

    return <>
        <Head title={desktopMode ? 'Entrar no computador' : 'Entrar no celular'}><meta name="theme-color" content="#3BD936" /><link rel="manifest" href="/manifest.webmanifest" /><link rel="apple-touch-icon" href="/icons/mobile-app-192.png" /></Head>
        <main className="flex min-h-[100dvh] items-center justify-center bg-[#f6f1e8] px-5 py-10 text-[#302b24]">
            <div className="w-full max-w-sm">
                <div className="text-center"><span className="mx-auto grid h-16 w-16 place-items-center rounded-3xl bg-[#3BD936] text-xl font-black text-[#17351e] shadow-[0_8px_18px_rgba(59,217,54,0.2)]">CG</span><p className="mt-5 text-sm font-medium text-[#4F844D]">Controle de Gastos</p><h1 className="mt-1 font-serif text-3xl font-semibold">Entrar</h1><p className="mt-2 text-sm text-[#766b5d]">Visão geral e compras, no seu celular.</p></div>
                {!accountsConfigured ? <div role="status" className="mt-8 rounded-3xl border border-[#d97b36]/20 bg-[#fff8ed] p-5 text-sm leading-6 text-[#76502e]">Configure os dois acessos na tela <strong>Acesso pelo celular</strong> do aplicativo no computador.</div> : <form onSubmit={submit} className="mt-8 space-y-4 rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] p-5 shadow-[0_12px_30px_rgba(65,48,34,0.06)]">
                    {!hasSnapshot && <p className="rounded-2xl bg-[#f1ebdf] px-4 py-3 text-xs leading-5 text-[#766b5d]">Aguardando a primeira sincronização do computador. Tente entrar novamente em alguns instantes.</p>}
                    <label className="block text-sm font-medium">Login<input autoComplete="username" autoCapitalize="none" autoCorrect="off" required value={form.data.username} onChange={(event) => form.setData('username', event.target.value)} className="mt-1.5 w-full rounded-xl border border-[#594c43]/15 bg-white px-3 py-3 outline-none focus:border-[#4F844D]" /></label>
                    <label className="block text-sm font-medium">Senha<input autoComplete="current-password" required type="password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} className="mt-1.5 w-full rounded-xl border border-[#594c43]/15 bg-white px-3 py-3 outline-none focus:border-[#4F844D]" /></label>
                    {form.errors.username && <p role="alert" className="text-sm text-rose-700">{form.errors.username}</p>}
                    {form.errors.password && <p role="alert" className="text-sm text-rose-700">{form.errors.password}</p>}
                    <button disabled={form.processing} className="w-full rounded-xl bg-[#24452b] px-4 py-3 text-sm font-bold text-white transition hover:bg-[#315b37] disabled:opacity-60">{form.processing ? 'Entrando…' : 'Entrar'}</button>
                </form>}
                {!desktopMode && <div className="mt-5"><InstallMobileApp /></div>}
                <p className="mt-5 text-center text-xs text-[#8b8072]">Acesso privado pela rede Tailscale.</p>
            </div>
        </main>
    </>;
}
