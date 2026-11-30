import {
    Check,
    ClipboardCheck,
    ClipboardList,
    Pill,
    Stethoscope,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { cn } from '@/lib/utils';
import type { WizardStep } from '@/types/assistant-calendar';

/** Judul di stepper (langkah 4 disingkat, D-312 U5); judul penuh dipakai di isi langkah. */
export const EXAM_STEPS: {
    step: WizardStep;
    title: string;
    fullTitle: string;
    icon: LucideIcon;
}[] = [
    {
        step: 1,
        title: 'Keluhan & Pemeriksaan',
        fullTitle: 'Keluhan & Pemeriksaan',
        icon: ClipboardList,
    },
    {
        step: 2,
        title: 'Diagnosis & Tindakan',
        fullTitle: 'Diagnosis & Tindakan',
        icon: Stethoscope,
    },
    {
        step: 3,
        title: 'Obat & Lampiran',
        fullTitle: 'Obat & Lampiran',
        icon: Pill,
    },
    {
        step: 4,
        title: 'Ringkasan & Visibilitas',
        fullTitle: 'Ringkasan, Rekomendasi & Visibilitas',
        icon: ClipboardCheck,
    },
];

type StepState = 'pending' | 'active' | 'done';

const CIRCLE: Record<StepState, string> = {
    pending: 'border border-input bg-card text-muted-foreground',
    // Solid, bukan gradien; cincin putus-putus dekoratif bentuk D-114 (design/04 §15.2).
    active: 'bg-primary text-primary-foreground outline-2 outline-offset-2 outline-ring outline-dashed',
    done: 'bg-success-solid text-primary-foreground',
};

/**
 * Stepper wizard pemeriksaan (design/04 §15.2, D-312 U1/U4 (e), V3 §2.4): empat kolom sama lebar, tiap kolom lingkaran →
 * "LANGKAH n" → judul. Garis ±60% jarak antar-lingkaran: selesai `--success-solid`, kanan langkah aktif sebagian
 * `--primary` (dua `div`, bukan gradien), lainnya `--table-border`. `allDone` = sesaat sesudah Simpan.
 */
export function ExamStepper({
    currentStep,
    allDone = false,
}: {
    currentStep: WizardStep;
    allDone?: boolean;
}) {
    function stateOf(step: WizardStep): StepState {
        if (allDone || step < currentStep) {
            return 'done';
        }

        return step === currentStep ? 'active' : 'pending';
    }

    return (
        <ol
            aria-label={PANEL_TEXT.wizard.stepperLabel}
            className="grid grid-cols-4"
        >
            {EXAM_STEPS.map(({ step, title, icon: Icon }) => {
                const state = stateOf(step);

                return (
                    <li
                        key={step}
                        aria-current={state === 'active' ? 'step' : undefined}
                        className="relative flex flex-col items-center gap-1 px-1 text-center"
                    >
                        <span
                            data-test="step-circle"
                            data-state={state}
                            className={cn(
                                'flex size-8 items-center justify-center rounded-full',
                                CIRCLE[state],
                            )}
                        >
                            {state === 'done' ? (
                                <>
                                    <Check aria-hidden className="size-4" />
                                    <span className="sr-only">
                                        {PANEL_TEXT.wizard.stepDone}
                                    </span>
                                </>
                            ) : (
                                <Icon aria-hidden className="size-4" />
                            )}
                        </span>
                        <span className="mt-1 text-xs font-medium text-muted-foreground uppercase">
                            {PANEL_TEXT.wizard.stepLabel(step)}
                        </span>
                        <span className="text-sm font-semibold text-foreground">
                            {title}
                        </span>
                        {step < 4 && (
                            <StepConnector
                                state={connectorState(
                                    state,
                                    stateOf((step + 1) as WizardStep),
                                )}
                            />
                        )}
                    </li>
                );
            })}
        </ol>
    );
}

type ConnectorState = 'pending' | 'partial' | 'done';

function connectorState(left: StepState, right: StepState): ConnectorState {
    if (left === 'done' && right !== 'pending') {
        return 'done';
    }

    return left === 'active' ? 'partial' : 'pending';
}

/** Garis dari 70% kolom kiri sepanjang 60% lebar kolom (jarak di kedua ujung lingkaran). */
function StepConnector({ state }: { state: ConnectorState }) {
    return (
        <span
            aria-hidden="true"
            data-test="step-connector"
            data-state={state}
            className="absolute top-4 left-7/10 h-0.5 w-3/5 overflow-hidden rounded-full bg-table-border"
        >
            {state === 'done' && (
                <span className="block h-full w-full bg-success-solid" />
            )}
            {state === 'partial' && (
                <span className="block h-full w-1/2 bg-primary" />
            )}
        </span>
    );
}
