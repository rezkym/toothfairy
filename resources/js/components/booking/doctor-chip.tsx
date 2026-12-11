import { useRef } from 'react';
import type { KeyboardEvent } from 'react';

import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';

/** Satu dokter pada cabang terpilih, bentuk `doctors` kontrak jadwal publik [D-105]. */
export type DoctorChipDoctor = {
    id: number;
    display_name: string;
    remaining_capacity: number;
};

type DoctorChipsProps = {
    doctors: DoctorChipDoctor[];
    branchName: string;
    /** `id` dokter terpilih; `null` bila belum ada pilihan. */
    value: number | null;
    onChange: (id: number) => void;
};

/**
 * Pilihan dokter (domains/04-booking/ui.md §3.1): `radiogroup` berisi satu chip per dokter. Bila hanya ada satu dokter,
 * chip tetap tampil sebagai informasi dan otomatis terpilih.
 */
export function DoctorChips({
    doctors,
    branchName,
    value,
    onChange,
}: DoctorChipsProps) {
    const chipRefs = useRef(new Map<number, HTMLButtonElement>());

    if (doctors.length === 0) {
        return null;
    }

    const selectedId = doctors.length === 1 ? doctors[0].id : value;
    const tabbableId = doctors.some((doctor) => doctor.id === selectedId)
        ? selectedId
        : doctors[0].id;

    // Panah berputar di ujung daftar, seperti radiogroup standar.
    function handleKeyDown(event: KeyboardEvent, index: number) {
        const step =
            event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;

        if (step === 0) {
            return;
        }

        event.preventDefault();
        const target =
            doctors[(index + step + doctors.length) % doctors.length];

        chipRefs.current.get(target.id)?.focus();
        onChange(target.id);
    }

    return (
        <div
            role="radiogroup"
            aria-label="Pilih dokter"
            className="flex flex-wrap gap-2"
        >
            {doctors.map((doctor, index) => (
                <DoctorChip
                    key={doctor.id}
                    doctor={doctor}
                    branchName={branchName}
                    selected={doctor.id === selectedId}
                    tabbable={doctor.id === tabbableId}
                    buttonRef={(element) => {
                        if (element) {
                            chipRefs.current.set(doctor.id, element);
                        } else {
                            chipRefs.current.delete(doctor.id);
                        }
                    }}
                    onSelect={() => onChange(doctor.id)}
                    onKeyDown={(event) => handleKeyDown(event, index)}
                />
            ))}
        </div>
    );
}

type DoctorChipProps = {
    doctor: DoctorChipDoctor;
    branchName: string;
    selected: boolean;
    tabbable: boolean;
    buttonRef: (element: HTMLButtonElement | null) => void;
    onSelect: () => void;
    onKeyDown: (event: KeyboardEvent) => void;
};

/** *Pill* dokter: avatar inisial + "drg. Nama" + "Cabang · x sisa"; terpilih berlatar `--primary-soft` berborder `--primary`. */
export function DoctorChip({
    doctor,
    branchName,
    selected,
    tabbable,
    buttonRef,
    onSelect,
    onKeyDown,
}: DoctorChipProps) {
    const getInitials = useInitials();

    return (
        <button
            ref={buttonRef}
            type="button"
            role="radio"
            aria-checked={selected}
            tabIndex={tabbable ? 0 : -1}
            onClick={onSelect}
            onKeyDown={onKeyDown}
            className={cn(
                'flex h-11 items-center gap-2 rounded-full border py-1 pr-4 pl-1 text-left outline-none focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid md:h-10',
                selected
                    ? 'border-primary bg-primary-soft'
                    : 'border-border bg-card hover:bg-accent',
            )}
        >
            <Avatar aria-hidden="true" className="size-8">
                <AvatarFallback className="text-xs font-medium">
                    {getInitials(
                        doctor.display_name.replace(/^drg\.?\s+/i, ''),
                    )}
                </AvatarFallback>
            </Avatar>
            <span className="flex flex-col">
                <span className="text-sm leading-5 font-medium">
                    {doctor.display_name}
                </span>
                <span className="text-xs leading-4 text-muted-foreground">
                    {branchName} · {doctor.remaining_capacity} sisa
                </span>
            </span>
        </button>
    );
}
