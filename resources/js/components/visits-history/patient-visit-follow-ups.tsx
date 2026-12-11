import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import { PatientFollowUpRow } from '@/components/follow-ups/patient-follow-up-list';
import { Card } from '@/components/ui/card';

/**
 * Jadwal kontrol kunjungan ini (domains/06-clinical-records/ui.md §2.7 `patient/visits/show` "kontrol berikutnya", MED-07, D-191 a, D-192 d/f): judul
 * "Jadwal kontrol", baris `PatientFollowUpRow` (D-190 d) dalam urutan server (D-189). Kosong: bingkai + kalimat.
 */
export function PatientVisitFollowUps({
    followUps,
}: {
    followUps: PatientFollowUp[];
}) {
    return (
        <Card
            role="region"
            data-test="patient-visit-follow-ups"
            aria-labelledby="patient-visit-follow-ups-title"
        >
            <h2
                id="patient-visit-follow-ups-title"
                className="text-base font-semibold"
            >
                Jadwal kontrol
            </h2>
            {followUps.length === 0 ? (
                <p className="text-base text-muted-foreground">
                    Belum ada jadwal kontrol untuk kunjungan ini.
                </p>
            ) : (
                <ul className="flex flex-col">
                    {followUps.map((followUp) => (
                        <PatientFollowUpRow
                            key={followUp.id}
                            followUp={followUp}
                            testId={`patient-visit-follow-up-${followUp.id}`}
                        />
                    ))}
                </ul>
            )}
        </Card>
    );
}
