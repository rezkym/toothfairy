import { Link } from '@inertiajs/react';

import { CONTROL_SIZE } from '@/components/form-sheet';
import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import { PatientFollowUpRow } from '@/components/follow-ups/patient-follow-up-list';
import { Button } from '@/components/ui/button';
import { index as followUps } from '@/routes/patient/follow-ups';

/**
 * Kartu "Kontrol berikutnya" Beranda pasien (design/06 §3 butir 4, design/03 §3 "kartu pengingat", D-189 `nextFollowUp`,
 * D-190 a/c): selalu tampil — satu baris kontrol terdekat seluruh keluarga, atau "Belum ada jadwal kontrol berikutnya.";
 * tautan ghost "Lihat jadwal kontrol" ke `patient/follow-ups/index` di kepala kartu. Tanpa tombol utama (satu per layar:
 * "Daftar ke dokter" sudah di header Beranda).
 */
export function NextFollowUpCard({
    followUp,
}: {
    followUp: PatientFollowUp | null;
}) {
    return (
        <section
            data-test="next-follow-up"
            aria-labelledby="next-follow-up-title"
            className="rounded-2xl border border-border bg-card p-4 md:p-5"
        >
            <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                <h2 id="next-follow-up-title" className="text-lg font-semibold">
                    Kontrol berikutnya
                </h2>
                <Button
                    asChild
                    variant="ghost"
                    className={`${CONTROL_SIZE} -mr-3 px-3`}
                >
                    <Link href={followUps()} data-test="next-follow-up-link">
                        Lihat jadwal kontrol
                    </Link>
                </Button>
            </div>

            {followUp === null ? (
                <p className="mt-2 text-base text-muted-foreground">
                    Belum ada jadwal kontrol berikutnya.
                </p>
            ) : (
                <ul className="mt-1 flex flex-col">
                    <PatientFollowUpRow
                        followUp={followUp}
                        testId={`next-follow-up-${followUp.id}`}
                    />
                </ul>
            )}
        </section>
    );
}
