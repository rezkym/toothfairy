import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useRef } from 'react';
import { NeedsAttentionCard } from '@/components/dashboard/needs-attention-card';
import { TodaySessionList } from '@/components/dashboard/today-session-list';
import type { DashboardSession } from '@/components/dashboard/today-session-list';
import type { SessionDoctor } from '@/components/sessions/session-options';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { dashboard } from '@/routes/staff';
import { index as approvals } from '@/routes/staff/approvals';
import { show as queue } from '@/routes/staff/queue';
import { Card } from '@/components/ui/card';
import type { NeedsAttention } from '@/types/needs-attention';

type DashboardCounts = {
    pending_approval: number;
    registered_today: number;
    waiting: number;
    completed_today: number;
};

/** Props `staff/dashboard` (domains/04-booking/backend.md §5, D-123 pengingat + D-161 kartu/sesi/praktik). */
type Props = {
    pendingApprovalsReminderCount: number;
    dashboardCounts: DashboardCounts;
    todaySessions: DashboardSession[];
    handledDoctors: SessionDoctor[];
    nextQueueSessionId: number | null;
    /** Kartu "Perlu ditangani" (PK-26, PK-38, D-698); kunci ada selama pengguna memegang `schedules.manage` atau `queue.manage`, dan isinya per jenis menurut hak itu. */
    needsAttention?: NeedsAttention;
};

/** Kartu angka domains/04-booking/ui.md §2.7 butir (2), urutan dan definisi D-161. */
const COUNT_CARDS: { key: keyof DashboardCounts; label: string }[] = [
    { key: 'pending_approval', label: 'Menunggu persetujuan' },
    { key: 'registered_today', label: 'Terdaftar hari ini' },
    { key: 'waiting', label: 'Sedang menunggu' },
    { key: 'completed_today', label: 'Selesai hari ini' },
];

/**
 * `staff/dashboard` (domains/04-booking/ui.md §2.7, REPORT-01, BOOK-17, domains/04-booking/ui.md §1; teks D-124, D-162): (1) alert pengingat "N pendaftaran
 * menunggu untuk sesi hari ini" + "Tinjau" (D-124, tanpa alert bila 0); (2) kartu "Perlu ditangani" (PK-26, D-529; tanpa kartu bila tidak ada baris); (3) kartu angka 4 kolom (2×2 ponsel); (4) "Sesi
 * hari ini"; (5) "Dokter & cabang yang Anda tangani" (chip cabang). Tombol utama "Buka antrean" = sesi pilihan server
 * `nextQueueSessionId`. Tanpa izin `queue.manage` seksi (3) dan tombol utama tidak dirender (D-162 Q5). Tanpa polling.
 */
export default function Dashboard({
    pendingApprovalsReminderCount,
    dashboardCounts,
    todaySessions,
    handledDoctors,
    nextQueueSessionId,
    needsAttention,
}: Props) {
    const { auth } = usePage().props;
    const permissions = auth.user.permissions;
    const canManageQueue = permissions.includes('queue.manage');
    // Tujuan fokus bila kartu "perlu ditangani" hilang saat dialognya ditutup; pola wadah isi `pages/staff/appointments/show.tsx:44-49`.
    const contentRef = useRef<HTMLDivElement>(null);

    return (
        <>
            <Head title="Dashboard" />

            <div
                ref={contentRef}
                tabIndex={-1}
                data-test="dashboard-content"
                className="space-y-6 outline-hidden md:space-y-8"
            >
                <header className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Dashboard
                    </h1>

                    {/* Ponsel: tombol utama penuh lebar di bawah judul (design/03-layout-navigation.md §5). */}
                    {canManageQueue && nextQueueSessionId !== null && (
                        <Button
                            asChild
                            className="h-11 w-full md:h-10 md:w-auto md:self-end lg:self-auto"
                        >
                            <Link
                                href={queue({
                                    query: { session_id: nextQueueSessionId },
                                })}
                                data-test="dashboard-open-queue"
                            >
                                Buka antrean
                                <ArrowRight aria-hidden className="size-4" />
                            </Link>
                        </Button>
                    )}
                </header>

                {pendingApprovalsReminderCount > 0 && (
                    <Alert
                        variant="warning"
                        data-test="dashboard-pending-alert"
                    >
                        <AlertTitle>
                            {pendingApprovalsReminderCount} pendaftaran menunggu
                            untuk sesi hari ini
                        </AlertTitle>
                        <AlertDescription>
                            <Button
                                asChild
                                variant="outline"
                                className="mt-2 h-11 w-full md:h-10 md:w-auto"
                            >
                                <Link
                                    href={approvals()}
                                    data-test="dashboard-review"
                                >
                                    Tinjau
                                </Link>
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}

                {needsAttention !== undefined && (
                    <NeedsAttentionCard
                        needsAttention={needsAttention}
                        focusFallback={contentRef}
                    />
                )}

                {/* Kartu angka (design/04-components/02-cards-alerts-badges.md §5): 4 kolom ≥768px, 2×2 ponsel. */}
                <div className="grid grid-cols-2 gap-3 md:grid-cols-4 md:gap-4">
                    {COUNT_CARDS.map(({ key, label }) => (
                        <Card
                            key={key}
                            data-test={`dashboard-count-${key}`}
                            className="gap-3 border-0 bg-muted p-3 md:p-4"
                        >
                            {/* Label sebagai cip putih ala kartu angka referensi PNG. */}
                            <p className="w-fit rounded-lg bg-card px-2.5 py-1 text-xs font-semibold text-foreground shadow-xs">
                                {label}
                            </p>
                            <p
                                data-test={`dashboard-count-${key}-value`}
                                className="text-right text-3xl font-semibold tracking-tight tabular-nums"
                            >
                                {dashboardCounts[key]}
                            </p>
                        </Card>
                    ))}
                </div>

                {canManageQueue && (
                    <TodaySessionList
                        sessions={todaySessions}
                        canManageSchedules={permissions.includes(
                            'schedules.manage',
                        )}
                    />
                )}

                <HandledDoctorList doctors={handledDoctors} />
            </div>
        </>
    );
}

/**
 * Seksi "Dokter & cabang yang Anda tangani" (domains/04-booking/ui.md §2.7 butir (4), domains/04-booking/ui.md §1, D-162 Q7): daftar baris design/04-components/03-tables-lists.md §Daftar baris dan ringkasan,
 * avatar inisial + nama dokter + chip cabang (Badge neutral, pola `admin/doctors`). Kosong: bingkai + judul + satu kalimat.
 */
function HandledDoctorList({ doctors }: { doctors: SessionDoctor[] }) {
    const getInitials = useInitials();

    return (
        <Card
            role="region"
            data-test="dashboard-doctors"
            aria-labelledby="dashboard-doctors-title"
            className="gap-0"
        >
            <h2
                id="dashboard-doctors-title"
                className="text-base font-semibold"
            >
                Dokter &amp; cabang yang Anda tangani
            </h2>

            {doctors.length === 0 ? (
                <p className="mt-3 text-base text-muted-foreground">
                    Belum ada dokter atau cabang yang Anda tangani.
                </p>
            ) : (
                <ul className="mt-2 flex flex-col">
                    {doctors.map((doctor) => (
                        <li
                            key={doctor.id}
                            data-test={`dashboard-doctor-${doctor.id}`}
                            className="group/row flex items-start gap-3"
                        >
                            <Avatar
                                aria-hidden
                                className="mt-3 size-10 shrink-0"
                            >
                                <AvatarFallback className="bg-muted text-sm font-semibold text-foreground">
                                    {getInitials(
                                        doctor.display_name.replace(
                                            /^drg\.?\s+/i,
                                            '',
                                        ),
                                    )}
                                </AvatarFallback>
                            </Avatar>
                            <div className="flex min-h-16 min-w-0 flex-1 flex-col gap-2 border-b border-rule py-3 group-last/row:border-b-0">
                                <p className="text-base font-semibold break-words">
                                    {doctor.display_name}
                                </p>
                                <ul
                                    aria-label={`Cabang ${doctor.display_name}`}
                                    className="flex flex-wrap gap-1.5"
                                >
                                    {doctor.branches.map((branch) => (
                                        <li
                                            key={branch.id}
                                            className="max-w-full"
                                        >
                                            <Badge
                                                tone="neutral"
                                                className="max-w-full text-left break-words whitespace-normal"
                                            >
                                                {branch.name}
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
