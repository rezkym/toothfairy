import { Link } from '@inertiajs/react';

import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import { PatientFollowUpRow } from '@/components/follow-ups/patient-follow-up-list';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { index as followUps } from '@/routes/patient/follow-ups';

/**
 * Kartu "Kontrol berikutnya" Beranda pasien (domains/06-clinical-records/ui.md §2.7, design/03-layout-navigation.md §3 "kartu pengingat", D-189 `nextFollowUp`,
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
        <Card
            role="region"
            data-test="next-follow-up"
            aria-labelledby="next-follow-up-title"
        >
            <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                <h2 id="next-follow-up-title" className="text-lg font-semibold">
                    Kontrol berikutnya
                </h2>
                <Button asChild variant="ghost" className="-mr-3 px-3">
                    <Link href={followUps()} data-test="next-follow-up-link">
                        Lihat jadwal kontrol
                    </Link>
                </Button>
            </div>

            {followUp === null ? (
                <p className="text-base text-muted-foreground">
                    Belum ada jadwal kontrol berikutnya.
                </p>
            ) : (
                <ul className="flex flex-col">
                    <PatientFollowUpRow
                        followUp={followUp}
                        testId={`next-follow-up-${followUp.id}`}
                    />
                </ul>
            )}
        </Card>
    );
}
