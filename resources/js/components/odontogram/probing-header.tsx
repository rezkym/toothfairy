import { X } from 'lucide-react';
import type { Ref } from 'react';

import {
    READ_ONLY_STATUS_TEXT,
    SAVE_STATUS_TEXT,
} from '@/components/odontogram/probing-save-state';
import type { ProbingSaveState } from '@/components/odontogram/probing-save-state';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Judul panel probing (ukuran 22px dari eksperimen yang disetujui; belum ada token judul, usulan di catatan jalur). */
const TITLE_CLASS =
    'text-[22px] leading-7 font-semibold tracking-tight tabular-nums outline-hidden';

/** Judul "Gigi n", status simpan otomatis (dengan "Coba lagi" saat galat), dan tombol tutup. */
export function ProbingHeader({
    tooth,
    editable,
    saveState,
    headingRef,
    onRetry,
    onClose,
}: {
    tooth: number;
    editable: boolean;
    saveState: ProbingSaveState;
    headingRef: Ref<HTMLHeadingElement>;
    onRetry: () => void;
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
                    {editable
                        ? SAVE_STATUS_TEXT[saveState]
                        : READ_ONLY_STATUS_TEXT}
                    {editable && saveState === 'error' && (
                        <Button
                            type="button"
                            variant="link"
                            onClick={onRetry}
                            className="ml-2 h-auto p-0 text-xs font-semibold text-inherit underline md:h-auto"
                        >
                            Coba lagi
                        </Button>
                    )}
                </p>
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
