import { AdminListSection } from '@/components/admin/admin-list-section';
import type { BranchOption } from '@/components/doctors/branch-field';
import { DoctorActionsProvider } from '@/components/doctors/doctor-actions-context';
import type { DoctorActions } from '@/components/doctors/doctor-actions-context';
import { doctorColumns } from '@/components/doctors/doctor-columns';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/admin/doctors';

/** Bentuk DoctorResource (domains/02-access-organization/backend.md §5, D-78). */
export type Doctor = {
    id: number;
    name: string;
    display_name: string;
    /** Admin cabang: hanya cabangnya, dengan status praktik di cabang itu (D-244 P6). */
    branches: (BranchOption & { practice_active?: boolean })[];
    late_after_minutes: number | null;
    assistants_count: number;
    is_active: boolean;
};

/**
 * Daftar dokter `admin/doctors` (domains/02-access-organization/ui.md §2.2, SCHED-02, OPS-07; teks D-79, D-231, D-255, D-265): kolom cari otomatis dan Data
 * Table berpaginasi (`AdminListSection`) dengan kolom di `doctor-columns`. Dialog dan sheet aksinya dimiliki halaman.
 */
export function DoctorTable({
    doctors,
    q,
    ...actions
}: DoctorActions & { doctors: Paginated<Doctor>; q: string | null }) {
    return (
        <DoctorActionsProvider value={actions}>
            <AdminListSection
                id="doctor"
                data-test="doctor-table"
                noun="dokter"
                search={{ label: 'Cari dokter', placeholder: 'Nama dokter' }}
                url={index.url()}
                q={q}
                list={doctors}
                columns={doctorColumns}
                getRowId={(doctor) => String(doctor.id)}
                emptyText="Belum ada dokter. Tambah dokter agar pasien bisa mendaftar ke jadwalnya."
                paginationLabel="Halaman daftar dokter"
                rowProps={(doctor) => ({
                    'data-test': `doctor-${doctor.id}`,
                    className: 'grid-cols-[minmax(0,1fr)_auto_auto]',
                })}
            />
        </DoctorActionsProvider>
    );
}
