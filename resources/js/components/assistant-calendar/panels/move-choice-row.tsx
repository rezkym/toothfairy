/** Satu baris radio grup "Tujuan"; sesi yang tidak tersedia nonaktif dengan alasan server di bawahnya. */
export function MoveChoiceRow({
    label,
    detail = null,
    disabled = false,
    reason = null,
    checked,
    onChange,
}: {
    label: string;
    detail?: string | null;
    disabled?: boolean;
    /** Alasan server `move_target.reason` bila sesi tidak tersedia. */
    reason?: string | null;
    checked: boolean;
    onChange: () => void;
}) {
    return (
        <label className="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-border bg-card px-3 py-2.5 has-checked:border-primary has-checked:bg-primary-soft has-disabled:cursor-not-allowed has-disabled:bg-muted md:min-h-10">
            <input
                type="radio"
                name="move-destination"
                checked={checked}
                disabled={disabled}
                onChange={onChange}
                className="mt-0.5 size-4 shrink-0 accent-primary"
            />
            <span className="min-w-0 text-sm">
                <span className="block tabular-nums">{label}</span>
                {detail !== null && (
                    <span className="block text-muted-foreground tabular-nums">
                        {detail}
                    </span>
                )}
                {disabled && reason !== null && (
                    <span className="block text-muted-foreground">
                        {reason}
                    </span>
                )}
            </span>
        </label>
    );
}
