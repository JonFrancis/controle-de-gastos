import { Head } from '@inertiajs/react';
import { useState } from 'react';
import TripManager from '../Components/TripManager';
import type { TripManagerProps } from '../Components/TripManager';

export default function Trips(props: TripManagerProps) {
    const [hasSelectedTrip, setHasSelectedTrip] = useState(false);

    return <>
        <Head title="Viagens" />
        {!hasSelectedTrip && <header className="mb-5">
            <p className="text-sm font-medium text-[#4F844D]">Gastos compartilhados</p>
            <h1 className="mt-1 font-serif text-3xl font-semibold tracking-tight text-[#263b2b]">Viagens</h1>
            <p className="mt-1 text-sm text-[#766b5d]">Acompanhe o que foi gasto e quanto falta reembolsar.</p>
        </header>}
        <TripManager {...props} presentation="selectable" onTripSelectionChange={setHasSelectedTrip} />
    </>;
}
