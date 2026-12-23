import { Head, router, usePage } from '@inertiajs/react';
import { ArrowUpDown, ListOrdered } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { FreshnessIndicator } from '@/components/live/freshness-indicator';
import { MarkNoShowDialog } from '@/components/queue/mark-no-show-dialog';
import { NowServingNumber } from '@/components/queue/now-serving-number';
import { QueueDelayBar } from '@/components/queue/queue-delay-bar';
import {
    newerQueueData,
    QUEUE_COUNT_CARDS,
    sessionOptionText,
} from '@/components/queue/queue-options';
import type {
    QueueAction,
    QueueAppointment,
    QueueCallNext,
    QueueCounts,
    QueueDelayForm,
    QueueReorder,
    QueueSession,
    QueueSessionOption,
} from '@/components/queue/queue-options';
import { QueuePastHoursBar } from '@/components/queue/queue-past-hours-bar';
import { QueueReorderPanel } from '@/components/queue/queue-reorder-panel';
import { QueueTable } from '@/components/queue/queue-table';
import { RemoveSessionDelayDialog } from '@/components/queue/remove-session-delay-dialog';
import { RestoreToQueueDialog } from '@/components/queue/restore-to-queue-dialog';
import { SessionDelayDialog } from '@/components/queue/session-delay-dialog';
import type { SessionDelayTarget } from '@/components/queue/session-delay-dialog';
import {
    SELECT_ITEM,
    SELECT_TRIGGER_WRAP,
} from '@/components/schedules/practice-fields';
import { formatSessionTime } from '@/components/sessions/session-options';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { SessionDelayWhatsappDialog } from '@/components/whatsapp/session-delay-whatsapp-dialog';
import type { SessionDelayWhatsappTarget } from '@/components/whatsapp/session-delay-whatsapp-dialog';
import { POLLING_INTERVAL_FAST_MS, usePolling } from '@/hooks/use-polling';
import { formatLongDate } from '@/lib/format-date';
import { queue as queuePolling } from '@/routes/polling/staff/sessions';
import { call, checkIn, complete } from '@/routes/staff/appointments';
import { callNext, show } from '@/routes/staff/queue';

/** Props `staff/queue/show` (domains/05-queue/backend.md §5, D-148). */
type Props = {
    session: QueueSession | null;
    sessions: QueueSessionOption[];
    counts: QueueCounts;
    appointments: QueueAppointment[];
    call_next: QueueCallNext;
    reorder: QueueReorder;
    /** Batas menit dan tawaran sesi berikutnya untuk dialog jadwal mundur; `null` bila tidak boleh mengelola (backend.md §5). Tidak ikut polling. */
    delayForm: QueueDelayForm | null;
    filters: { session_id: number | null };
};

/** Lima field yang sama dengan respons `polling.staff.sessions.queue` (domains/05-queue/backend.md §5, D-156); `initialData` hook [D-157]. */
type QueueData = Pick<
    Props,
    'counts' | 'appointments' | 'call_next' | 'reorder'
> & { session: QueueSession };

const ACTION_URL: Record<QueueAction, (id: number) => string> = {
    check_in: (id) => checkIn.url(id),
    call: (id) => call.url(id),
    complete: (id) => complete.url(id),
};

/**
 * Fokus setelah aksi (D-149 butir 10): baris tertentu, baris yang baru dipanggil (`in_service`), atau tombol "Atur urutan"
 * setelah keluar dari mode itu (D-154).
 */
type PendingFocus = { appointmentId: number } | 'called' | 'reorder' | null;

/**
 * Ruang tetap di atas tabel (keputusan user 23 Nov 2026, D-158): polling memunculkan/menghilangkan alasan "Panggil
 * berikutnya", alasan tombol "Jadwal mundur", dan tombol "Atur urutan", dan tinggi total di atas tabel tidak boleh berubah. Alasan "Panggil
 * berikutnya" paling banyak tiga baris (`queue.another_in_service`); alasan "Jadwal mundur" paling banyak dua baris dan datang bersama alasan
 * "Panggil berikutnya" satu baris (`queue.no_waiting`), jadi totalnya paling banyak tiga baris. Gabungan yang lebih panjang hanya terjadi bila halaman
 * dibiarkan terbuka melewati hari sesi sementara masih ada pasien Sedang Diperiksa, dan tidak diberi ruang tambahan [D-715]; tombol memakai tinggi
 * kontrol kit (44px ponsel, 40px md).
 */
const CALL_NEXT_REASON_SLOT = 'min-h-[3lh] text-sm md:max-w-xs md:text-right';
const REORDER_START_SLOT = 'min-h-11 w-full md:min-h-10 md:w-auto';

/**
 * Alasan server `queue.delay.no_patient` (lang/id/queue.php) untuk "Jadwal mundur" pada sesi tanpa pasien yang belum dilayani. Dikenali dari teksnya karena server hanya
 * mengirim teks alasan; dipakai bersama tabel kosong untuk mengenali sesi kosong [D-718].
 */
const NO_PATIENT_REASON = 'Belum ada pasien di sesi ini.';

/** Teks bantuan "Panggil berikutnya" selama mode "Atur urutan" (D-154 butir 7). */
const REORDERING_REASON =
    'Simpan atau tinggalkan pengaturan urutan dulu untuk memanggil pasien.';

/**
 * Dialog baris yang terbuka + `data-test` pemicunya (fokus kembali ke sana, design/04-components/05-overlays-feedback.md §1). Baris dan daftar antrean
 * disalin saat dialog dibuka agar polling tidak menggeser isi dialog (D-158 butir 4).
 */
type RowDialog = {
    kind: 'no-show' | 'restore';
    appointment: QueueAppointment;
    appointments: QueueAppointment[];
    trigger: string;
};

/**
 * Dialog jadwal mundur yang terbuka + `data-test` pemicunya (fokus kembali ke sana). Data dialog disalin saat dibuka agar polling tidak
 * menggeser isian yang sedang diketik [D-715].
 */
type DelayDialog =
    | { kind: 'save'; target: SessionDelayTarget; trigger: string }
    | { kind: 'remove'; sessionId: number; trigger: string };

/** Hasil dialog yang menentukan tujuan fokus sesudah dialog tertutup: tanda baru atau berubah → "Ubah", dihapus → "Jadwal mundur" [D-715]. */
type DelayOutcome = 'saved' | 'removed' | null;

/** Salinan baris saat masuk mode "Atur urutan": urutan yang disusun tidak dibuang polling (D-154, D-158 butir 4). */
type ReorderSnapshot = {
    appointments: QueueAppointment[];
    appointmentIds: number[];
};

/**
 * `staff/queue/show` (domains/05-queue/ui.md §2, QUEUE-01/03/04/10; teks dan pola D-149): header objek sesi + "Sedang dilayani" + tombol
 * utama "Panggil berikutnya" (nonaktif dengan alasan dari server, DL-36), pemilih sesi bila > 1, kartu angka kecil, tabel
 * antrean (domains/05-queue/ui.md §3). Sukses = toast flash server (D-148); galat 422 `status` = alert danger di atas tabel (design/04-components/05-overlays-feedback.md
 * §7). Tidak Hadir dan Pulihkan lewat dialog dari menu baris/rekomendasi (D-152, D-154 butir 1–3); mode "Atur urutan"
 * mengganti tabel dengan panel naik/turun + alasan dan menonaktifkan "Panggil berikutnya" beralasan (D-153, D-154 butir
 * 4–7). Polling 2 dtk (MT-T5.5-02, D-158): header, kartu angka, dan tabel memakai data `polling.staff.sessions.queue` yang
 * versinya tidak lebih lama dari props (aksi sendiri langsung tampil, LIVE-04); indikator kesegaran di atas tabel; polling
 * tidak mengatur fokus/scroll dan tetap jalan selama mode "Atur urutan"/dialog yang memakai salinan saat dibuka.
 */
export default function QueueShow({
    session: propsSession,
    sessions,
    counts: propsCounts,
    appointments: propsAppointments,
    call_next: propsCallNext,
    reorder: propsReorder,
    delayForm,
    filters,
}: Props) {
    const { clinicTimezone } = usePage().props;
    const fromProps: QueueData | null =
        propsSession === null
            ? null
            : {
                  session: propsSession,
                  counts: propsCounts,
                  appointments: propsAppointments,
                  call_next: propsCallNext,
                  reorder: propsReorder,
              };
    const polling = usePolling<QueueData>(
        queuePolling.url(propsSession?.id ?? 0),
        POLLING_INTERVAL_FAST_MS,
        {
            enabled: fromProps !== null,
            initialData: fromProps ?? undefined,
        },
    );
    const live =
        fromProps === null ? null : newerQueueData(polling.data, fromProps);
    const session = live?.session ?? null;
    const counts = live?.counts ?? propsCounts;
    const appointments = live?.appointments ?? propsAppointments;
    const callNextState = live?.call_next ?? propsCallNext;
    const reorder = live?.reorder ?? propsReorder;
    const [processing, setProcessing] = useState(false);
    const [actionError, setActionError] = useState<string | null>(null);
    const [reorderSnapshot, setReorderSnapshot] =
        useState<ReorderSnapshot | null>(null);
    const reordering = reorderSnapshot !== null;
    const [rowDialog, setRowDialog] = useState<RowDialog | null>(null);
    const [rowDialogOpen, setRowDialogOpen] = useState(false);
    const [delayDialog, setDelayDialog] = useState<DelayDialog | null>(null);
    const [delayDialogOpen, setDelayDialogOpen] = useState(false);
    const delayOutcome = useRef<DelayOutcome>(null);
    // Salinan flash `delayWhatsapp` (satu per simpanan) dan pop-up pemberitahuannya; polling tidak menyentuhnya [D-938].
    const [delayWhatsapp, setDelayWhatsapp] =
        useState<SessionDelayWhatsappTarget | null>(null);
    const [delayWhatsappOpen, setDelayWhatsappOpen] = useState(false);
    const pendingFocus = useRef<PendingFocus>(null);
    const callNextReason = reordering
        ? REORDERING_REASON
        : callNextState.reason;

    // Flash `delayWhatsapp` datang pada respons simpan jadwal mundur yang mengubah menit; disalin sekali, pop-up dibuka sesudah dialog jadwal mundur menutup.
    useEffect(() => {
        return router.on('flash', (event) => {
            const notice = (event as CustomEvent).detail?.flash
                ?.delayWhatsapp as
                | {
                      session_id: number;
                      history_ids: number[];
                      recipient_count: number;
                  }
                | undefined;

            if (notice) {
                setDelayWhatsapp({
                    sessionId: notice.session_id,
                    historyIds: notice.history_ids,
                    recipientCount: notice.recipient_count,
                });
            }
        });
    }, []);

    // Tombol aksi bisa hilang setelah props baru: fokus ke aksi baris yang sama, selain itu ke menu barisnya (D-149 butir 10).
    // Dijalankan setelah `processing` selesai: tombol nonaktif tidak bisa menerima fokus.
    useEffect(() => {
        const target = pendingFocus.current;

        if (target === null || processing) {
            return;
        }

        pendingFocus.current = null;

        if (target === 'reorder') {
            document
                .querySelector<HTMLElement>('[data-test="queue-reorder-start"]')
                ?.focus();

            return;
        }

        const id =
            target === 'called'
                ? appointments.find((a) => a.status === 'in_service')?.id
                : target.appointmentId;

        if (id === undefined) {
            return;
        }

        (
            document.querySelector<HTMLElement>(
                `[data-test="queue-action-${id}"]`,
            ) ??
            document.querySelector<HTMLElement>(
                `[data-test="queue-menu-${id}"]`,
            )
        )?.focus();
    }, [appointments, processing, reordering]);

    function openRowDialog(
        kind: RowDialog['kind'],
        appointment: QueueAppointment,
        trigger: string,
    ) {
        setActionError(null);
        setRowDialog({ kind, appointment, appointments, trigger });
        setRowDialogOpen(true);
    }

    /** Fokus kembali ke pemicu; bila pemicu sudah hilang (mis. rekomendasi baris yang kini Tidak Hadir), ke menu baris. */
    function focusRowTrigger(event: Event) {
        event.preventDefault();

        if (rowDialog === null) {
            return;
        }

        (
            document.querySelector<HTMLElement>(
                `[data-test="${rowDialog.trigger}"]`,
            ) ??
            document.querySelector<HTMLElement>(
                `[data-test="queue-menu-${rowDialog.appointment.id}"]`,
            )
        )?.focus();
    }

    function openDelayDialog(dialog: DelayDialog) {
        setActionError(null);
        delayOutcome.current = null;
        setDelayDialog(dialog);
        setDelayDialogOpen(true);
    }

    /** Fokus ke kandidat pertama yang ada dan aktif; tujuan yang tidak ada atau nonaktif jatuh ke judul bagian header [D-715]. */
    function focusFirst(candidates: string[]) {
        for (const testId of [...candidates, 'queue-header-title']) {
            const element = document.querySelector<HTMLButtonElement>(
                `[data-test="${testId}"]`,
            );

            if (element && !element.disabled) {
                element.focus();

                return;
            }
        }
    }

    /**
     * Fokus sesudah dialog jadwal mundur menutup: tutup tanpa simpan → pemicu; sesudah pasang atau ubah → "Ubah"; sesudah hapus → "Jadwal mundur".
     * Sesudah simpan yang membawa flash `delayWhatsapp`, pop-up pemberitahuan dibuka lebih dulu dan fokus menunggu sampai pop-up itu menutup [D-938].
     */
    function focusDelayTarget(event: Event) {
        event.preventDefault();

        const outcome = delayOutcome.current;

        if (outcome === 'saved' && delayWhatsapp !== null) {
            setDelayWhatsappOpen(true);

            return;
        }

        delayOutcome.current = null;
        focusFirst(
            outcome === 'saved'
                ? ['queue-delay-edit', 'queue-delay-open']
                : outcome === 'removed'
                  ? ['queue-delay-open']
                  : delayDialog === null
                    ? []
                    : [delayDialog.trigger],
        );
    }

    /** Sesudah pop-up pemberitahuan menutup, apa pun pilihannya: salinan dikosongkan dan fokus seperti sesudah simpan biasa [D-938]. */
    function focusAfterDelayWhatsapp(event: Event) {
        event.preventDefault();
        delayOutcome.current = null;
        setDelayWhatsapp(null);
        focusFirst(['queue-delay-edit', 'queue-delay-open']);
    }

    function closeReorder() {
        pendingFocus.current = 'reorder';
        setReorderSnapshot(null);
    }

    function post(url: string, focus: PendingFocus) {
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setActionError(null);
                    pendingFocus.current = focus;
                },
                // 422 aturan bisnis (D-147/D-148) → alert danger di atas tabel, tanpa toast ganda (design/04-components/05-overlays-feedback.md §7).
                onError: (errors) =>
                    setActionError(
                        errors.status ?? Object.values(errors)[0] ?? null,
                    ),
                onFinish: () => setProcessing(false),
            },
        );
    }

    function changeSession(value: string) {
        setActionError(null);
        router.get(
            show.url({ query: { session_id: value } }),
            {},
            { preserveScroll: true },
        );
    }

    // Tombol "Jadwal mundur" hanya untuk yang boleh mengelola dan selama belum ada tanda; sesudah itu "Ubah" dan "Hapus" di baris tanda [D-715].
    // Hak mengelola ikut polling, `delayForm` hanya ikut halaman: tombol yang butuh formulir tampil hanya bila `delayForm` ada, supaya tidak ada tombol yang tidak berbuat apa-apa.
    const showDelayButton =
        session !== null &&
        session.can_manage_delay &&
        session.delay === null &&
        delayForm !== null;
    // Sesi kosong = tabel tanpa pasien sama sekali dan alasan server `no_patient`: satu kalimat menjadi keterangan kedua tombol, bukan dua kalimat yang hampir sama [D-718].
    // Sesi yang hanya berisi pasien Selesai atau Tidak Hadir punya baris, jadi bukan sesi kosong.
    const emptySession =
        showDelayButton &&
        session !== null &&
        appointments.length === 0 &&
        session.delay_blocked_reason === NO_PATIENT_REASON;

    return (
        <>
            <Head title="Antrean" />

            <div className="space-y-6">
                <header data-test="queue-header" className="space-y-4">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Antrean
                    </h1>

                    {session && (
                        <div className="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                            <div className="flex min-w-0 items-start gap-3">
                                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                                    <ListOrdered
                                        aria-hidden
                                        className="size-5"
                                    />
                                </div>
                                <div className="min-w-0 space-y-1">
                                    <p
                                        data-test="queue-header-title"
                                        tabIndex={-1}
                                        className="text-base font-semibold break-words focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                                    >
                                        {session.doctor_name} ·{' '}
                                        {session.branch_name}
                                    </p>
                                    <p
                                        data-test="queue-session-meta"
                                        className="text-sm text-muted-foreground tabular-nums"
                                    >
                                        {formatLongDate(
                                            session.starts_at,
                                            session.branch_timezone,
                                        )}{' '}
                                        · {formatSessionTime(session)}
                                    </p>
                                </div>
                            </div>

                            {/* Ponsel: angka + tombol di bawah judul, tombol penuh lebar (design/03-layout-navigation.md §5). */}
                            <div className="flex flex-col gap-3 md:items-end">
                                <NowServingNumber
                                    value={session.now_serving_number}
                                />
                                {/* Ponsel: bertumpuk selebar layar, "Panggil berikutnya" di atas (design/03-layout-navigation.md §5 butir 5; pola queue-reorder-panel.tsx); ≥768px satu baris, aksi kedua di kiri tombol utama (butir 4). Urutan kode: Jadwal mundur dulu. */}
                                <div className="flex w-full flex-col-reverse gap-2 md:w-auto md:flex-row">
                                    {showDelayButton && delayForm !== null && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            data-test="queue-delay-open"
                                            disabled={
                                                session.delay_blocked_reason !==
                                                    null || processing
                                            }
                                            aria-describedby={
                                                session.delay_blocked_reason ===
                                                null
                                                    ? undefined
                                                    : 'queue-delay-blocked-reason'
                                            }
                                            className="h-11 w-full md:h-10 md:w-auto"
                                            onClick={() =>
                                                openDelayDialog({
                                                    kind: 'save',
                                                    target: {
                                                        sessionId: session.id,
                                                        doctorName:
                                                            session.doctor_name,
                                                        form: delayForm,
                                                        initial: null,
                                                    },
                                                    trigger: 'queue-delay-open',
                                                })
                                            }
                                        >
                                            Jadwal mundur
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        data-test="queue-call-next"
                                        disabled={
                                            !callNextState.enabled ||
                                            processing ||
                                            reordering
                                        }
                                        aria-describedby={
                                            emptySession
                                                ? 'queue-delay-blocked-reason'
                                                : callNextReason
                                                  ? 'queue-call-next-reason'
                                                  : undefined
                                        }
                                        className="h-11 w-full md:h-10 md:w-auto"
                                        onClick={() =>
                                            post(
                                                callNext.url(session.id),
                                                'called',
                                            )
                                        }
                                    >
                                        Panggil berikutnya
                                    </Button>
                                </div>
                                <div className={CALL_NEXT_REASON_SLOT}>
                                    {callNextReason && !emptySession && (
                                        <p
                                            id="queue-call-next-reason"
                                            data-test="queue-call-next-reason"
                                            className="text-muted-foreground"
                                        >
                                            {callNextReason}
                                        </p>
                                    )}
                                    {showDelayButton &&
                                        session.delay_blocked_reason !==
                                            null && (
                                            <p
                                                id="queue-delay-blocked-reason"
                                                data-test="queue-delay-blocked-reason"
                                                className="text-muted-foreground"
                                            >
                                                {session.delay_blocked_reason}
                                            </p>
                                        )}
                                </div>
                            </div>
                        </div>
                    )}
                </header>

                {session?.delay && (
                    <QueueDelayBar
                        delay={session.delay}
                        timeZone={session.branch_timezone}
                        canManage={session.can_manage_delay}
                        onEdit={
                            delayForm === null
                                ? null
                                : () =>
                                      openDelayDialog({
                                          kind: 'save',
                                          target: {
                                              sessionId: session.id,
                                              doctorName: session.doctor_name,
                                              form: delayForm,
                                              initial: session.delay,
                                          },
                                          trigger: 'queue-delay-edit',
                                      })
                        }
                        onRemove={() =>
                            openDelayDialog({
                                kind: 'remove',
                                sessionId: session.id,
                                trigger: 'queue-delay-remove',
                            })
                        }
                    />
                )}

                {sessions.length > 1 && (
                    <div
                        data-test="queue-session-picker"
                        className="grid min-w-0 grid-cols-1 gap-2 md:max-w-xl"
                    >
                        <Label htmlFor="queue-session">Sesi</Label>
                        <Select
                            value={
                                filters.session_id === null
                                    ? undefined
                                    : String(filters.session_id)
                            }
                            onValueChange={changeSession}
                            disabled={reordering}
                        >
                            <SelectTrigger
                                id="queue-session"
                                // Teks opsi panjang dibungkus, bukan melebarkan halaman di ponsel (design/03-layout-navigation.md §6). Pengecualian disengaja dari kit D-334:
                                // `text-clip` menimpa `truncate` kit pada elemen nilai (twMerge, satu grup text-overflow) sehingga tanpa "…".
                                className={SELECT_TRIGGER_WRAP}
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {sessions.map((option) => (
                                    <SelectItem
                                        key={option.id}
                                        value={String(option.id)}
                                        className={SELECT_ITEM}
                                    >
                                        {sessionOptionText(option)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}

                {session !== null &&
                    session.past_hours_unserved_count !== null && (
                        <QueuePastHoursBar
                            count={session.past_hours_unserved_count}
                        />
                    )}

                {/* Kartu angka (design/04-components/02-cards-alerts-badges.md §5): 4 kolom ≥768px, 2×2 ponsel. */}
                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    {QUEUE_COUNT_CARDS.map(({ key, label }) => (
                        <Card
                            key={key}
                            data-test={`queue-count-${key}`}
                            className="gap-0 border-0 bg-muted p-4 md:p-4"
                        >
                            <p className="text-sm text-muted-foreground">
                                {label}
                            </p>
                            <p
                                data-test={`queue-count-${key}-value`}
                                className="text-2xl font-bold tabular-nums"
                            >
                                {counts[key]}
                            </p>
                        </Card>
                    ))}
                </div>

                <section className="space-y-3">
                    {actionError && (
                        <Alert variant="danger" data-test="queue-error">
                            <AlertTitle>
                                Aksi antrean tidak dapat dilakukan
                            </AlertTitle>
                            <AlertDescription>{actionError}</AlertDescription>
                        </Alert>
                    )}

                    {session !== null && (
                        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <FreshnessIndicator
                                lastUpdatedAt={polling.lastUpdatedAt}
                                isStale={polling.isStale}
                                timeZone={session.branch_timezone}
                                onRetry={polling.refresh}
                                className="min-w-0 md:flex-1"
                            />
                            <div className={REORDER_START_SLOT}>
                                {reorder.enabled && !reordering && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        data-test="queue-reorder-start"
                                        disabled={processing}
                                        className="h-11 w-full md:h-10 md:w-auto"
                                        onClick={() => {
                                            setActionError(null);
                                            setReorderSnapshot({
                                                appointments,
                                                appointmentIds:
                                                    reorder.appointment_ids,
                                            });
                                        }}
                                    >
                                        <ArrowUpDown aria-hidden />
                                        Atur urutan
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}

                    {session !== null && reorderSnapshot !== null && (
                        <QueueReorderPanel
                            sessionId={session.id}
                            appointments={reorderSnapshot.appointments}
                            appointmentIds={reorderSnapshot.appointmentIds}
                            onClose={closeReorder}
                        />
                    )}

                    {reordering ? null : (
                        <QueueTable
                            appointments={session === null ? [] : appointments}
                            noSession={session === null}
                            timeZone={
                                session?.branch_timezone ?? clinicTimezone
                            }
                            processing={processing}
                            onAction={(appointment, action) =>
                                post(ACTION_URL[action](appointment.id), {
                                    appointmentId: appointment.id,
                                })
                            }
                            onMarkNoShow={(appointment) =>
                                openRowDialog(
                                    'no-show',
                                    appointment,
                                    // Dari rekomendasi baris `late` (fokus di tombolnya) atau dari menu baris.
                                    document.activeElement?.getAttribute(
                                        'data-test',
                                    ) === `mark-no-show-${appointment.id}`
                                        ? `mark-no-show-${appointment.id}`
                                        : `queue-menu-${appointment.id}`,
                                )
                            }
                            onRestore={(appointment) =>
                                openRowDialog(
                                    'restore',
                                    appointment,
                                    `queue-menu-${appointment.id}`,
                                )
                            }
                        />
                    )}
                </section>
            </div>

            {/* Dialog selalu terpasang agar fokus bisa dikembalikan setelah props berubah (pola staff/patients/show). */}
            <MarkNoShowDialog
                target={
                    rowDialog?.kind === 'no-show'
                        ? {
                              id: rowDialog.appointment.id,
                              patientName: rowDialog.appointment.patient_name,
                          }
                        : null
                }
                open={rowDialogOpen && rowDialog?.kind === 'no-show'}
                onOpenChange={setRowDialogOpen}
                onCloseAutoFocus={focusRowTrigger}
            />
            <SessionDelayDialog
                target={
                    delayDialog?.kind === 'save' ? delayDialog.target : null
                }
                open={delayDialogOpen && delayDialog?.kind === 'save'}
                onOpenChange={setDelayDialogOpen}
                onSaved={() => {
                    delayOutcome.current = 'saved';
                }}
                onCloseAutoFocus={focusDelayTarget}
            />
            <SessionDelayWhatsappDialog
                target={delayWhatsapp}
                open={delayWhatsappOpen && delayWhatsapp !== null}
                onOpenChange={setDelayWhatsappOpen}
                onCloseAutoFocus={focusAfterDelayWhatsapp}
            />
            <RemoveSessionDelayDialog
                target={
                    delayDialog?.kind === 'remove'
                        ? { sessionId: delayDialog.sessionId }
                        : null
                }
                open={delayDialogOpen && delayDialog?.kind === 'remove'}
                onOpenChange={setDelayDialogOpen}
                onRemoved={() => {
                    delayOutcome.current = 'removed';
                }}
                onCloseAutoFocus={focusDelayTarget}
            />
            <RestoreToQueueDialog
                target={
                    rowDialog?.kind === 'restore' ? rowDialog.appointment : null
                }
                appointments={rowDialog?.appointments ?? appointments}
                open={rowDialogOpen && rowDialog?.kind === 'restore'}
                onOpenChange={setRowDialogOpen}
                onCloseAutoFocus={focusRowTrigger}
            />
        </>
    );
}

QueueShow.layout = {
    breadcrumbs: [
        {
            title: 'Antrean',
            href: show(),
        },
    ],
};
