import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import {
    SELECT_ITEM,
    SELECT_TRIGGER_WRAP,
} from '@/components/schedules/practice-fields';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { CalendarAppointment } from '@/types/assistant-calendar';

/**
 * Pemilih "Posisi di antrean" urut ulang (domains/08-assistant-calendar/ui-calendar-grid.md §3.7): "Paling depan" atau "Setelah nomor {n} · {nama}" untuk kotak lain
 * yang bisa diurutkan. Nilai panjang dibungkus (pengecualian D-334 (5), D-387).
 */
export function MovePositionSelect({
    position,
    siblings,
    onChange,
}: {
    position: number;
    siblings: CalendarAppointment[];
    onChange: (position: number) => void;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="move-position">{PANEL_TEXT.move.position}</Label>
            <Select
                value={String(position)}
                onValueChange={(value) => onChange(Number(value))}
            >
                <SelectTrigger
                    id="move-position"
                    className={`${SELECT_TRIGGER_WRAP} md:py-1.5`}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {[null, ...siblings].map((box, index) => (
                        <SelectItem
                            key={box?.id ?? 'first'}
                            value={String(index)}
                            className={SELECT_ITEM}
                        >
                            {box === null
                                ? PANEL_TEXT.move.positionFirst
                                : PANEL_TEXT.move.positionAfter(
                                      box.queue_number,
                                      box.patient_name,
                                  )}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
