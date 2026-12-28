import { Head } from '@inertiajs/react';
import { useState } from 'react';
import TripManager from '../../Components/TripManager';
import type { TripManagerProps } from '../../Components/TripManager';

export default function MobileTrips(props: TripManagerProps) {
    const [hasSelectedTrip, setHasSelectedTrip] = useState(false);

    return <>
        <Head title="Viagens" />
        {!hasSelectedTrip && <header className="mb-5">

            <h1 className="mt-1 text-3xl font-bold tracking-tight text-[#263b2b]">Viagens</h1>

        </header>}
        <TripManager {...props} presentation="selectable" onTripSelectionChange={setHasSelectedTrip} />
    </>;
}
