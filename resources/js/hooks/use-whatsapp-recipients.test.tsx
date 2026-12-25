import { act, cleanup, renderHook, waitFor } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { SITI } from '@/test-support/whatsapp/whatsapp-test-fixtures';
import {
    useAppointmentWhatsappRecipients,
    useSessionWhatsappRecipients,
} from '@/hooks/use-whatsapp-recipients';

// Sumber harapan: laporan tukang 3a (rute `POST staff.appointments.whatsapp-recipients` {ids, action} dan
// `GET staff.sessions.whatsapp-recipients?change=`; respons {recipients, not_found_count}), 05-code-style-react.md §4.6 (kontrak JSON:
// same-origin, no-store, X-XSRF-TOKEN), spec tukang 3b §3.1 (pratinjau hanya saat dialog terbuka) dan §6 (`not_found_count` bukan galat).

const fetchMock = vi.fn();

function jsonResponse(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
    document.cookie = 'XSRF-TOKEN=token%3D1';
});

afterEach(() => {
    cleanup();
    fetchMock.mockReset();
    vi.unstubAllGlobals();
});

describe('useAppointmentWhatsappRecipients', () => {
    it('tidak memuat selama dialog tertutup (`ids` null)', () => {
        renderHook(() => useAppointmentWhatsappRecipients(null, 'reject'));

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('POST JSON {ids, action} dengan token XSRF; `not_found_count` bukan galat', async () => {
        fetchMock.mockResolvedValue(
            jsonResponse({ recipients: [SITI], not_found_count: 2 }),
        );

        const { result } = renderHook(() =>
            useAppointmentWhatsappRecipients([11, 98, 99], 'no_show'),
        );

        expect(result.current.status).toBe('loading');
        await waitFor(() => expect(result.current.status).toBe('ready'));
        expect(result.current.recipients).toEqual([SITI]);

        const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];

        expect(url).toBe('/staff/appointments/whatsapp-recipients');
        expect(init.method).toBe('POST');
        expect(init.credentials).toBe('same-origin');
        expect(init.cache).toBe('no-store');
        expect(JSON.parse(init.body as string)).toEqual({
            ids: [11, 98, 99],
            action: 'no_show',
        });
        expect((init.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe(
            'token=1',
        );
    });

    it('galat server = keadaan `error`; "Coba lagi" memuat ulang', async () => {
        fetchMock.mockResolvedValueOnce(jsonResponse({}, 500));

        const { result } = renderHook(() =>
            useAppointmentWhatsappRecipients([11], 'reject'),
        );

        await waitFor(() => expect(result.current.status).toBe('error'));

        fetchMock.mockResolvedValueOnce(
            jsonResponse({ recipients: [SITI], not_found_count: 0 }),
        );
        act(() => result.current.reload());

        await waitFor(() => expect(result.current.status).toBe('ready'));
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });
});

describe('useSessionWhatsappRecipients', () => {
    it('GET dengan `change` dan tanpa memuat bila sesi null', async () => {
        fetchMock.mockResolvedValue(
            jsonResponse({ recipients: [SITI], not_found_count: 0 }),
        );

        const { rerender, result } = renderHook(
            ({ id }: { id: number | null }) =>
                useSessionWhatsappRecipients(id, 'time'),
            { initialProps: { id: null as number | null } },
        );

        expect(fetchMock).not.toHaveBeenCalled();

        rerender({ id: 7 });

        await waitFor(() => expect(result.current.status).toBe('ready'));

        const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];

        expect(url).toBe('/staff/sessions/7/whatsapp-recipients?change=time');
        expect(init.method ?? 'GET').toBe('GET');
        expect(init.cache).toBe('no-store');
    });
});
