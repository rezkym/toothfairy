import { TimerOff } from 'lucide-react';
import { pastPracticeHoursText } from '@/components/sessions/session-options';
import { Card } from '@/components/ui/card';

/**
 * Baris tanda "Melewati jam praktik" tepat di atas kartu angka antrean (domains/05-queue/ui.md §2, D-523, D-782): satu kalimat dengan jumlah pasien yang belum
 * dilayani, di kartu `border-0 bg-muted` seperti kartu angka. Bukan badge (kalimatnya tidak muat di 390px) dan bukan alert; tanpa live region karena
 * polling tidak diumumkan (design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis). Dirender hanya bila server mengirim angka.
 */
export function QueuePastHoursBar({ count }: { count: number }) {
    return (
        <Card
            data-test="queue-past-hours-bar"
            className="flex-row items-start gap-2 border-0 bg-muted p-4 text-warning-foreground md:p-4"
        >
            <TimerOff aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            <p className="min-w-0 text-sm font-medium break-words">
                {pastPracticeHoursText(count)}
            </p>
        </Card>
    );
}
