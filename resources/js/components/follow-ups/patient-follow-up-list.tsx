import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import { FollowUpStatusBadge } from '@/components/follow-ups/follow-up-status-badge';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Card } from '@/components/ui/card';
import { useInitials } from '@/hooks/use-initials';
import { formatLongCalendarDate } from '@/lib/format-date';

/**
 * Satu baris jadwal kontrol pasien (design/04 §7.2, teks D-190 d): avatar inisial, nama pasien (selalu disebut, design/07 §6),
 * "Kontrol {tanggal lengkap}" (tanggal lokal cabang tanpa konversi, D-189) atau "Tanggal kontrol belum ditentukan",
 * "dokter · cabang", Saran kontrol utuh, badge status. Bukan tautan: tidak ada route detail kontrol (D-189).
 */
export function PatientFollowUpRow({
    followUp,
    testId,
}: {
    followUp: PatientFollowUp;
    testId: string;
}) {
    const getInitials = useInitials();

    return (
        <li data-test={testId} className="group/row flex items-start gap-3">
            <Avatar className="mt-3 size-10 shrink-0">
                <AvatarFallback className="bg-muted text-sm font-semibold text-foreground">
                    {getInitials(followUp.patient_name)}
                </AvatarFallback>
            </Avatar>

            <div className="grid min-h-16 min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-1 border-b border-rule py-3 group-last/row:border-b-0">
                <div className="min-w-0 space-y-1">
                    <p className="text-base font-semibold break-words">
                        {followUp.patient_name}
                    </p>
                    <p className="text-sm break-words text-foreground tabular-nums">
                        {followUp.due_on === null
                            ? 'Tanggal kontrol belum ditentukan'
                            : `Kontrol ${formatLongCalendarDate(followUp.due_on)}`}
                    </p>
                    <p className="text-sm break-words text-muted-foreground">
                        {`${followUp.doctor_name} · ${followUp.branch_name}`}
                    </p>
                    {followUp.note !== null && (
                        <p className="text-sm break-words whitespace-pre-line text-muted-foreground">
                            {followUp.note}
                        </p>
                    )}
                </div>

                <FollowUpStatusBadge
                    status={followUp.status}
                    statusLabel={followUp.status_label}
                    className="self-start"
                />
            </div>
        </li>
    );
}

/**
 * Daftar `patient/follow-ups/index` (design/06 §3, MED-07, D-189, D-190): seluruh anggota keluarga dalam urutan server, kartu
 * dasar berbingkai (design/04 §3); kosong = bingkai + "Belum ada jadwal kontrol." (design/04 §10).
 */
export function PatientFollowUpList({
    followUps,
    emptyText = 'Belum ada jadwal kontrol.',
}: {
    followUps: PatientFollowUp[];
    emptyText?: string;
}) {
    return (
        <Card
            role="region"
            data-test="patient-follow-ups"
            aria-label="Daftar jadwal kontrol"
        >
            {followUps.length === 0 ? (
                <p className="text-base text-muted-foreground">{emptyText}</p>
            ) : (
                <ul className="-my-1 flex flex-col">
                    {followUps.map((followUp) => (
                        <PatientFollowUpRow
                            key={followUp.id}
                            followUp={followUp}
                            testId={`patient-follow-up-${followUp.id}`}
                        />
                    ))}
                </ul>
            )}
        </Card>
    );
}
