import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';

type ParticipantOption = { id: number; name: string };
type Account = { name: string; username: string; password: string; password_confirmation: string };
type FormData = { owner: Account; participant: Account & { participant_id: string }; mobile_sync_url: string };
type Props = { owner: { name: string; username: string } | null; participantAccount: { name: string; username: string; participantId: number | null } | null; participants: ParticipantOption[]; suggestedParticipantId: number | null; mobileSyncUrl: string; flash?: { success?: string; warning?: string } };

const inputClass = 'mt-1.5 w-full rounded-xl border border-[#594c43]/15 bg-white px-3 py-3 text-sm text-[#1b1712] placeholder:text-[#665d52] outline-none focus:border-[#4F844D]';

function PasswordFields({ label, data, setData, errors }: { label: string; data: Account; setData: (field: 'password' | 'password_confirmation', value: string) => void; errors: Record<string, string | undefined> }) {
    return <div className="mt-4 grid gap-3 sm:grid-cols-2">
        <label className="block text-sm font-medium">{label}<input type="password" autoComplete="new-password" minLength={12} value={data.password} onChange={(event) => setData('password', event.target.value)} className={inputClass} placeholder="Mínimo de 12 caracteres" />{errors.password && <span className="mt-1 block text-xs text-rose-700">{errors.password}</span>}</label>
        <label className="block text-sm font-medium">Confirmar senha<input type="password" autoComplete="new-password" minLength={12} value={data.password_confirmation} onChange={(event) => setData('password_confirmation', event.target.value)} className={inputClass} placeholder="Repita a senha" />{errors.password_confirmation && <span className="mt-1 block text-xs text-rose-700">{errors.password_confirmation}</span>}</label>
    </div>;
}

export default function MobileAccess({ owner, participantAccount, participants, suggestedParticipantId, mobileSyncUrl, flash }: Props) {
    const form = useForm<FormData>({
        owner: { name: owner?.name ?? 'Você', username: owner?.username ?? '', password: '', password_confirmation: '' },
        participant: { name: participantAccount?.name ?? 'Suzy', username: participantAccount?.username ?? 'suzy', participant_id: String(participantAccount?.participantId ?? suggestedParticipantId ?? ''), password: '', password_confirmation: '' },
        mobile_sync_url: mobileSyncUrl,
    });
    const [requestError, setRequestError] = useState<string | null>(null);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setRequestError(null);
        form.put('/settings/mobile-access', {
            onSuccess: () => form.setData({
                ...form.data,
                owner: { ...form.data.owner, password: '', password_confirmation: '' },
                participant: { ...form.data.participant, password: '', password_confirmation: '' },
            }),
            onHttpException: (response) => {
                setRequestError(response.status === 419
                    ? 'A sessão expirou. Atualize a página antes de salvar os acessos novamente.'
                    : 'Não foi possível concluir a atualização dos acessos. Confira a conexão e tente novamente.');

                return false;
            },
            onNetworkError: () => {
                setRequestError('A conexão foi interrompida antes de confirmar a atualização. Recarregue a tela para conferir o estado dos acessos antes de tentar novamente.');

                return false;
            },
        });
    };

    return <>
        <Head title="Acesso pelo celular" />
        <main className="min-h-screen bg-[#f6f1e8] px-5 py-6 text-[#302b24] sm:px-8 lg:px-12 lg:py-10">
            <div className="mx-auto max-w-4xl">
                <Link href="/settings/catalogs" className="text-sm font-semibold text-[#4F844D]">← Configurações</Link>
                <header className="mt-6"><p className="text-sm font-medium text-[#4F844D]">Acesso remoto</p><h1 className="mt-1 text-3xl font-bold tracking-tight">Acesso pelo celular</h1><p className="mt-2 max-w-2xl text-sm leading-6 text-[#766b5d]">Crie os dois logins e vincule a conta da Suzy ao cadastro dela. O celular terá as abas Visão geral e Compras, somente para consulta.</p></header>
                {flash?.success && <p role="status" className="mt-5 rounded-2xl border border-[#4F844D]/20 bg-[#e6efdf] px-4 py-3 text-sm leading-6 text-[#315b37]">{flash.success}</p>}
                {flash?.warning && <p role="alert" className="mt-5 rounded-2xl border border-[#d97b36]/20 bg-[#fff8ed] px-4 py-3 text-sm leading-6 text-[#76502e]">{flash.warning}</p>}
                {requestError && <p role="alert" className="mt-5 rounded-2xl border border-rose-600/20 bg-rose-50 px-4 py-3 text-sm leading-6 text-rose-800">{requestError}</p>}
                <form onSubmit={submit} className="mt-7 space-y-5">
                    <section className="rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] p-5 shadow-sm sm:p-6">
                        <h2 className="text-lg font-bold">Seu acesso · visão geral</h2><p className="mt-1 text-sm text-[#766b5d]">Este login vê todos os valores e compras.</p>
                        <div className="mt-4 grid gap-3 sm:grid-cols-2"><label className="text-sm font-medium">Nome exibido<input required maxLength={100} value={form.data.owner.name} onChange={(event) => form.setData('owner', { ...form.data.owner, name: event.target.value })} className={inputClass} />{form.errors['owner.name'] && <span className="mt-1 block text-xs text-rose-700">{form.errors['owner.name']}</span>}</label><label className="text-sm font-medium">Login<input required minLength={2} maxLength={50} autoCapitalize="none" value={form.data.owner.username} onChange={(event) => form.setData('owner', { ...form.data.owner, username: event.target.value })} className={inputClass} />{form.errors['owner.username'] && <span className="mt-1 block text-xs text-rose-700">{form.errors['owner.username']}</span>}</label></div>
                        <PasswordFields label="Senha nova ou atualizada" data={form.data.owner} setData={(field, value) => form.setData('owner', { ...form.data.owner, [field]: value })} errors={{ password: form.errors['owner.password'], password_confirmation: form.errors['owner.password_confirmation'] }} />
                    </section>
                    <section className="rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] p-5 shadow-sm sm:p-6">
                        <h2 className="text-lg font-bold">Suzy · compras vinculadas a ela</h2><p className="mt-1 text-sm text-[#766b5d]">A tela dela mostra o valor da parte dela nas compras compartilhadas.</p>
                        <div className="mt-4 grid gap-3 sm:grid-cols-2"><label className="text-sm font-medium">Nome exibido<input required maxLength={100} value={form.data.participant.name} onChange={(event) => form.setData('participant', { ...form.data.participant, name: event.target.value })} className={inputClass} />{form.errors['participant.name'] && <span className="mt-1 block text-xs text-rose-700">{form.errors['participant.name']}</span>}</label><label className="text-sm font-medium">Login<input required minLength={2} maxLength={50} autoCapitalize="none" value={form.data.participant.username} onChange={(event) => form.setData('participant', { ...form.data.participant, username: event.target.value })} className={inputClass} />{form.errors['participant.username'] && <span className="mt-1 block text-xs text-rose-700">{form.errors['participant.username']}</span>}</label></div>
                        <label className="mt-3 block text-sm font-medium">Pessoa cadastrada no Gastos<select required value={form.data.participant.participant_id} onChange={(event) => form.setData('participant', { ...form.data.participant, participant_id: event.target.value })} className={inputClass}><option value="">Selecione o cadastro da Suzy</option>{participants.map((person) => <option key={person.id} value={person.id}>{person.name}</option>)}</select>{form.errors['participant.participant_id'] && <span className="mt-1 block text-xs text-rose-700">{form.errors['participant.participant_id']}</span>}{participants.length === 0 && <span className="mt-1 block text-xs text-[#8b8072]">Cadastre uma pessoa em Configurações → Cadastros básicos antes de salvar.</span>}</label>
                        <PasswordFields label="Senha nova ou atualizada" data={form.data.participant} setData={(field, value) => form.setData('participant', { ...form.data.participant, [field]: value })} errors={{ password: form.errors['participant.password'], password_confirmation: form.errors['participant.password_confirmation'] }} />
                    </section>
                    <section className="rounded-3xl border border-[#594c43]/10 bg-[#fffdf8] p-5 shadow-sm sm:p-6">
                        <h2 className="text-lg font-bold">Sincronização privada</h2><p className="mt-1 text-sm leading-6 text-[#766b5d]">O computador envia uma cópia protegida do banco para o servidor pela rede Tailscale. Configure o mesmo endereço do aplicativo móvel do servidor.</p><label className="mt-4 block text-sm font-medium">Endereço do servidor<input required type="url" value={form.data.mobile_sync_url} onChange={(event) => form.setData('mobile_sync_url', event.target.value)} className={inputClass} />{form.errors.mobile_sync_url && <span className="mt-1 block text-xs text-rose-700">{form.errors.mobile_sync_url}</span>}</label><p className="mt-2 text-xs text-[#8b8072]">O aplicativo atualiza a cópia após mudanças feitas no PC e ao abrir a visão geral.</p>
                    </section>
                    {form.errors.owner && <p role="alert" className="text-sm text-rose-700">{form.errors.owner}</p>}
                    <div className="flex items-center justify-between gap-3"><p className="text-xs text-[#8b8072]">Senhas com pelo menos 12 caracteres.</p><button disabled={form.processing} className="rounded-xl bg-[#24452b] px-5 py-3 text-sm font-bold text-white disabled:opacity-60">{form.processing ? 'Salvando…' : 'Salvar acessos'}</button></div>
                </form>
            </div>
        </main>
    </>;
}
