import { X } from 'lucide-react';
import type { Ref } from 'react';

import {
    READ_ONLY_STATUS_TEXT,
    SAVE_STATUS_TEXT,
} from '@/components/odontogram/probing-save-state';
import type { ProbingSaveState } from '@/components/odontogram/probing-save-state';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Judul panel probing: ukuran dari token `--odo-text-title-md`. */
const TITLE_CLASS =
    'text-(length:--odo-text-title-md) leading-7 font-semibold tracking-tight tabular-nums outline-hidden';

const STATUS_LINK =
    'ml-2 h-auto p-0 text-xs font-semibold text-inherit underline md:h-auto';

/**
 * Baris status panel probing: status simpan otomatis (dengan "Coba lagi" saat galat) dan pesan gigi yang berhenti disimpan
 * (dengan "Muat ulang"). Bila gigi yang tampil berhenti disimpan, hanya pesannya yang tampil.
 */
function ProbingStatus({
    editable,
    saveState,
    toothLines,
    isBlocked,
    onRetry,
    onReload,
}: {
    editable: boolean;
    saveState: ProbingSaveState;
    toothLines: string[];
    isBlocked: boolean;
    onRetry: () => void;
    onReload: () => void;
}) {
    return (
        <p
            role="status"
            data-test="probing-status"
            className={cn(
                'min-h-5 text-xs',
                saveState === 'error'
                    ? 'text-danger-foreground'
                    : 'text-muted-foreground',
            )}
        >
            {!editable && READ_ONLY_STATUS_TEXT}
            {editable && !isBlocked && SAVE_STATUS_TEXT[saveState]}
            {editable && !isBlocked && saveState === 'error' && (
                <Button
                    type="button"
                    variant="link"
                    onClick={onRetry}
                    className={STATUS_LINK}
                >
                    Coba lagi
                </Button>
            )}
            {toothLines.length > 0 && (
                <span className="block text-danger-foreground">
                    {toothLines.map((line, index) => (
                        <span key={line} className={cn(index > 0 && 'block')}>
                            {line}
                        </span>
                    ))}
                    <Button
                        type="button"
                        variant="link"
                        onClick={onReload}
                        className={STATUS_LINK}
                    >
                        Muat ulang
                    </Button>
                </span>
            )}
        </p>
    );
}

/** Judul "Gigi n", baris status simpan, dan tombol tutup. */
export function ProbingHeader({
    tooth,
    editable,
    saveState,
    toothLines,
    isBlocked,
    headingRef,
    onRetry,
    onReload,
    onClose,
}: {
    tooth: number;
    editable: boolean;
    saveState: ProbingSaveState;
    toothLines: string[];
    isBlocked: boolean;
    headingRef: Ref<HTMLHeadingElement>;
    onRetry: () => void;
    onReload: () => void;
    onClose: () => void;
}) {
    return (
        <div className="flex items-center gap-2 px-4 pt-4 pb-2">
            <div className="min-w-0">
                <h3
                    id="probing-title"
                    ref={headingRef}
                    tabIndex={-1}
                    className={TITLE_CLASS}
                >
                    {`Gigi ${tooth}`}
                </h3>
                <ProbingStatus
                    editable={editable}
                    saveState={saveState}
                    toothLines={toothLines}
                    isBlocked={isBlocked}
                    onRetry={onRetry}
                    onReload={onReload}
                />
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label="Tutup pemeriksaan periodontal"
                data-test="probing-close"
                onClick={onClose}
                className="ml-auto shrink-0 rounded-full text-muted-foreground hover:bg-card hover:text-foreground"
            >
                <X aria-hidden className="size-5" />
            </Button>
        </div>
    );
}
