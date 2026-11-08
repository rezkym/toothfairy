import { Head } from '@inertiajs/react';
import { EllipsisVertical, Plus } from 'lucide-react';
import { useState } from 'react';

/**
 * Sheet dibuka lewat state (bukan SheetTrigger), jadi Radix tidak tahu pemicunya: fokus dikembalikan
 * manual ke tombol pemicu setelah sheet tertutup (design/04 §8.1, design/07 §5).
 */
function focusTrigger(event: Event, testId: string) {
    event.preventDefault();
    document.querySelector<HTMLElement>(`[data-test="${testId}"]`)?.focus();
}
import type {
    EnumOption,
    FamilyMember,
} from '@/components/family-members/family-member-sheets';
import {
    AddFamilyMemberSheet,
    CompleteIdentitySheet,
} from '@/components/family-members/family-member-sheets';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useInitials } from '@/hooks/use-initials';
import { formatShortDate } from '@/lib/format-date';
import { index } from '@/routes/patient/family-members';

/** Props kontrak D-70 (03-system-design §2.2). */
type Props = {
    familyMembers: FamilyMember[];
    familyRelationships: EnumOption[];
    genders: EnumOption[];
};

/**
 * `patient/family-members/index` (design/06 §3, AUTH-16, AUTH-18; teks D-71): daftar baris
 * anggota (design/04 §7.2), menu baris "Lengkapi identitas" (sheet), tombol utama "Tambah anggota".
 */
export default function FamilyMembers({
    familyMembers,
    familyRelationships,
    genders,
}: Props) {
    const getInitials = useInitials();
    const [isAddOpen, setAddOpen] = useState(false);
    const [identityPatient, setIdentityPatient] = useState<FamilyMember | null>(
        null,
    );
    const [isIdentityOpen, setIdentityOpen] = useState(false);

    // Hanya diri sendiri → kalimat state kosong (design/06 §3).
    const hasOnlySelf = familyMembers.length <= 1;

    return (
        <>
            <Head title="Anggota keluarga" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* Ponsel/tablet: h1 ada di top bar pasien (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Anggota keluarga
                    </h1>
                    <Button
                        type="button"
                        data-test="add-family-member-button"
                        className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                        onClick={() => setAddOpen(true)}
                    >
                        <Plus aria-hidden />
                        Tambah anggota
                    </Button>
                </header>

                <ul className="flex flex-col">
                    {familyMembers.map((member) => (
                        <li
                            key={member.id}
                            data-test={`family-member-${member.id}`}
                            className="flex items-center gap-3"
                        >
                            <Avatar className="size-10 shrink-0">
                                <AvatarFallback className="bg-muted text-sm font-semibold text-foreground">
                                    {getInitials(member.name)}
                                </AvatarFallback>
                            </Avatar>

                            <div className="grid min-h-16 min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 border-b border-rule py-3 md:grid-cols-[minmax(0,1fr)_auto_auto]">
                                <div className="min-w-0">
                                    <p className="text-base font-semibold break-words">
                                        {member.name}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {member.relationship_label}
                                        {member.birth_date && (
                                            <>
                                                {' · '}
                                                <span className="tabular-nums">
                                                    Lahir{' '}
                                                    {formatShortDate(
                                                        member.birth_date,
                                                    )}
                                                </span>
                                            </>
                                        )}
                                    </p>
                                </div>

                                <Badge
                                    tone="neutral"
                                    className="col-start-1 row-start-2 justify-self-start tabular-nums md:col-start-2 md:row-start-1"
                                >
                                    {member.medical_record_number}
                                </Badge>

                                <div className="col-start-2 row-span-2 row-start-1 md:col-start-3 md:row-span-1">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Menu ${member.name}`}
                                                data-test={`family-member-menu-${member.id}`}
                                                className="size-11 md:size-10"
                                            >
                                                <EllipsisVertical
                                                    aria-hidden
                                                    className="size-5"
                                                />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                className="min-h-11 text-base md:min-h-10"
                                                onSelect={() => {
                                                    setIdentityPatient(member);
                                                    setIdentityOpen(true);
                                                }}
                                            >
                                                Lengkapi identitas
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </div>
                        </li>
                    ))}
                </ul>

                {hasOnlySelf && (
                    <p className="text-muted-foreground">
                        Tambahkan anggota keluarga agar bisa didaftarkan dari
                        akun ini.
                    </p>
                )}
            </div>

            <AddFamilyMemberSheet
                open={isAddOpen}
                onOpenChange={setAddOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'add-family-member-button')
                }
                familyRelationships={familyRelationships}
                genders={genders}
            />

            <CompleteIdentitySheet
                patient={identityPatient}
                open={isIdentityOpen}
                onOpenChange={setIdentityOpen}
                genders={genders}
                onCloseAutoFocus={(event) =>
                    identityPatient &&
                    focusTrigger(
                        event,
                        `family-member-menu-${identityPatient.id}`,
                    )
                }
            />
        </>
    );
}

FamilyMembers.layout = {
    breadcrumbs: [
        {
            title: 'Anggota keluarga',
            href: index(),
        },
    ],
};
