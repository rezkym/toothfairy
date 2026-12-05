import type { EnumOption } from '@/components/family-members/family-member-sheets';
import { errorProps } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { AccountTransferDialog } from '@/components/patients/account-transfer-dialog';
import type { AccountTransferPatient } from '@/components/patients/account-transfer-dialog';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { linkAccount } from '@/routes/staff/patients';

/**
 * Dialog "Tautkan {nama} ke akun?" (AUTH-12, AUTH-19, D-134, teks D-135 butir C): POST `staff.patients.link-account`
 * dengan akun tujuan, hubungan, dan kotak centang wajib "Identitas pasien sudah diperiksa" (UI mengirim `true` hanya dari
 * kotak ini). Tidak ada penautan/saran akun dari kesamaan HP [OQ-12].
 */
export function LinkAccountDialog({
    patient,
    relationships,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    patient: AccountTransferPatient;
    relationships: EnumOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <AccountTransferDialog
            testId="link-account-dialog"
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={`Tautkan ${patient.name} ke akun?`}
            description="Pasien akan muncul di akun yang dipilih beserta seluruh riwayatnya."
            submitLabel="Tautkan pasien"
            url={linkAccount.url(patient.id)}
            relationships={relationships}
            initialExtra={{ identity_verified: false as boolean }}
            extraFields={['identity_verified']}
            renderExtra={({ extra, patch, errors }) => (
                <div className="grid gap-2">
                    <div className="flex min-h-11 items-center gap-3">
                        <Checkbox
                            id="identity_verified"
                            className="size-5"
                            checked={extra.identity_verified}
                            onCheckedChange={(checked) =>
                                patch({ identity_verified: checked === true })
                            }
                            {...errorProps(errors, 'identity_verified')}
                        />
                        <Label
                            htmlFor="identity_verified"
                            className="min-h-11 flex-1 text-base"
                        >
                            Identitas pasien sudah diperiksa
                        </Label>
                    </div>
                    <InputError
                        id="identity_verified-error"
                        message={errors.identity_verified}
                    />
                </div>
            )}
        />
    );
}
