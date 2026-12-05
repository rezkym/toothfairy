import { usePage } from '@inertiajs/react';

/** Merek kerangka publik: hanya teks nama klinik dari shared prop `name`, tanpa ikon [D-46, D-281]. Boleh turun ke baris kedua, tidak dipotong. */
export default function AppLogo() {
    const { name } = usePage().props;

    return <span className="text-sm leading-tight font-semibold">{name}</span>;
}
