import { usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import { BIRTH_DATE_EARLIEST_YEAR, DateField } from '@/components/date-field';
import { OptionalLabel } from '@/components/family-members/family-member-sheets';
import InputError from '@/components/input-error';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatPhone } from '@/lib/format-phone';
import { accounts, patients } from '@/routes/staff/walk-in';

/** `WalkInPatientResource` (kontrak D-128, domains/04-booking/backend.md §5): identitas saja, tanpa NIK/klinis. */
export type WalkInPatient = {
    id: number;
    name: string;
    medical_record_number: string;
    phone: string | null;
    account_user_id: number | null;
    relationship_to_account: string | null;
    relationship_label: string | null;
    account_name: string | null;
    account_phone: string | null;
};

/** `WalkInAccountResource` (D-128). */
type WalkInAccount = { id: number; name: string; phone: string };

export type WalkInPatientMode =
    | 'existing'
    | 'temporary_account'
    | 'offline'
    | 'family_member';

/** Isian pasien baru (body POST D-128). NIK dan tanggal lahir opsional, hanya untuk pasien tanpa akun dan anggota akun. */
export type WalkInNewPatient = {
    name: string;
    phone: string;
    account_user_id: number | null;
    relationship_to_account: string;
    nik: string;
    birth_date: string;
};

export const EMPTY_NEW_PATIENT: WalkInNewPatient = {
    name: '',
    phone: '',
    account_user_id: null,
    relationship_to_account: 'other',
    nik: '',
    birth_date: '',
};

/** Galat server yang tampil di bawah isian pasien baru; galat lain tampil sebagai alert (D-129 butir 2h). */
export const NEW_PATIENT_FIELDS = [
    'name',
    'phone',
    'account_user_id',
    'relationship_to_account',
    'nik',
    'birth_date',
] as const;

type EnumOption = { value: string; label: string };

/** Judul mode pasien baru = label item menu "Pasien baru" [D-129 butir 2c]. */
export const NEW_PATIENT_MODES: {
    mode: Exclude<WalkInPatientMode, 'existing'>;
    label: string;
}[] = [
    { mode: 'temporary_account', label: 'Buat akun sementara' },
    { mode: 'offline', label: 'Pasien tanpa akun' },
    { mode: 'family_member', label: 'Tambah ke akun keluarga' },
];

const SEARCH_MIN_LENGTH = 2;

type SearchState<T> =
    | { status: 'idle' }
    | { status: 'short' }
    | { status: 'loading' }
    | { status: 'error' }
    | { status: 'done'; data: T[] };

/** GET JSON pencarian walk-in (`{data: [...]}`, D-128); tanpa request bila q < 2 huruf. */
function useDirectorySearch<T>(url: (q: string) => string) {
    const [state, setState] = useState<SearchState<T>>({ status: 'idle' });

    async function run(query: string): Promise<void> {
        const q = query.trim();

        if (q.length < SEARCH_MIN_LENGTH) {
            setState({ status: 'short' });

            return;
        }

        setState({ status: 'loading' });

        try {
            const response = await fetch(url(q), {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const body = (await response.json()) as { data: T[] };
            setState({ status: 'done', data: body.data });
        } catch {
            setState({ status: 'error' });
        }
    }

    return { state, run, reset: () => setState({ status: 'idle' }) };
}

type WalkInPatientFieldProps = {
    selectedPatient: WalkInPatient | null;
    /** Mode ubah jadwal (domains/04-booking/ui.md §2.1, D-143 butir 4): pasien terkunci, tanpa "Ganti pasien". */
    locked?: boolean;
    mode: WalkInPatientMode;
    newPatient: WalkInNewPatient;
    errors: Partial<Record<string, string>>;
    familyRelationships: EnumOption[];
    onSelectPatient: (patient: WalkInPatient) => void;
    onChangePatient: () => void;
    onModeChange: (mode: WalkInPatientMode) => void;
    onNewPatientChange: (data: Partial<WalkInNewPatient>) => void;
};

/**
 * Bagian "Pasien" varian petugas (domains/04-booking/ui.md §2.6, domains/04-booking/spec.md §4.8): kolom cari (nama, HP, No. RM, NIK) + hasil
 * berupa daftar baris + tombol "Pasien baru" (buat akun sementara / tanpa akun / tambah ke akun keluarga). Teks D-129
 * butir 2b–2d. Pencarian seluruh pasien klinik, identitas saja [D-128].
 */
export function WalkInPatientField(props: WalkInPatientFieldProps) {
    const { selectedPatient, mode } = props;

    return (
        <section
            data-test="walk-in-patient"
            aria-labelledby="walk-in-patient-title"
            className="flex flex-col gap-3"
        >
            <h3 id="walk-in-patient-title" className="text-sm font-semibold">
                Pasien
            </h3>
            {mode !== 'existing' ? (
                <NewPatientForm {...props} />
            ) : selectedPatient ? (
                <SelectedPatient
                    patient={selectedPatient}
                    onChange={props.locked ? null : props.onChangePatient}
                />
            ) : (
                <PatientSearch {...props} />
            )}
        </section>
    );
}

/** "{HP} · {akun}"; dipakai juga dialog pasien mirip. */
export function patientMeta(patient: WalkInPatient): string {
    const account =
        patient.account_name === null
            ? 'Tanpa akun'
            : `Akun ${patient.account_name}${patient.relationship_label ? ` (${patient.relationship_label})` : ''}`;

    return `${patient.phone === null ? '—' : formatPhone(patient.phone)} · ${account}`;
}

function SelectedPatient({
    patient,
    onChange,
}: {
    patient: WalkInPatient;
    onChange: (() => void) | null;
}) {
    return (
        <div
            data-test="walk-in-selected-patient"
            className="flex flex-col gap-3 rounded-lg bg-muted p-4"
        >
            <div className="flex min-w-0 flex-col gap-1">
                <p className="flex flex-wrap items-center gap-2 text-base font-semibold">
                    {patient.name}
                    <Badge tone="neutral" className="tabular-nums">
                        {patient.medical_record_number}
                    </Badge>
                </p>
                <p className="text-sm text-muted-foreground tabular-nums">
                    {patientMeta(patient)}
                </p>
            </div>
            {onChange && (
                <Button
                    type="button"
                    variant="outline"
                    data-test="walk-in-change-patient"
                    className="self-start bg-card"
                    onClick={onChange}
                >
                    Ganti pasien
                </Button>
            )}
        </div>
    );
}

/** Kolom cari + tombol "Cari" (submit/Enter, tanpa debounce) [D-129 butir 2b]. */
function SearchBox({
    id,
    label,
    placeholder,
    submitLabel,
    submitTestId,
    onSearch,
}: {
    id: string;
    label: string;
    placeholder: string;
    submitLabel?: string;
    submitTestId: string;
    onSearch: (query: string) => void;
}) {
    const [query, setQuery] = useState('');

    function submit(event: FormEvent): void {
        event.preventDefault();
        onSearch(query);
    }

    return (
        <form role="search" className="grid gap-2" onSubmit={submit}>
            <Label htmlFor={id}>{label}</Label>
            <div className="flex gap-2">
                <Input
                    id={id}
                    type="search"
                    autoComplete="off"
                    placeholder={placeholder}
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    className="min-w-0 flex-1 bg-card"
                />
                <Button
                    type="submit"
                    variant="outline"
                    data-test={submitTestId}
                    aria-label={submitLabel}
                >
                    Cari
                </Button>
            </div>
        </form>
    );
}

/** Pesan status pencarian di bawah kolom (`aria-live` agar hasil kosong/galat terdengar). */
function SearchStatus<T>({
    state,
    emptyText,
    emptyTestId,
    hintTestId,
    errorText,
}: {
    state: SearchState<T>;
    emptyText: string;
    emptyTestId: string;
    hintTestId: string;
    errorText: string;
}) {
    let content: ReactNode = null;

    if (state.status === 'short') {
        content = <span data-test={hintTestId}>Ketik minimal 2 huruf.</span>;
    } else if (state.status === 'error') {
        content = <span className="text-danger-foreground">{errorText}</span>;
    } else if (state.status === 'done' && state.data.length === 0) {
        content = <span data-test={emptyTestId}>{emptyText}</span>;
    }

    return (
        <p
            aria-live="polite"
            className="text-sm text-muted-foreground empty:hidden"
        >
            {content}
        </p>
    );
}

function ResultButton({
    testId,
    onClick,
    children,
}: {
    testId: string;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <li>
            <Button
                type="button"
                variant="ghost"
                data-test={testId}
                onClick={onClick}
                className="h-auto min-h-11 w-full flex-col items-start gap-0.5 rounded-lg px-3 text-left font-normal whitespace-normal md:h-auto"
            >
                {children}
            </Button>
        </li>
    );
}

function PatientSearch({
    onSelectPatient,
    onModeChange,
}: WalkInPatientFieldProps) {
    const search = useDirectorySearch<WalkInPatient>(
        (q) => patients({ query: { q } }).url,
    );

    return (
        <div className="flex flex-col gap-3">
            <SearchBox
                id="walk-in-search"
                label="Cari pasien"
                placeholder="Nama, nomor HP, No. RM, atau NIK"
                submitTestId="walk-in-search-submit"
                onSearch={search.run}
            />
            <SearchStatus
                state={search.state}
                hintTestId="walk-in-search-hint"
                emptyTestId="walk-in-search-empty"
                emptyText="Pasien tidak ditemukan. Periksa ejaan atau daftarkan sebagai pasien baru."
                errorText="Gagal mencari pasien. Periksa koneksi lalu coba lagi."
            />
            {search.state.status === 'done' && search.state.data.length > 0 && (
                <ul
                    data-test="walk-in-search-results"
                    aria-label="Hasil pencarian pasien"
                    className="flex flex-col gap-1"
                >
                    {search.state.data.map((patient) => (
                        <ResultButton
                            key={patient.id}
                            testId={`walk-in-result-${patient.id}`}
                            onClick={() => onSelectPatient(patient)}
                        >
                            <span className="flex flex-wrap items-center gap-2 text-sm font-medium">
                                {patient.name}
                                <Badge tone="neutral" className="tabular-nums">
                                    {patient.medical_record_number}
                                </Badge>
                            </span>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {patientMeta(patient)}
                            </span>
                        </ResultButton>
                    ))}
                </ul>
            )}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="walk-in-new-patient"
                        className="self-start"
                    >
                        Pasien baru
                        <ChevronDown aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    {NEW_PATIENT_MODES.map((item) => (
                        <DropdownMenuItem
                            key={item.mode}
                            className={SELECT_ITEM}
                            onSelect={() => onModeChange(item.mode)}
                        >
                            {item.label}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}

function TextField({
    id,
    field,
    label,
    value,
    error,
    inputMode,
    optional = false,
    autoComplete,
    onChange,
}: {
    id: string;
    field: string;
    label: string;
    value: string;
    error?: string;
    inputMode?: 'tel' | 'numeric';
    optional?: boolean;
    autoComplete: string;
    onChange: (value: string) => void;
}) {
    const FieldLabel = optional ? OptionalLabel : Label;

    return (
        <div className="grid gap-2">
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Input
                id={id}
                name={field}
                inputMode={inputMode}
                autoComplete={autoComplete}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? `${id}-error` : undefined}
                className="bg-card"
            />
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

function NewPatientForm({
    mode,
    newPatient,
    errors,
    familyRelationships,
    onModeChange,
    onNewPatientChange,
}: WalkInPatientFieldProps) {
    const { clinicTimezone } = usePage().props;
    const title =
        NEW_PATIENT_MODES.find((item) => item.mode === mode)?.label ?? '';

    return (
        <div className="flex flex-col gap-4">
            <div className="flex items-center justify-between gap-2">
                <p className="text-base font-semibold">{title}</p>
                <Button
                    type="button"
                    variant="ghost"
                    data-test="walk-in-new-cancel"
                    onClick={() => onModeChange('existing')}
                >
                    Batal
                </Button>
            </div>

            {mode === 'family_member' && (
                <AccountPicker
                    error={errors.account_user_id}
                    onSelect={(account) =>
                        onNewPatientChange({
                            account_user_id: account?.id ?? null,
                        })
                    }
                />
            )}

            <TextField
                id="walk-in-name"
                field="name"
                label="Nama lengkap"
                autoComplete="off"
                value={newPatient.name}
                error={errors.name}
                onChange={(name) => onNewPatientChange({ name })}
            />

            {mode === 'family_member' ? (
                <div className="grid gap-2">
                    <Label htmlFor="walk-in-relationship">
                        Hubungan keluarga
                    </Label>
                    <Select
                        value={newPatient.relationship_to_account}
                        onValueChange={(relationship_to_account) =>
                            onNewPatientChange({ relationship_to_account })
                        }
                    >
                        <SelectTrigger
                            id="walk-in-relationship"
                            className={SELECT_TRIGGER}
                            aria-invalid={
                                errors.relationship_to_account
                                    ? true
                                    : undefined
                            }
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {familyRelationships.map((option) => (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                    className={SELECT_ITEM}
                                >
                                    {option.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.relationship_to_account} />
                </div>
            ) : (
                <TextField
                    id="walk-in-phone"
                    field="phone"
                    label="Nomor HP"
                    inputMode="tel"
                    autoComplete="off"
                    value={newPatient.phone}
                    error={errors.phone}
                    onChange={(phone) => onNewPatientChange({ phone })}
                />
            )}

            {mode !== 'temporary_account' && (
                <>
                    <TextField
                        id="walk-in-nik"
                        field="nik"
                        label="NIK"
                        optional
                        inputMode="numeric"
                        autoComplete="off"
                        value={newPatient.nik}
                        error={errors.nik}
                        onChange={(nik) => onNewPatientChange({ nik })}
                    />
                    <div className="grid gap-2">
                        <DateField
                            id="walk-in-birth-date"
                            label={
                                <>
                                    Tanggal lahir{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opsional)
                                    </span>
                                </>
                            }
                            timeZone={clinicTimezone}
                            value={newPatient.birth_date}
                            onChange={(birth_date) =>
                                onNewPatientChange({ birth_date })
                            }
                            optional
                            yearNavigation={{
                                fromYear: BIRTH_DATE_EARLIEST_YEAR,
                            }}
                            aria-invalid={errors.birth_date ? true : undefined}
                            aria-describedby={
                                errors.birth_date
                                    ? 'walk-in-birth-date-error'
                                    : undefined
                            }
                        />
                        <InputError
                            id="walk-in-birth-date-error"
                            message={errors.birth_date}
                        />
                    </div>
                </>
            )}
        </div>
    );
}

/** Cari akun pemilik keluarga (`staff.walk-in.accounts`, D-128) lalu pilih satu [D-129 butir 2c]. */
export function AccountPicker({
    error,
    onSelect,
}: {
    error?: string;
    onSelect: (account: WalkInAccount | null) => void;
}) {
    const [selected, setSelected] = useState<WalkInAccount | null>(null);
    const search = useDirectorySearch<WalkInAccount>(
        (q) => accounts({ query: { q } }).url,
    );

    function choose(account: WalkInAccount | null): void {
        setSelected(account);
        onSelect(account);
        search.reset();
    }

    if (selected) {
        return (
            <div className="flex flex-col gap-2">
                <p className="text-sm font-medium">Akun keluarga</p>
                <div
                    data-test="walk-in-selected-account"
                    className="flex items-center justify-between gap-3 rounded-lg bg-muted p-3"
                >
                    <span className="flex min-w-0 flex-col">
                        <span className="text-sm font-medium">
                            {selected.name}
                        </span>
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {formatPhone(selected.phone)}
                        </span>
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        className="bg-card"
                        onClick={() => choose(null)}
                    >
                        Ganti akun
                    </Button>
                </div>
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <SearchBox
                id="walk-in-account-search"
                label="Cari akun keluarga"
                placeholder="Nama atau nomor HP pemilik akun"
                submitLabel="Cari akun"
                submitTestId="walk-in-account-search-submit"
                onSearch={search.run}
            />
            <SearchStatus
                state={search.state}
                hintTestId="walk-in-account-hint"
                emptyTestId="walk-in-account-empty"
                emptyText="Akun tidak ditemukan."
                errorText="Gagal mencari pasien. Periksa koneksi lalu coba lagi."
            />
            {search.state.status === 'done' && search.state.data.length > 0 && (
                <ul
                    aria-label="Hasil pencarian akun"
                    className="flex flex-col gap-1"
                >
                    {search.state.data.map((account) => (
                        <ResultButton
                            key={account.id}
                            testId={`walk-in-account-${account.id}`}
                            onClick={() => choose(account)}
                        >
                            <span className="text-sm font-medium">
                                {account.name}
                            </span>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {formatPhone(account.phone)}
                            </span>
                        </ResultButton>
                    ))}
                </ul>
            )}
            <InputError message={error} />
        </div>
    );
}
