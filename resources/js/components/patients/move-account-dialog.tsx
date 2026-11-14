import type { EnumOption } from '@/components/family-members/family-member-sheets';
import { CONTROL_SIZE, errorProps } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { AccountTransferDialog } from '@/components/patients/account-transfer-dialog';
import type { AccountTransferPatient } from '@/components/patients/account-transfer-dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { moveAccount, moveNewAccount } from '@/routes/staff/patients';

/** Teks bantuan field (design/04 §2.1), pola `tooth-condition-sheet.tsx`. */
const HELP = 'text-sm text-muted-foreground';

/**
 * Dialog "Pindahkan {nama} ke akun lain?" (AUTH-19, TC-52, D-134, teks D-135 butir B): POST `staff.patients.move-account`
 * dengan akun tujuan, hubungan, dan alasan wajib. Akibatnya (akun lama kehilangan akses) tertulis di kalimat dialog.
 * Pilihan "Akun tujuan" → "Buat akun baru" (D-145, AUTH19-B) mengirim nama + HP pemilik akun baru ke
 * `staff.patients.move-new-account`; hubungan dan alasan sama.
 */
export function MoveAccountDialog({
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
            testId="move-account-dialog"
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={`Pindahkan ${patient.name} ke akun lain?`}
            description="No. RM dan seluruh riwayat ikut pindah. Akun lama langsung kehilangan akses ke pasien ini."
            submitLabel="Pindahkan pasien"
            url={moveAccount.url(patient.id)}
            newAccountUrl={moveNewAccount.url(patient.id)}
            relationships={relationships}
            initialExtra={{ reason: '' }}
            extraFields={['reason']}
            renderExtra={({ extra, patch, errors }) => (
                <div className="grid gap-2">
                    <Label htmlFor="reason">Alasan pemindahan</Label>
                    <Input
                        id="reason"
                        name="reason"
                        maxLength={255}
                        value={extra.reason}
                        onChange={(event) =>
                            patch({ reason: event.target.value })
                        }
                        className={`${CONTROL_SIZE} bg-card`}
                        {...errorProps(errors, 'reason')}
                        aria-describedby={
                            errors.reason
                                ? 'reason-hint reason-error'
                                : 'reason-hint'
                        }
                    />
                    {/* D-220 (3): teks alasan tampil di audit log (D-218). */}
                    <p id="reason-hint" className={HELP}>
                        Jangan menulis NIK, alamat, atau data medis.
                    </p>
                    <InputError id="reason-error" message={errors.reason} />
                </div>
            )}
        />
    );
}
