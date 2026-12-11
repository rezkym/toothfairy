import type { Errors } from '@/components/form-sheet';
import type { PracticeSchedule } from '@/components/schedules/schedule-options';

/** Prop `onboarding` dari AssignmentOnboardingResource (domains/02-access-organization/backend.md §5, D-92). */
export type Onboarding = {
    assignment: null | { id: number; status: string; status_label: string };
    doctor: null | {
        id: number;
        display_name: string;
        late_after_minutes: number | null;
    };
    branch: null | { id: number; name: string; timezone: string };
    practice_schedules: PracticeSchedule[];
    steps: {
        invitation: { completed: boolean };
        late_tolerance: { completed: boolean };
        practice_schedules: { completed: boolean };
    };
};

/**
 * Field jadwal yang dapat diisi di sheet onboarding (D-90, tanpa dokter/cabang: selalu dari assignment).
 * Field kosong = `null`/`''` agar validasi server yang memberi pesan (D-94 B).
 */
export type ScheduleFields = {
    day_of_week: number | null;
    start_time: string;
    end_time: string;
    session_duration_minutes: number | null;
    default_capacity: number | null;
};

/** Baris daftar lokal langkah 3 (D-94 B): `key` = id untuk jadwal tersimpan, `new-{n}` untuk jadwal baru. */
export type DraftSchedule = ScheduleFields & {
    key: string;
    id?: number;
    is_active?: boolean;
};

/** Baris `practice_schedules[]` payload complete (D-92). */
export type SchedulePayloadRow = ScheduleFields & {
    id?: number;
    is_active?: boolean;
};

/** Urut field seperti sheet; dipakai untuk pesan galat pertama per baris. */
const SCHEDULE_FIELDS = [
    'day_of_week',
    'start_time',
    'end_time',
    'session_duration_minutes',
    'default_capacity',
    'is_active',
] as const;

/** Kerangka onboarding design/03-layout-navigation.md §8 berlaku di halaman ini saja (D-94 A1). */
export function isOnboardingPage(component: string | undefined): boolean {
    return component === 'staff/onboarding/show';
}

export function draftsFrom(schedules: PracticeSchedule[]): DraftSchedule[] {
    return schedules.map((schedule) => ({
        key: String(schedule.id),
        id: schedule.id,
        day_of_week: schedule.day_of_week,
        start_time: schedule.start_time,
        end_time: schedule.end_time,
        session_duration_minutes: schedule.session_duration_minutes,
        default_capacity: schedule.default_capacity,
        is_active: schedule.is_active,
    }));
}

function sameAsSaved(draft: DraftSchedule, saved: PracticeSchedule): boolean {
    return SCHEDULE_FIELDS.every((field) => draft[field] === saved[field]);
}

/**
 * Payload `practice_schedules[]` (D-92, D-94 B): baris baru tanpa id, baris diubah lengkap dengan id, baris
 * tetap tidak dikirim. `keys[i]` = kunci baris untuk `rows[i]` agar galat `practice_schedules.{i}.*` bisa dipetakan.
 */
export function schedulePayload(
    saved: PracticeSchedule[],
    drafts: DraftSchedule[],
): { rows: SchedulePayloadRow[]; keys: string[] } {
    const rows: SchedulePayloadRow[] = [];
    const keys: string[] = [];

    for (const draft of drafts) {
        const original = saved.find((item) => item.id === draft.id);

        if (original && sameAsSaved(draft, original)) {
            continue;
        }

        const { key, ...row } = draft;
        rows.push(row);
        keys.push(key);
    }

    return { rows, keys };
}

/** Galat bertingkat satu baris, dengan nama field sheet sebagai kunci. */
export function rowFieldErrors(
    errors: Errors,
    keys: string[],
    key: string,
): Errors {
    const index = keys.indexOf(key);

    if (index === -1) {
        return {};
    }

    const prefix = `practice_schedules.${index}.`;

    return Object.fromEntries(
        Object.entries(errors)
            .filter(([name]) => name.startsWith(prefix))
            .map(([name, message]) => [name.slice(prefix.length), message]),
    );
}

/** Pesan galat pertama satu baris (urut field sheet) untuk ditampilkan di bawah baris. */
export function rowError(
    errors: Errors,
    keys: string[],
    key: string,
): string | undefined {
    const fieldErrors = rowFieldErrors(errors, keys, key);
    const field = SCHEDULE_FIELDS.find((name) => fieldErrors[name]);

    return field ? fieldErrors[field] : Object.values(fieldErrors)[0];
}
