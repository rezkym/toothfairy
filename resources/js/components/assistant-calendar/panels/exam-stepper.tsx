import { ClipboardCheck, ClipboardList, Pill, Stethoscope } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';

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
type ConnectorState = 'pending' | 'running' | 'done';
type Snapshot = { step: WizardStep; allDone: boolean };

// Warna D-320 (domains/08-assistant-calendar/ui-panels.md §3.11 "Stepper lembut v2", A1 §5): satu sumber per keadaan; border Selesai dan cincin Aktif 1px
// (kelas skala; 1.5px dokumen tidak ada di skala, jawaban orchestrator msg_cfac8d13ef19).
const CIRCLE: Record<StepState, string> = {
    pending: 'border border-input bg-card text-muted-foreground',
    active: 'border-2 border-primary bg-primary-soft text-primary outline-1 outline-offset-2 outline-primary outline-dashed',
    done: 'border border-success-border bg-success-soft text-success-solid',
};
// Gerak: hanya warna/transform/stroke-dashoffset dengan token `--motion-stepper-*` + `--motion-panel-ease`; reduced
// motion = langsung (design/02-design-tokens-ukuran.md §7.5, design/02-design-tokens.md §10).
const CIRCLE_MOTION =
    'transition-colors duration-(--motion-stepper-duration) ease-(--motion-panel-ease) motion-reduce:animate-none motion-reduce:transition-none';
const FILL_MOTION =
    'transition-transform duration-(--motion-stepper-fill) ease-(--motion-panel-ease) motion-reduce:transition-none';
const COLOR_MOTION =
    'transition-colors duration-(--motion-stepper-duration) ease-(--motion-panel-ease) motion-reduce:transition-none';
const ICON_MOTION =
    'transition-opacity duration-(--motion-stepper-duration) ease-(--motion-panel-ease) motion-reduce:transition-none';
// Tafsiran A (jawaban orchestrator msg_b31c959ead58): garis kanan langkah aktif setengah `--primary`; selesai penuh.
const FILL_SCALE: Record<ConnectorState, string> = {
    pending: 'scale-x-0',
    running: 'scale-x-50',
    done: 'scale-x-100',
};
const FILL_COLOR: Record<ConnectorState, string> = {
    pending: 'bg-primary',
    running: 'bg-primary',
    done: 'bg-success-border',
};

/**
 * Jeda per perubahan keadaan (urutan domains/08-assistant-calendar/ui-panels.md §3.11, total ±450ms). Lanjut: lingkaran lama 0ms, garis lama mengisi
 * 100ms lalu berwarna selesai 400ms, lingkaran baru (+ `scale` 0,92→1) dan garis berikutnya 250ms. Sebelumnya: kebalikan
 * (lingkaran/garis yang mundur 0ms, garis lama berwarna kembali 0ms lalu menyusut 100ms, lingkaran tujuan 250ms).
 */
const CIRCLE_DELAY: Partial<Record<string, string>> = {
    'pending>active': 'delay-250',
    'done>active': 'delay-250',
};
const FILL_DELAY: Partial<Record<string, string>> = {
    'running>done': 'delay-100',
    'pending>running': 'delay-250',
    'done>running': 'delay-100',
};
const COLOR_DELAY: Partial<Record<string, string>> = {
    'running>done': 'delay-400',
};

function stepState(
    { step: current, allDone }: Snapshot,
    step: WizardStep,
): StepState {
    if (allDone || step < current) {
        return 'done';
    }

    return step === current ? 'active' : 'pending';
}

function connectorState(
    snapshot: Snapshot,
    leftStep: WizardStep,
): ConnectorState {
    const left = stepState(snapshot, leftStep);
    const right = stepState(snapshot, (leftStep + 1) as WizardStep);

    if (left === 'done' && right !== 'pending') {
        return 'done';
    }

    return left === 'active' ? 'running' : 'pending';
}

/**
 * Stepper wizard pemeriksaan (domains/08-assistant-calendar/ui-panels.md §3.11; D-312 U1, warna dan gerak D-320): empat kolom sama lebar, tiap kolom
 * lingkaran → "LANGKAH n" → judul. Keadaan sebelumnya diingat agar transisi maju/mundur memakai urutan dokumen; panel
 * yang baru dibuka tampil tanpa jeda. `allDone` = sesaat sesudah Simpan.
 */
export function ExamStepper({
    currentStep,
    allDone = false,
}: {
    currentStep: WizardStep;
    allDone?: boolean;
}) {
    const [shown, setShown] = useState<Snapshot>({
        step: currentStep,
        allDone,
    });
    const [from, setFrom] = useState<Snapshot | null>(null);

    if (shown.step !== currentStep || shown.allDone !== allDone) {
        setFrom(shown);
        setShown({ step: currentStep, allDone });
    }

    const now: Snapshot = { step: currentStep, allDone };
    const before = from ?? now;

    return (
        <ol
            aria-label={PANEL_TEXT.wizard.stepperLabel}
            className="grid grid-cols-4"
        >
            {EXAM_STEPS.map(({ step, title, icon: Icon }) => {
                const state = stepState(now, step);
                const change = `${stepState(before, step)}>${state}`;
                const isDone = state === 'done';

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
                                'relative flex size-8 items-center justify-center rounded-full',
                                CIRCLE[state],
                                CIRCLE_MOTION,
                                CIRCLE_DELAY[change],
                                change === 'pending>active' &&
                                    'animate-in fill-mode-backwards zoom-in-92',
                            )}
                        >
                            <Icon
                                aria-hidden
                                className={cn(
                                    'size-4',
                                    ICON_MOTION,
                                    isDone ? 'opacity-0' : 'opacity-100',
                                )}
                            />
                            <svg
                                aria-hidden="true"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth={2}
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                className="absolute size-4"
                            >
                                <path
                                    data-test="step-check"
                                    data-drawn={isDone ? 'true' : 'false'}
                                    d="M20 6 9 17l-5-5"
                                    pathLength={1}
                                    className={cn(
                                        'stroke-draw motion-reduce:transition-none',
                                        CIRCLE_DELAY[change],
                                    )}
                                />
                            </svg>
                            {isDone && (
                                <span className="sr-only">
                                    {PANEL_TEXT.wizard.stepDone}
                                </span>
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
                                state={connectorState(now, step)}
                                previous={connectorState(before, step)}
                            />
                        )}
                    </li>
                );
            })}
        </ol>
    );
}

/**
 * Garis dari 70% kolom kiri sepanjang 60% lebar kolom: dasar `--table-border`, lapisan isi yang mengisi dari kiri
 * (`scaleX`, `origin-left`; tanpa animasi `width`) dan warnanya berganti terpisah (crossfade).
 */
function StepConnector({
    state,
    previous,
}: {
    state: ConnectorState;
    previous: ConnectorState;
}) {
    const change = `${previous}>${state}`;

    return (
        <span
            aria-hidden="true"
            data-test="step-connector"
            data-state={state}
            className="absolute top-4 left-7/10 h-0.5 w-3/5 overflow-hidden rounded-full bg-table-border"
        >
            <span
                data-test="step-connector-fill"
                className={cn(
                    'block h-full w-full origin-left',
                    FILL_SCALE[state],
                    FILL_MOTION,
                    FILL_DELAY[change],
                )}
            >
                <span
                    data-test="step-connector-color"
                    className={cn(
                        'block h-full w-full',
                        FILL_COLOR[state],
                        COLOR_MOTION,
                        COLOR_DELAY[change],
                    )}
                />
            </span>
        </span>
    );
}
