import { BreakableLabel } from '@/components/odontogram/breakable-label';
import { conditionColor } from '@/components/odontogram/odontogram-marks';
import { conditionAbbreviation } from '@/components/odontogram/odontogram-options';
import type { ToothConditionOption } from '@/components/odontogram/odontogram-options';
import { FOCUS_RING_WITHIN } from '@/components/odontogram/odontogram-style';
import { ToothIcon } from '@/components/odontogram/tooth-icons';
import type { ToothIconVariant } from '@/components/odontogram/tooth-icons';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Ikon garis gigi per kelompok kartu; kelompok tak dikenal memakai "other". */
const GROUP_ICON: Record<string, ToothIconVariant> = {
    missing: 'missing',
    pathology: 'pathology',
    restoration: 'restoration',
    healthy: 'healthy',
    other: 'other',
};

export const groupIcon = (groupKey: string): ToothIconVariant =>
    GROUP_ICON[groupKey] ?? 'other';

/**
 * Kartu: padding samping kecil (4px) agar kata terpanjang ("(berlubang)", "Kosongkan", "Jembatan/") muat di kartu 3 kolom;
 * teks 14px tetap.
 */
const CARD =
    'odo-panel-card flex h-auto md:h-auto min-h-24 min-w-0 cursor-pointer flex-col items-center whitespace-normal justify-center gap-2 rounded-2xl px-1 py-2.5 has-[>svg]:px-1 text-center text-sm leading-tight font-medium shadow-none transition-[background-color,border-color,box-shadow,transform,color] duration-300 ease-out active:scale-95';

/** Isi teks kartu: selalu di dalam kartu (seimbang; kata yang tetap terlalu panjang dipatah, tidak keluar). */
const CARD_TEXT =
    'grid w-full min-w-0 gap-0.5 text-balance [overflow-wrap:anywhere]';

/** Satu warna aksen: label tinta, ikon garis warna aksi. */
const CARD_IDLE =
    'border border-input bg-card text-foreground hover:-translate-y-0.5 hover:bg-card hover:shadow-soft [&_svg]:text-primary';

const CARD_ON =
    'border border-transparent bg-primary text-primary-foreground shadow-primary';

/** Kartu kondisi (radio native, D-261): ikon di tengah, singkatan + label; nama aksesibel = "SOU Sehat/normal". */
export function ConditionCard({
    condition,
    checked,
    icon,
    onChoose,
}: {
    condition: ToothConditionOption;
    checked: boolean;
    icon: ToothIconVariant;
    onChoose: () => void;
}) {
    return (
        <label
            className={cn(
                CARD,
                FOCUS_RING_WITHIN,
                checked ? CARD_ON : CARD_IDLE,
            )}
        >
            <input
                type="radio"
                name="tooth_condition_id"
                value={condition.id}
                checked={checked}
                onChange={onChoose}
                className="sr-only"
            />
            <ToothIcon
                variant={icon}
                color={
                    checked
                        ? undefined
                        : conditionColor(condition.id, [condition])
                }
                className="size-8"
            />
            <span className={CARD_TEXT}>
                <span className="text-xs font-semibold opacity-80">
                    {conditionAbbreviation(condition)}
                </span>{' '}
                <span>
                    <BreakableLabel text={condition.label} />
                </span>
            </span>
        </label>
    );
}

/** Kartu tingkat pertama berupa tombol (membuka kelompok / mengosongkan gigi). */
export function ActionCard({
    icon,
    label,
    hint,
    disabled = false,
    testId,
    onClick,
}: {
    icon: ToothIconVariant;
    label: string;
    hint?: string;
    disabled?: boolean;
    testId?: string;
    onClick: () => void;
}) {
    return (
        <Button
            type="button"
            variant="outline"
            data-test={testId}
            disabled={disabled}
            onClick={onClick}
            className={cn(
                CARD,
                CARD_IDLE,
                // Nonaktif tetap terbaca: batas putus-putus + tinta abu tua, bukan teks abu samar.
                'disabled:border-dashed disabled:bg-transparent disabled:text-muted-foreground disabled:opacity-100 disabled:[&_svg]:text-muted-foreground',
            )}
        >
            <ToothIcon variant={icon} className="size-8" />
            <span className={CARD_TEXT}>
                <span>
                    <BreakableLabel text={label} />
                </span>
                {hint !== undefined && (
                    <span className="text-xs text-muted-foreground">
                        {hint}
                    </span>
                )}
            </span>
        </Button>
    );
}
