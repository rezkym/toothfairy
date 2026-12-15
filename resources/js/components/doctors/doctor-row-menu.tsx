import { EllipsisVertical } from 'lucide-react';
import type { DoctorPracticeTarget } from '@/components/doctors/doctor-practice-dialog';
import type { Doctor } from '@/components/doctors/doctor-table';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

const MENU_ITEM = 'min-h-11 text-base md:min-h-10';

export type DoctorRowMenuProps = {
    doctor: Doctor;
    /** False untuk Admin cabang: status global tetap Superadmin; Admin mengatur cabang praktik dan aktif/nonaktif per cabang (D-242 butir 3b, D-628). */
    canManageAll: boolean;
    canSeeInvites: boolean;
    onEditBranches: (id: number) => void;
    onToggleStatus: (id: number) => void;
    onPractice: (target: DoctorPracticeTarget) => void;
    onInvites: (id: number) => void;
};

/**
 * Menu titik tiga "Menu {nama tampil}" baris dokter (pola `UserTable`, D-214, D-231): Superadmin = "Ubah cabang praktik" dan
 * "Nonaktifkan"/"Aktifkan kembali"; Admin cabang = "Ubah cabang praktik" (hanya cabangnya, D-628) lalu per cabang
 * "Nonaktifkan di {cabang}"/"Aktifkan kembali di {cabang}" (D-244 P6); "Undangan asisten" terakhir bila dokter punya cabang di baris (D-249). Dialog/sheet-nya dimiliki halaman.
 */
export function DoctorRowMenu({
    doctor,
    canManageAll,
    canSeeInvites,
    onEditBranches,
    onToggleStatus,
    onPractice,
    onInvites,
}: DoctorRowMenuProps) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Menu ${doctor.display_name}`}
                    data-test={`doctor-${doctor.id}-menu`}
                    className="size-11 md:size-8"
                >
                    <EllipsisVertical aria-hidden className="size-5" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {canManageAll ? (
                    <>
                        <DropdownMenuItem
                            data-test={`doctor-${doctor.id}-edit-branches`}
                            className={MENU_ITEM}
                            onSelect={() => onEditBranches(doctor.id)}
                        >
                            Ubah cabang praktik
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            data-test={`doctor-${doctor.id}-toggle-status`}
                            className={MENU_ITEM}
                            onSelect={() => onToggleStatus(doctor.id)}
                        >
                            {doctor.is_active
                                ? 'Nonaktifkan'
                                : 'Aktifkan kembali'}
                        </DropdownMenuItem>
                    </>
                ) : (
                    <>
                        <DropdownMenuItem
                            data-test={`doctor-${doctor.id}-edit-branches`}
                            className={MENU_ITEM}
                            onSelect={() => onEditBranches(doctor.id)}
                        >
                            Ubah cabang praktik
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        {doctor.branches.map((branch) => (
                            <DropdownMenuItem
                                key={branch.id}
                                data-test={`doctor-${doctor.id}-practice-${branch.id}`}
                                className={MENU_ITEM}
                                onSelect={() =>
                                    onPractice({
                                        doctorId: doctor.id,
                                        doctorName: doctor.display_name,
                                        branchId: branch.id,
                                        branchName: branch.name,
                                        active:
                                            branch.practice_active !== false,
                                    })
                                }
                            >
                                {branch.practice_active === false
                                    ? `Aktifkan kembali di ${branch.name}`
                                    : `Nonaktifkan di ${branch.name}`}
                            </DropdownMenuItem>
                        ))}
                    </>
                )}
                {canSeeInvites && doctor.branches.length > 0 && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            data-test={`doctor-${doctor.id}-invites`}
                            className={MENU_ITEM}
                            onSelect={() => onInvites(doctor.id)}
                        >
                            Undangan asisten
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
