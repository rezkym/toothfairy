import { Link } from '@inertiajs/react';

import { HISTORY_FOCUS_RING } from '@/components/visits-history/patient-history-tabs';
import type { PatientVisitMember } from '@/components/visits-history/patient-visit';
import { cn } from '@/lib/utils';
import { index as visits } from '@/routes/patient/visits';

/**
 * Filter anggota keluarga (domains/06-clinical-records/ui.md §2.7 `patient/visits/index`, D-191 a, D-192 c): chip tautan "Semua" lalu satu per anggota
 * (`?patient={id}`, disaring server); tampil hanya bila akun punya >1 anggota. Chip terpilih `--primary-soft` + tepi
 * `--primary` (token "chip dokter terpilih", design/02-design-tokens.md §2), radius chip, 44px ponsel / 40px; ponsel bergulir di barisnya.
 */
export function FamilyMemberChips({
    members,
    selected,
}: {
    members: PatientVisitMember[];
    selected: number | null;
}) {
    if (members.length <= 1) {
        return null;
    }

    const chips = [
        { key: 'all', label: 'Semua', id: null },
        ...members.map((member) => ({
            key: String(member.id),
            label: member.name,
            id: member.id,
        })),
    ];

    return (
        <nav
            aria-label="Saring anggota keluarga"
            data-test="family-member-chips"
            className="-mx-1 overflow-x-auto"
        >
            <ul className="flex w-max gap-2 p-1">
                {chips.map((chip) => {
                    const current = chip.id === selected;

                    return (
                        <li key={chip.key}>
                            <Link
                                href={
                                    chip.id === null
                                        ? visits()
                                        : visits({
                                              query: { patient: chip.id },
                                          })
                                }
                                preserveScroll
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'inline-flex h-11 items-center rounded-full border px-4 text-sm font-medium whitespace-nowrap md:h-10',
                                    HISTORY_FOCUS_RING,
                                    current
                                        ? 'border-primary bg-primary-soft text-foreground'
                                        : 'border-input bg-card text-foreground hover:bg-accent',
                                )}
                            >
                                {chip.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
