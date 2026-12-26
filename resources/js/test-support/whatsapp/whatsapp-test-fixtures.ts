/**
 * Data uji tetap untuk pop-up Kirim WhatsApp (dipakai test Vitest saja). Nomor dalam bentuk tersimpan `62…`; harapan tampil memakai
 * bentuk lokal berkelompok (06-testing.md §Alur TDD).
 */
import type {
    WhatsappRecipient,
    WhatsappRecipientsState,
} from '@/hooks/use-whatsapp-recipients';

/** Pasien Diri sendiri ber-HP: `Siti Aminah · 0812 3456 7890`. */
export const SITI: WhatsappRecipient = {
    appointment_id: 11,
    patient_name: 'Siti Aminah',
    needs_recipient_choice: false,
    numbers: [{ role: 'patient', phone: '6281234567890', account_name: null }],
};

/** Anggota keluarga ber-HP dari akun Siti Aminah (D-848). */
export const BUDI: WhatsappRecipient = {
    appointment_id: 12,
    patient_name: 'Budi Santoso',
    needs_recipient_choice: true,
    numbers: [
        { role: 'patient', phone: '6281234567890', account_name: null },
        {
            role: 'account',
            phone: '6281299990000',
            account_name: 'Siti Aminah',
        },
    ],
};

/** Anggota keluarga tanpa HP: pesan ke nomor akun induk. */
export const ANI: WhatsappRecipient = {
    appointment_id: 13,
    patient_name: "Ani Nur'aini",
    needs_recipient_choice: false,
    numbers: [
        {
            role: 'account',
            phone: '6281299990000',
            account_name: 'Siti Aminah',
        },
    ],
};

/** Pasien tanpa nomor sama sekali (pasien walk-in tanpa akun). */
export const JOKO: WhatsappRecipient = {
    appointment_id: 14,
    patient_name: 'Joko Susilo',
    needs_recipient_choice: false,
    numbers: [],
};

export function recipientsState(
    status: WhatsappRecipientsState['status'],
    recipients: WhatsappRecipient[] = [],
    reload: () => void = () => {},
): WhatsappRecipientsState {
    return { status, recipients, reload };
}

/** Satu pasien ber-HP per id; nama `Pasien {id}` kecuali id fixture di atas. */
export function recipientsFor(ids: number[]): WhatsappRecipient[] {
    const known = [SITI, BUDI, ANI, JOKO];

    return ids.map(
        (id) =>
            known.find((recipient) => recipient.appointment_id === id) ?? {
                ...SITI,
                appointment_id: id,
                patient_name: `Pasien ${id}`,
            },
    );
}

/** Keadaan pratinjau paksa untuk satu test (mis. memuat, tanpa nomor); null = bawaan `recipientsFor(ids)`. */
export const recipientsHookControl: {
    state: WhatsappRecipientsState | null;
    calls: Array<[unknown, string]>;
} = { state: null, calls: [] };

export function resetRecipientsHook(): void {
    recipientsHookControl.state = null;
    recipientsHookControl.calls = [];
}

/**
 * Pengganti modul `@/hooks/use-whatsapp-recipients` untuk test dialog pemanggil: pratinjau langsung siap berisi `recipientsFor(ids)`
 * kecuali `recipientsHookControl.state` diisi. Pakai: `vi.mock('@/hooks/use-whatsapp-recipients', async () => (await
 * import('@/test-support/whatsapp/whatsapp-test-fixtures')).recipientsHookMock)` dan `resetRecipientsHook()` di `afterEach`.
 */
export const recipientsHookMock = {
    useAppointmentWhatsappRecipients: (
        ids: number[] | null,
        action: string,
    ) => {
        if (ids !== null) {
            recipientsHookControl.calls.push([ids, action]);
        }

        return (
            recipientsHookControl.state ??
            recipientsState('ready', ids === null ? [] : recipientsFor(ids))
        );
    },
    useSessionWhatsappRecipients: (
        sessionId: number | null,
        change: string,
    ) => {
        if (sessionId !== null) {
            recipientsHookControl.calls.push([sessionId, change]);
        }

        return (
            recipientsHookControl.state ??
            recipientsState('ready', sessionId === null ? [] : [SITI])
        );
    },
};

/** Radix Checkbox di daftar penerima memakai ResizeObserver; jsdom tidak punya (pola `patients/move-new-account.test.tsx`). */
export class ResizeObserverStub {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
}
