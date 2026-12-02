import { LottieLight } from 'lottie-react';
import emptyTableAnimation from '@/assets/lottie/empty-table.json';

/** Animasi dekoratif di atas kalimat kosong Data Table (D-305); aset lokal, renderer svg tanpa `eval` (`LottieLight`), dimuat lazy oleh `DataTable`. */
export default function DataTableEmptyAnimation() {
    return (
        <div
            aria-hidden
            data-slot="table-empty-animation"
            className="size-28 md:size-36"
        >
            <LottieLight src={emptyTableAnimation} loop autoplay />
        </div>
    );
}
