import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { ChangeRequestAlerts } from '@/components/visits/change-request-alerts';

// Harapan: domains/06-clinical-records/ui.md §2.1 baris `staff/visits/show` (asisten tanpa delegasi: alert info "Perubahan perlu persetujuan dokter";
// konflik versi → alert danger), design/04-components/02-cards-alerts-badges.md §3 (info `role="status"`, danger `role="alert"`), kontrak D-176
// (`latestChangeRequest`; danger hanya bila status `conflict`, teks lang `change_request_conflict_notification`), teks
// D-177 a1/a4 (titik ditambah; judul "Permintaan perubahan konflik").
afterEach(() => cleanup());

function byTest(id: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`);
}

describe('ChangeRequestAlerts (D-176, D-177)', () => {
    it('info "Perubahan perlu persetujuan dokter." bila showInfo', () => {
        render(
            <ChangeRequestAlerts
                showInfo
                latestChangeRequest={null}
                patientName="Siti Aminah"
            />,
        );

        expect(byTest('request-change-info')?.textContent).toBe(
            'Perubahan perlu persetujuan dokter.',
        );
        expect(byTest('request-change-info')?.getAttribute('role')).toBe(
            'status',
        );
        expect(byTest('change-request-conflict-alert')).toBeNull();
    });

    it('konflik: alert danger berjudul + teks konflik dengan nama pasien', () => {
        render(
            <ChangeRequestAlerts
                showInfo={false}
                latestChangeRequest={{
                    id: 3,
                    status: 'conflict',
                    status_label: 'Konflik',
                }}
                patientName="Siti Aminah"
            />,
        );

        const alert = byTest('change-request-conflict-alert');
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(alert?.textContent).toContain('Permintaan perubahan konflik');
        expect(alert?.textContent).toContain(
            'Permintaan perubahan catatan medis untuk Siti Aminah mengalami konflik. Silakan ajukan ulang berdasarkan catatan terbaru.',
        );
        expect(byTest('request-change-info')).toBeNull();
    });

    it.each(['pending', 'approved', 'rejected'])(
        'status %s tidak menampilkan alert konflik',
        (status) => {
            render(
                <ChangeRequestAlerts
                    showInfo={false}
                    latestChangeRequest={{
                        id: 3,
                        status,
                        status_label: status,
                    }}
                    patientName="Siti Aminah"
                />,
            );

            expect(byTest('change-request-conflict-alert')).toBeNull();
        },
    );
});
