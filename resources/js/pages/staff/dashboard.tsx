import { Head, Link } from '@inertiajs/react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { index as approvals } from '@/routes/staff/approvals';
import { dashboard } from '@/routes/staff';

/** Props `staff/dashboard` (03-system-design §2.2, D-123): hanya hitungan pengingat; isi lain = T5.7. */
type Props = {
    pendingApprovalsReminderCount: number;
};

/**
 * `staff/dashboard` (design/06 §4 butir (1), BOOK-17, teks D-124): alert warning "N pendaftaran menunggu untuk sesi
 * hari ini" + "Tinjau" ke daftar persetujuan; tanpa alert dan tanpa placeholder bila N = 0. Kartu angka, sesi hari ini,
 * dan dokter & cabang dikerjakan di T5.7 [D-28].
 */
export default function Dashboard({ pendingApprovalsReminderCount }: Props) {
    return (
        <>
            <Head title="Dashboard" />

            <div className="space-y-6">
                <header>
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Dashboard
                    </h1>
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
            </div>
        </>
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
