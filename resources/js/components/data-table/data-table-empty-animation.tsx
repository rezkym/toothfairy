import { Lottie } from 'lottie-react';
import emptyTableAnimation from '@/assets/lottie/empty-table.json';

/** Animasi dekoratif di atas kalimat kosong Data Table (D-305); aset lokal, dimuat lazy oleh `DataTable`. */
export default function DataTableEmptyAnimation() {
    return (
        <div
            aria-hidden
            data-slot="table-empty-animation"
            className="mx-auto size-28 md:size-36"
        >
            <Lottie src={emptyTableAnimation} loop autoplay />
        </div>
    );
}
