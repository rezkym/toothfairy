import { router } from '@inertiajs/react';
import { CircleAlert, Plus } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { DeleteOpeningExceptionDialog } from '@/components/branches/delete-opening-exception-dialog';
import { OpeningExceptionDialog } from '@/components/branches/opening-exception-dialog';
import type {
    OpeningBranch,
    OpeningException,
    OpeningHoursData,
} from '@/components/branches/opening-hours-types';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { TableLayoutProvider } from '@/components/ui/table-layout';
import { BRANCH_TIMEZONES } from '@/lib/branch-timezones';
import { formatPlainTimeRange, formatShortDate } from '@/lib/format-date';
import { show, update } from '@/routes/admin/branches/opening-hours';

/** Nama hari menurut urutan ISO 1–7 (design/05-ux-writing.md §15). */
const DAY_NAMES = [
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu',
] as const;

type DayForm = {
    day_of_week: number;
    is_open: boolean;
    opens_at: string;
    closes_at: string;
};

type State =
    | { kind: 'loading' }
    | { kind: 'error' }
    | { kind: 'ready'; data: OpeningHoursData };

/** Id isian jam per hari, urut seperti tampilan; juga kunci galat (`days.N.opens_at` → `opens_at-{N+1}`). */
const TIME_FIELDS = DAY_NAMES.flatMap((_, index) => [
    `opens_at-${index + 1}`,
    `closes_at-${index + 1}`,
]);

function toDayForms(data: OpeningHoursData): DayForm[] {
    return data.days.map((day) => ({
        day_of_week: day.day_of_week,
        is_open: day.is_open,
        opens_at: day.opens_at ?? '',
        closes_at: day.closes_at ?? '',
    }));
}

/** Memetakan kunci galat server `days.N.field` ke id isian `field-{N+1}`; kunci lain dipertahankan. */
function toFieldErrors(received: Errors): Errors {
    const mapped: Errors = {};

    Object.entries(received).forEach(([key, message]) => {
        const match = /^days\.(\d+)\.(opens_at|closes_at)$/.exec(key);

        mapped[match ? `${match[2]}-${Number(match[1]) + 1}` : key] = message;
    });

    return mapped;
}

function timezoneLabel(timezone: string): string {
    return (
        BRANCH_TIMEZONES.find((option) => option.value === timezone)?.label ??
        timezone
    );
}

function focusAfterDialog(event: Event, testIds: string[]) {
    event.preventDefault();

    for (const testId of testIds) {
        const target = document.querySelector<HTMLElement>(
            `[data-test="${testId}"]`,
        );

        if (target !== null) {
            target.focus();

            return;
        }
    }
}

function ExceptionRow({
    exception,
    onEdit,
    onDelete,
}: {
    exception: OpeningException;
    onEdit: (exception: OpeningException) => void;
    onDelete: (exception: OpeningException) => void;
}) {
    return (
        <TableRow
            data-test={`opening-exception-${exception.id}`}
            className="grid-cols-[minmax(0,1fr)_auto]"
        >
            <TableCell className="col-start-1 row-start-1 min-w-0 font-semibold tabular-nums">
                {formatShortDate(exception.date)}
            </TableCell>
            <TableCell className="col-start-1 row-start-2 min-w-0 text-sm text-muted-foreground tabular-nums">
                {exception.is_closed
                    ? 'Tutup'
                    : `Buka ${formatPlainTimeRange(exception.opens_at ?? '', exception.closes_at ?? '')}`}
            </TableCell>
            <TableCell className="col-start-1 row-start-3 min-w-0 text-sm break-words @table:col-auto">
                {exception.reason}
            </TableCell>
            <TableCell className="col-start-2 row-span-3 row-start-1 self-center @table:text-right">
                {exception.is_past ? (
                    <Badge tone="neutral">Sudah lewat</Badge>
                ) : (
                    <div className="flex items-center gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            className="h-11 md:h-8"
                            data-test={`edit-opening-exception-${exception.id}`}
                            aria-label={`Ubah pengecualian ${formatShortDate(exception.date)}`}
                            onClick={() => onEdit(exception)}
                        >
                            Ubah
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            className="h-11 md:h-8"
                            data-test={`delete-opening-exception-${exception.id}`}
                            aria-label={`Hapus pengecualian ${formatShortDate(exception.date)}`}
                            onClick={() => onDelete(exception)}
                        >
                            Hapus
                        </Button>
                    </div>
                )}
            </TableCell>
        </TableRow>
    );
}

/**
 * Sheet "Jam buka {cabang}" di `admin/branches` (domains/02-access-organization/ui.md §2.7, D-619, D-621; design/04-components/05-overlays-feedback.md §2):
 * bagian "Jam buka mingguan" (tujuh hari, saklar buka/tutup, dua isian jam yang aktif hanya saat buka, satu tombol "Simpan jam buka") dan
 * bagian "Pengecualian tanggal" (daftar urut tanggal, dialog tambah/ubah, dialog hapus). Data dimuat dari `GET admin/branches/{branch}/opening-hours`
 * (JSON); simpan lewat Inertia (galat tampil di bawah isian, toast dari flash server) lalu data dimuat ulang.
 */
export function BranchOpeningHoursSheet({
    branch,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    branch: OpeningBranch & { timezone: string };
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus?: (event: Event) => void;
}) {
    const [state, setState] = useState<State>({ kind: 'loading' });
    const [days, setDays] = useState<DayForm[]>([]);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const [editing, setEditing] = useState<OpeningException | null>(null);
    const [isFormOpen, setFormOpen] = useState(false);
    const [deleting, setDeleting] = useState<OpeningException | null>(null);
    const [isDeleteOpen, setDeleteOpen] = useState(false);

    /** `resetDays`: true saat pertama dimuat dan setelah simpan jam mingguan; false setelah pengecualian agar isian belum tersimpan tidak hilang. */
    const load = useCallback(
        (resetDays: boolean) => {
            if (resetDays) {
                setState({ kind: 'loading' });
            }

            fetch(show.url(branch.id), {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            })
                .then((response) =>
                    response.ok
                        ? (response.json() as Promise<OpeningHoursData>)
                        : Promise.reject(new Error('gagal')),
                )
                .then((data) => {
                    if (resetDays) {
                        setDays(toDayForms(data));
                    }

                    setState({ kind: 'ready', data });
                })
                .catch(() => setState({ kind: 'error' }));
        },
        [branch.id],
    );

    useEffect(() => {
        if (open) {
            load(true);
        }
    }, [open, load]);

    function setDay(index: number, patch: Partial<DayForm>) {
        setDays((current) =>
            current.map((day, position) =>
                position === index ? { ...day, ...patch } : day,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        router.put(
            update.url(branch.id),
            {
                days: days.map((day) => ({
                    day_of_week: day.day_of_week,
                    is_open: day.is_open,
                    opens_at: day.is_open ? day.opens_at : null,
                    closes_at: day.is_open ? day.closes_at : null,
                })),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                onSuccess: () => load(true),
                onError: (received) => setErrors(toFieldErrors(received)),
                onFinish: () => setProcessing(false),
            },
        );
    }

    const exceptions = state.kind === 'ready' ? state.data.exceptions : [];

    return (
        <>
            <FormSheet
                open={open}
                onOpenChange={onOpenChange}
                onCloseAutoFocus={onCloseAutoFocus}
                title={`Jam buka ${branch.name}`}
                description={`Waktu setempat cabang: ${timezoneLabel(branch.timezone)}`}
            >
                <div
                    className="flex-1 space-y-8 overflow-y-auto px-4 pb-6 md:px-6"
                    aria-busy={state.kind === 'loading'}
                >
                    {state.kind === 'loading' && (
                        <div
                            data-test="opening-hours-loading"
                            className="space-y-3"
                        >
                            <span className="sr-only">Memuat jam buka</span>
                            <Skeleton className="h-16 bg-muted" />
                            <Skeleton className="h-16 bg-muted" />
                            <Skeleton className="h-16 bg-muted" />
                        </div>
                    )}

                    {state.kind === 'error' && (
                        <div
                            data-test="opening-hours-error"
                            className="flex flex-wrap items-center gap-2 text-sm"
                        >
                            <CircleAlert
                                aria-hidden
                                className="size-4 text-danger-solid"
                            />
                            <span>Gagal memuat jam buka.</span>
                            <Button
                                type="button"
                                variant="ghost"
                                className="h-11 md:h-8"
                                onClick={() => load(true)}
                            >
                                Coba lagi
                            </Button>
                        </div>
                    )}

                    {state.kind === 'ready' && (
                        <>
                            <form
                                onSubmit={submit}
                                noValidate
                                className="space-y-4"
                                aria-labelledby="opening-weekly-heading"
                            >
                                <FocusFirstError
                                    errors={errors}
                                    processing={processing}
                                    fields={TIME_FIELDS}
                                />
                                <h3
                                    id="opening-weekly-heading"
                                    className="text-base font-semibold"
                                >
                                    Jam buka mingguan
                                </h3>

                                {!state.data.configured && (
                                    <p
                                        data-test="opening-hours-unset"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Jam buka belum diatur.
                                    </p>
                                )}

                                <InputError
                                    id="days-error"
                                    message={errors.days}
                                />

                                <ul className="divide-y divide-rule">
                                    {days.map((day, index) => {
                                        const number = index + 1;

                                        return (
                                            <li
                                                key={day.day_of_week}
                                                data-test={`opening-day-row-${number}`}
                                                className="py-3"
                                            >
                                                <div
                                                    role="group"
                                                    aria-labelledby={`opening-day-${number}-group`}
                                                    className="grid gap-3"
                                                >
                                                    <span
                                                        id={`opening-day-${number}-group`}
                                                        className="sr-only"
                                                    >
                                                        Jam buka{' '}
                                                        {DAY_NAMES[index]}
                                                    </span>
                                                    <div className="flex min-h-11 items-center gap-3">
                                                        <Switch
                                                            id={`opening-day-${number}`}
                                                            data-test={`opening-day-${number}`}
                                                            checked={
                                                                day.is_open
                                                            }
                                                            onCheckedChange={(
                                                                checked,
                                                            ) =>
                                                                setDay(index, {
                                                                    is_open:
                                                                        checked,
                                                                })
                                                            }
                                                        />
                                                        <Label
                                                            htmlFor={`opening-day-${number}`}
                                                            className="text-base font-semibold"
                                                        >
                                                            {DAY_NAMES[index]}
                                                        </Label>
                                                        <span
                                                            aria-hidden
                                                            className="text-sm text-muted-foreground"
                                                        >
                                                            {day.is_open
                                                                ? 'Buka'
                                                                : 'Tutup'}
                                                        </span>
                                                    </div>
                                                    <div className="grid grid-cols-2 gap-3">
                                                        <div className="grid gap-2">
                                                            <Label
                                                                htmlFor={`opens_at-${number}`}
                                                            >
                                                                Jam buka
                                                            </Label>
                                                            <Input
                                                                id={`opens_at-${number}`}
                                                                type="time"
                                                                value={
                                                                    day.opens_at
                                                                }
                                                                disabled={
                                                                    !day.is_open
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setDay(
                                                                        index,
                                                                        {
                                                                            opens_at:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                                className="bg-card tabular-nums"
                                                                {...errorProps(
                                                                    errors,
                                                                    `opens_at-${number}`,
                                                                )}
                                                            />
                                                            <InputError
                                                                id={`opens_at-${number}-error`}
                                                                message={
                                                                    errors[
                                                                        `opens_at-${number}`
                                                                    ]
                                                                }
                                                            />
                                                        </div>
                                                        <div className="grid gap-2">
                                                            <Label
                                                                htmlFor={`closes_at-${number}`}
                                                            >
                                                                Jam tutup
                                                            </Label>
                                                            <Input
                                                                id={`closes_at-${number}`}
                                                                type="time"
                                                                value={
                                                                    day.closes_at
                                                                }
                                                                disabled={
                                                                    !day.is_open
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setDay(
                                                                        index,
                                                                        {
                                                                            closes_at:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                                className="bg-card tabular-nums"
                                                                {...errorProps(
                                                                    errors,
                                                                    `closes_at-${number}`,
                                                                )}
                                                            />
                                                            <InputError
                                                                id={`closes_at-${number}-error`}
                                                                message={
                                                                    errors[
                                                                        `closes_at-${number}`
                                                                    ]
                                                                }
                                                            />
                                                        </div>
                                                    </div>
                                                </div>
                                            </li>
                                        );
                                    })}
                                </ul>

                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="save-opening-hours-button"
                                    className="h-11 w-full md:h-10 md:w-auto"
                                >
                                    {processing && <Spinner />}
                                    Simpan jam buka
                                </Button>
                            </form>

                            <section
                                aria-labelledby="opening-exceptions-heading"
                                className="space-y-4"
                            >
                                <h3
                                    id="opening-exceptions-heading"
                                    className="text-base font-semibold"
                                >
                                    Pengecualian tanggal
                                </h3>
                                <Button
                                    type="button"
                                    variant="outline"
                                    data-test="add-opening-exception-button"
                                    className="h-11 w-full md:h-10 md:w-auto"
                                    onClick={() => {
                                        setEditing(null);
                                        setFormOpen(true);
                                    }}
                                >
                                    <Plus aria-hidden />
                                    Tambah pengecualian
                                </Button>

                                {exceptions.length === 0 ? (
                                    <p
                                        data-test="opening-exceptions-empty"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Belum ada pengecualian tanggal.
                                    </p>
                                ) : (
                                    <div className="@container">
                                        <TableLayoutProvider value="container">
                                            <Table>
                                                <TableHeader>
                                                    <TableRow variant="head">
                                                        <TableHead>
                                                            Tanggal
                                                        </TableHead>
                                                        <TableHead>
                                                            Jenis
                                                        </TableHead>
                                                        <TableHead>
                                                            Keterangan
                                                        </TableHead>
                                                        <TableHead>
                                                            Aksi
                                                        </TableHead>
                                                    </TableRow>
                                                </TableHeader>
                                                <TableBody>
                                                    {exceptions.map(
                                                        (exception) => (
                                                            <ExceptionRow
                                                                key={
                                                                    exception.id
                                                                }
                                                                exception={
                                                                    exception
                                                                }
                                                                onEdit={(
                                                                    target,
                                                                ) => {
                                                                    setEditing(
                                                                        target,
                                                                    );
                                                                    setFormOpen(
                                                                        true,
                                                                    );
                                                                }}
                                                                onDelete={(
                                                                    target,
                                                                ) => {
                                                                    setDeleting(
                                                                        target,
                                                                    );
                                                                    setDeleteOpen(
                                                                        true,
                                                                    );
                                                                }}
                                                            />
                                                        ),
                                                    )}
                                                </TableBody>
                                            </Table>
                                        </TableLayoutProvider>
                                    </div>
                                )}
                            </section>
                        </>
                    )}
                </div>
            </FormSheet>

            <OpeningExceptionDialog
                branch={branch}
                exception={editing}
                open={isFormOpen}
                onOpenChange={setFormOpen}
                onSaved={() => load(false)}
                onCloseAutoFocus={(event) =>
                    focusAfterDialog(event, [
                        editing === null
                            ? 'add-opening-exception-button'
                            : `edit-opening-exception-${editing.id}`,
                        'add-opening-exception-button',
                    ])
                }
            />

            <DeleteOpeningExceptionDialog
                branch={branch}
                exception={deleting}
                open={isDeleteOpen}
                onOpenChange={setDeleteOpen}
                onDeleted={() => load(false)}
                onCloseAutoFocus={(event) =>
                    focusAfterDialog(event, [
                        deleting === null
                            ? 'add-opening-exception-button'
                            : `delete-opening-exception-${deleting.id}`,
                        'add-opening-exception-button',
                    ])
                }
            />
        </>
    );
}
