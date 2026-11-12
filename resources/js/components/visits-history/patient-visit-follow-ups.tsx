import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import { PatientFollowUpRow } from '@/components/follow-ups/patient-follow-up-list';

/**
 * Jadwal kontrol kunjungan ini (design/06 §3 `patient/visits/show` "kontrol berikutnya", MED-07, D-191 a, D-192 d/f): judul
 * "Jadwal kontrol", baris `PatientFollowUpRow` (D-190 d) dalam urutan server (D-189). Kosong: bingkai + kalimat.
 */
export function PatientVisitFollowUps({
    followUps,
}: {
    followUps: PatientFollowUp[];
}) {
    return (
        <section
            data-test="patient-visit-follow-ups"
            aria-labelledby="patient-visit-follow-ups-title"
            className="rounded-2xl border border-border bg-card p-4 md:p-5"
        >
            <h2
                id="patient-visit-follow-ups-title"
                className="text-base font-semibold"
            >
                Jadwal kontrol
            </h2>
            {followUps.length === 0 ? (
                <p className="mt-3 text-base text-muted-foreground">
                    Belum ada jadwal kontrol untuk kunjungan ini.
                </p>
            ) : (
                <ul className="mt-1 flex flex-col">
                    {followUps.map((followUp) => (
                        <PatientFollowUpRow
                            key={followUp.id}
                            followUp={followUp}
                            testId={`patient-visit-follow-up-${followUp.id}`}
                        />
                    ))}
                </ul>
            )}
        </section>
    );
}
