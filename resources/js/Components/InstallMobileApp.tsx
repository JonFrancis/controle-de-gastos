import { useEffect, useState } from 'react';

type InstallPrompt = Event & { prompt: () => Promise<void>; userChoice: Promise<{ outcome: string }> };

export default function InstallMobileApp() {
    const [prompt, setPrompt] = useState<InstallPrompt | null>(null);
    const [instructions, setInstructions] = useState(false);
    const [installed, setInstalled] = useState(false);

    useEffect(() => {
        setInstalled(window.matchMedia('(display-mode: standalone)').matches);
        if ('serviceWorker' in navigator) void navigator.serviceWorker.register('/mobile-sw.js', { scope: '/' });
        const onPrompt = (event: Event) => { event.preventDefault(); setPrompt(event as InstallPrompt); };
        const onInstalled = () => { setInstalled(true); setPrompt(null); setInstructions(false); };
        window.addEventListener('beforeinstallprompt', onPrompt);
        window.addEventListener('appinstalled', onInstalled);
        return () => { window.removeEventListener('beforeinstallprompt', onPrompt); window.removeEventListener('appinstalled', onInstalled); };
    }, []);

    if (installed) return null;

    const install = async () => {
        if (!prompt) { setInstructions(true); return; }
        await prompt.prompt();
        await prompt.userChoice;
        setPrompt(null);
    };

    return <div className="rounded-2xl border border-[#594c43]/10 bg-[#fffdf8] p-3 text-center text-sm">
        <button type="button" onClick={() => void install()} className="font-semibold text-[#24452b] underline underline-offset-4">Instalar app</button>
        {instructions && <p className="mt-2 text-[#594c43]">No navegador, abra o menu ⋮ e toque em “Instalar app” ou “Adicionar à tela inicial”.</p>}
    </div>;
}
