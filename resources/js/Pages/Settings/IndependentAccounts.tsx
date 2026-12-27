import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';

type Account = { name: string; username: string; workspaceName: string | null };
type Props = { accounts: Account[]; flash?: { success?: string } };

const inputClass = 'mt-1.5 w-full rounded-xl border border-[#594c43]/15 bg-white px-3 py-3 text-sm text-[#1b1712] outline-none focus:border-[#4F844D]';

export default function IndependentAccounts({ accounts, flash }: Props) {
    const form = useForm({ name: '', username: '', password: '', password_confirmation: '' });
    const [requestError, setRequestError] = useState<string | null>(null);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setRequestError(null);
        form.post('/settings/independent-accounts', {
            onSuccess: () => form.reset(),
            onHttpException: () => {
                setRequestError('Não foi possível criar a conta. Confira a conexão e tente novamente.');

                return false;
            },
            onNetworkError: () => {
                setRequestError('A conexão caiu antes de confirmar a criação. Atualize a página para conferir se a conta foi criada.');

                return false;
            },
        });
    };

    return <>
        <Head title="Contas independentes" />
        <main className="min-h-screen bg-[#f6f1e8] px-5 py-6 text-[#302b24] sm:px-8 lg:px-12 lg:py-10">
            <div className="mx-auto max-w-4xl">
                <Link href="/settings/catalogs" className="text-sm font-semibold text-[#4F844D]">← Configurações</Link>
                <header className="mt-6">
                    <p className="text-sm font-medium text-[#4F844D]">Acesso de outra pessoa</p>
                    <h1 className="mt-1 text-3xl font-bold tracking-tight">Contas independentes</h1>
                    <p className="mt-2 max-w-2xl text-sm leading-6 text-[#766b5d]">Cada conta terá compras, categorias, viagens, relatórios e backups próprios. A pessoa entra com o mesmo login no computador e no celular.</p>
                </header>

                {flash?.success && <p role="status" className="mt-5 rounded-2xl border border-[#4F844D]/20 bg-[#e6efdf] px-4 py-3 text-sm leading-6 text-[#315b37]">{flash.success}</p>}
                {requestError && <p role="alert" className="mt-5 rounded-2xl border border-rose-600/20 bg-rose-50 px-4 py-3 text-sm leading-6 text-rose-800">{requestError}</p>}

                <section className="mt-7 rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] p-5 shadow-sm sm:p-6">
                    <h2 className="text-lg font-bold">Criar conta</h2>
                    <p className="mt-1 text-sm leading-6 text-[#766b5d]">O banco privado dessa pessoa é criado separado do seu. Senha mínima de 12 caracteres.</p>
                    <form onSubmit={submit} className="mt-5 space-y-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="text-sm font-medium">Nome exibido<input required maxLength={100} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} className={inputClass} />{form.errors.name && <span className="mt-1 block text-xs text-rose-700">{form.errors.name}</span>}</label>
                            <label className="text-sm font-medium">Login<input required minLength={2} maxLength={50} autoCapitalize="none" autoCorrect="off" value={form.data.username} onChange={(event) => form.setData('username', event.target.value)} className={inputClass} />{form.errors.username && <span className="mt-1 block text-xs text-rose-700">{form.errors.username}</span>}</label>
                            <label className="text-sm font-medium">Senha<input required minLength={12} type="password" autoComplete="new-password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} className={inputClass} />{form.errors.password && <span className="mt-1 block text-xs text-rose-700">{form.errors.password}</span>}</label>
                            <label className="text-sm font-medium">Confirmar senha<input required minLength={12} type="password" autoComplete="new-password" value={form.data.password_confirmation} onChange={(event) => form.setData('password_confirmation', event.target.value)} className={inputClass} />{form.errors.password_confirmation && <span className="mt-1 block text-xs text-rose-700">{form.errors.password_confirmation}</span>}</label>
                        </div>
                        {form.errors.workspace && <p role="alert" className="text-sm text-rose-700">{form.errors.workspace}</p>}
                        <div className="flex justify-end"><button disabled={form.processing} className="rounded-xl bg-[#24452b] px-5 py-3 text-sm font-bold text-white disabled:opacity-60">{form.processing ? 'Criando…' : 'Criar conta independente'}</button></div>
                    </form>
                </section>

                <section className="mt-7">
                    <h2 className="mb-3 text-lg font-bold">Contas criadas</h2>
                    <div className="overflow-hidden rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] shadow-sm">
                        {accounts.length === 0 && <p className="px-5 py-8 text-center text-sm text-[#8b8072]">Ainda não há contas independentes.</p>}
                        {accounts.map((account, index) => <article key={account.username} className={`px-4 py-4 ${index > 0 ? 'border-t border-[#594c43]/[0.08]' : ''}`}>
                            <p className="font-semibold">{account.name}</p>
                            <p className="mt-1 text-sm text-[#766b5d]">Login: {account.username} · espaço: {account.workspaceName ?? 'privado'}</p>
                        </article>)}
                    </div>
                </section>
            </div>
        </main>
    </>;
}
