import { within } from '@testing-library/react';
import { expect } from 'vite-plus/test';

/**
 * Harapan keadaan kosong tabel (D-273) yang sama untuk semua tabel `ui/table`: tabel tidak hilang, judul semua kolom
 * tetap ada, tepat satu baris isi, dan sel pesan menjangkau semua kolom.
 */
export function expectEmptyTable(
    table: HTMLElement,
    columnCount: number,
    emptyTestId: string,
    message: string,
): void {
    expect(table.tagName).toBe('TABLE');
    expect(within(table).getAllByRole('columnheader')).toHaveLength(
        columnCount,
    );
    expect(table.querySelectorAll('tbody tr')).toHaveLength(1);

    const text = table.querySelector(`tbody td [data-test="${emptyTestId}"]`);

    expect(text?.textContent).toBe(message);
    expect(text?.closest('td')?.getAttribute('colspan')).toBe(
        String(columnCount),
    );
}
