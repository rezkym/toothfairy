import type { KeyboardEvent } from 'react';

import { sortEntries } from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
    ToothSurfaceOption,
} from '@/components/odontogram/odontogram-options';
import { enterDelay } from '@/components/odontogram/odontogram-style';
import { PeriodontalSummary } from '@/components/odontogram/periodontal-summary';
import type { AdditionalSurfaceOption } from '@/components/odontogram/periodontal-data';
import type { PeriodontalExam } from '@/components/odontogram/periodontal-exam';
import type { PeriodontalSites } from '@/components/odontogram/periodontal-path';
import { toothInfo } from '@/components/odontogram/tooth-anatomy';
import { ToothDetailHeader } from '@/components/odontogram/tooth-detail-header';
import { inspectorLevel } from '@/components/odontogram/tooth-draft-form';
import { ToothDetailStage } from '@/components/odontogram/tooth-detail-stage';
import { ToothInspector } from '@/components/odontogram/tooth-inspector';
import { ToothScale } from '@/components/odontogram/tooth-scale';
import { useToothDraft } from '@/components/odontogram/use-tooth-draft';
import { cn } from '@/lib/utils';

/** Jeda masuk skala nomor gigi. */
const SCALE_ENTER_MS = 60;

/** Tiga kolom desktop: skala nomor gigi | meja kerja | panel kanan bertingkat. */
const DETAIL_COLUMNS =
    'lg:grid-cols-[3.5rem_minmax(0,1fr)_minmax(17rem,20rem)]';

/** Esc menutup layar detail, kecuali bila sedang mengetik catatan. */
function closeOnEscape(
    event: KeyboardEvent<HTMLDivElement>,
    onClose: () => void,
) {
    const target = event.target as HTMLElement;
    const typing =
        target.tagName === 'TEXTAREA' &&
        (target as HTMLTextAreaElement).value !== '';

    if (event.key === 'Escape' && !event.defaultPrevented && !typing) {
        event.preventDefault();
        onClose();
    }
}

/**
 * Layar detail satu gigi — "panggung" setinggi layar di desktop: skala nomor gigi | tiga tampak gigi dengan garis merah,
 * garis biru, area biru (bila ada data periodontal), dan skala mm | panel kanan bertingkat. Bertahap: dibuka = gigi + panel
 * ringkas; kategori dipilih = kotak putus-putus kosong; kondisi dipilih = kotak berlabel bisa dipilih dan mewarnai daerahnya.
 * "Terapkan" hanya mengubah draf (simpan lewat tombol tab, D-180 f). Esc = kembali.
 */
export function ToothDetail({
    tooth,
    teeth,
    entries,
    conditions,
    surfaces,
    additionalSurfaces = [],
    periodontal,
    periodontalExam,
    editable,
    timeZone,
    onApply,
    onSelectTooth,
    onClose,
}: {
    tooth: number;
    teeth: number[];
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    surfaces: ToothSurfaceOption[];
    /** Permukaan tambahan (akar, servikal, kelas 4); kosong = tidak ditawarkan. */
    additionalSurfaces?: AdditionalSurfaceOption[];
    /** Data periodontal gigi ini untuk garis dan area biru. */
    periodontal?: PeriodontalSites;
    periodontalExam?: PeriodontalExam;
    editable: boolean;
    timeZone: string;
    onApply: (tooth: number, entries: OdontogramDraftEntry[]) => void;
    onSelectTooth: (tooth: number, focusScale: boolean) => void;
    onClose: () => void;
}) {
    const toothEntries = sortEntries(
        entries.filter((entry) => entry.tooth_number === tooth),
    );
    const info = toothInfo(tooth);
    const draft = useToothDraft(tooth);
    const level = inspectorLevel(draft.form, draft.groupKey);
    const allSurfaces = [...surfaces, ...additionalSurfaces];

    return (
        <div
            data-test="tooth-detail"
            className="odo-detail flex min-w-0 flex-col gap-3 lg:h-full lg:gap-2"
            onKeyDown={(event) => closeOnEscape(event, onClose)}
        >
            <ToothDetailHeader tooth={tooth} info={info} onClose={onClose} />
            <div
                className={cn(
                    'grid min-h-0 flex-1 grid-cols-[minmax(0,1fr)] gap-4',
                    DETAIL_COLUMNS,
                )}
            >
                <ToothScale
                    teeth={teeth}
                    active={tooth}
                    recorded={
                        new Set(entries.map((entry) => entry.tooth_number))
                    }
                    style={enterDelay(SCALE_ENTER_MS)}
                    onSelect={onSelectTooth}
                />
                <ToothDetailStage
                    tooth={tooth}
                    level={level}
                    editable={editable}
                    form={draft.form}
                    entries={toothEntries}
                    conditions={conditions}
                    surfaces={surfaces}
                    additionalSurfaces={additionalSurfaces}
                    periodontal={periodontal}
                    periodontalExam={periodontalExam}
                    onFormChange={draft.setForm}
                />
                <ToothInspector
                    tooth={tooth}
                    info={info}
                    entries={toothEntries}
                    conditions={conditions}
                    surfaces={allSurfaces}
                    editable={editable}
                    timeZone={timeZone}
                    form={draft.form}
                    groupKey={draft.groupKey}
                    periodontal={
                        periodontalExam && (
                            <PeriodontalSummary
                                tooth={tooth}
                                detail={periodontalExam.detail}
                                measurements={periodontalExam.measurements}
                                onOpen={periodontalExam.onOpen}
                            />
                        )
                    }
                    className="odo-enter lg:min-h-0 lg:overflow-y-auto"
                    onFormChange={draft.setForm}
                    onGroupChange={draft.setGroupKey}
                    onApply={(next) => {
                        onApply(tooth, next);
                        draft.reset();
                    }}
                />
            </div>
        </div>
    );
}
