export const SELECTED_BAR_LABEL = 'Aksi untuk baris yang dipilih';

export const selectedCountText = (count: number): string => `${count} dipilih`;

/** Satu aksi massal untuk baris terpilih (D-271): teks bilah, teks dialog konfirmasi, dan alamat tujuan. */
export type SelectedAction = {
    buttonLabel: string;
    title: (count: number) => string;
    description: string;
    confirmLabel: string;
    confirmVariant: 'default' | 'destructive';
    url: string;
};
