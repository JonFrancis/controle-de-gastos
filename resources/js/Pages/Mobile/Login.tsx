import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InstallMobileApp from '../../Components/InstallMobileApp';

type Props = { accountsConfigured: boolean; hasSnapshot: boolean; desktopMode?: boolean };
type LoginData = { username: string; password: string; remember: boolean };

export default function Login({ accountsConfigured, hasSnapshot, desktopMode = false }: Props) {
    const form = useForm<LoginData>({ username: '', password: '', remember: false });
    const [requestError, setRequestError] = useState<string | null>(null);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setRequestError(null);
        form.post(desktopMode ? '/desktop/login' : '/mobile/login', {
            onFinish: () => form.reset('password'),
            onHttpException: (response) => {
                setRequestError(response.status === 419
                    ? 'A sessão expirou. Atualize a página e tente entrar novamente.'
                    : 'O servidor não conseguiu processar o acesso. Tente novamente e, se o erro continuar, avise o titular.');

                return false;
            },
            onNetworkError: () => {
                setRequestError('Não foi possível conectar ao servidor. Confira se o Tailscale está conectado e tente novamente.');

                return false;
            },
        });
    };

    return <>
        <Head title={desktopMode ? 'Entrar no computador' : 'Entrar no celular'}><meta name="theme-color" content="#151a15" /><link rel="manifest" href="/manifest.webmanifest" /><link rel="apple-touch-icon" href="/icons/mobile-app-192.png" /></Head>
        <main className="dashboard-dark flex min-h-[100dvh] items-center justify-center bg-[#f6f1e8] px-5 py-10 text-[#302b24]">
            <div className="w-full max-w-sm">
                <div className="text-center"><span className="mx-auto grid h-16 w-16 place-items-center rounded-3xl bg-[#3BD936] text-xl font-black text-[#17351e] shadow-[0_8px_18px_rgba(59,217,54,0.2)]">CG</span><p className="mt-5 text-sm font-medium text-[#4F844D]">Controle de Gastos</p><h1 className="mt-1 font-serif text-3xl font-semibold">Entrar</h1><p className="mt-2 text-sm text-[#766b5d]">{desktopMode ? 'Acesse o controle de gastos no computador.' : 'Acesse seu controle de gastos no celular.'}</p></div>
                {!accountsConfigured ? <div role="status" className="mt-8 rounded-3xl border border-[#d97b36]/20 bg-[#35281f] p-5 text-sm leading-6 text-[#efaa71]">Configure os dois acessos na tela <strong>Acesso pelo celular</strong> do aplicativo no computador.</div> : <form onSubmit={submit} className="mt-8 space-y-4 rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] p-5 shadow-[0_12px_30px_rgba(65,48,34,0.06)]">
                    {!hasSnapshot && <p className="rounded-2xl bg-[#f1ebdf] px-4 py-3 text-xs leading-5 text-[#766b5d]">Aguardando a primeira sincronização do computador. Tente entrar novamente em alguns instantes.</p>}
                    <label className="block text-sm font-medium">Login<input autoComplete="username" autoCapitalize="none" autoCorrect="off" required value={form.data.username} onChange={(event) => form.setData('username', event.target.value)} className="mt-1.5 w-full rounded-xl border border-white/10 bg-[#20271f] px-3 py-3 text-[#e8e5d8] outline-none focus:border-[#3BD936]" /></label>
                    <label className="block text-sm font-medium">Senha<input autoComplete="current-password" required type="password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} className="mt-1.5 w-full rounded-xl border border-white/10 bg-[#20271f] px-3 py-3 text-[#e8e5d8] outline-none focus:border-[#3BD936]" /></label>
                    <label className="flex min-h-11 items-center gap-3 text-sm text-[#d1b99f]"><input type="checkbox" checked={form.data.remember} onChange={(event) => form.setData('remember', event.target.checked)} className="h-4 w-4 rounded border-white/20 accent-[#3BD936] focus:ring-[#3BD936]" />Manter conectado neste dispositivo</label>
                    {form.errors.username && <p role="alert" className="text-sm text-rose-300">{form.errors.username}</p>}
                    {form.errors.password && <p role="alert" className="text-sm text-rose-300">{form.errors.password}</p>}
                    {form.errors.remember && <p role="alert" className="text-sm text-rose-300">{form.errors.remember}</p>}
                    {requestError && <p role="alert" className="rounded-xl border border-rose-300/20 bg-rose-300/10 px-4 py-3 text-sm text-rose-200">{requestError}</p>}
                    <button disabled={form.processing} className="min-h-11 w-full rounded-xl bg-[#3BD936] px-4 py-3 text-sm font-bold text-[#17351e] transition hover:brightness-95 disabled:opacity-60">{form.processing ? 'Entrando…' : 'Entrar'}</button>
                </form>}
                {!desktopMode && <div className="mt-5"><InstallMobileApp /></div>}
                <p className="mt-5 text-center text-xs text-[#8b8072]">Acesso privado pela rede Tailscale.</p>
            </div>
        </main>
    </>;
}
