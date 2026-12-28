type Props = {
    name: string;
};

export default function ApplicationNavigationIcon({ name }: Props) {
    if (name === 'travel') {
        return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" className="h-5 w-5" aria-hidden="true">
            <rect x="3" y="7" width="18" height="14" rx="2" />
            <path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 12h18M9 12v2m6-2v2" />
        </svg>;
    }

    if (name === 'settings') {
        return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" className="h-5 w-5" aria-hidden="true">
            <path d="M10.4 3.5h3.2l.55 2.1a7.4 7.4 0 0 1 1.55.9l2.05-.7 1.6 2.8-1.5 1.55c.12.6.12 1.2 0 1.8l1.5 1.55-1.6 2.8-2.05-.7a7.4 7.4 0 0 1-1.55.9l-.55 2.1h-3.2l-.55-2.1a7.4 7.4 0 0 1-1.55-.9l-2.05.7-1.6-2.8 1.5-1.55a5.6 5.6 0 0 1 0-1.8l-1.5-1.55 1.6-2.8 2.05.7a7.4 7.4 0 0 1 1.55-.9l.55-2.1Z" />
            <circle cx="12" cy="11.05" r="2.4" />
        </svg>;
    }

    return <span>{name}</span>;
}
