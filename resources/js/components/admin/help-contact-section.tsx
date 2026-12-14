import { Form } from '@inertiajs/react';
import HelpContactController from '@/actions/App/Http/Controllers/Admin/HelpContactController';
import { SettingsSection } from '@/components/admin/settings-section';
import { errorProps, FocusFirstError } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

/** Kontak bantuan klinik (domains/11-admin-settings/backend.md §5, D-610): null = belum diisi. */
export type HelpContact = {
    help_contact_phone: string | null;
    help_contact_hours: string | null;
};

const FIELDS = ['help_contact_phone', 'help_contact_hours'];

/**
 * Seksi "Kontak bantuan" di `admin/settings` (domains/11-admin-settings/ui.md §2 dan §4, D-610, D-613): nomor bantuan klinik (wajib)
 * dan jam layanan (opsional), satu tombol Simpan sendiri. Galat server ditautkan ke isiannya.
 */
export function HelpContactSection({
    helpContact,
}: {
    helpContact: HelpContact;
}) {
    const phone = helpContact.help_contact_phone ?? '';
    const hours = helpContact.help_contact_hours ?? '';

    return (
        <SettingsSection
            id="help-contact"
            title="Kontak bantuan"
            description="Nomor yang dapat dihubungi pasien bila kode OTP gagal dikirim. Sebelum diisi, pasien diminta menghubungi petugas klinik."
        >
            <Form
                key={`${phone}|${hours}`}
                {...HelpContactController.update.form()}
                options={{ preserveScroll: true }}
                className="space-y-6"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError
                            errors={errors}
                            processing={processing}
                            fields={FIELDS}
                        />
                        <div className="grid gap-2">
                            <Label htmlFor="help_contact_phone">
                                Nomor bantuan klinik
                            </Label>
                            <Input
                                id="help_contact_phone"
                                name="help_contact_phone"
                                inputMode="tel"
                                autoComplete="off"
                                defaultValue={phone}
                                data-test="help-contact-phone-field"
                                className="bg-card md:max-w-xs"
                                {...errorProps(errors, 'help_contact_phone')}
                                aria-describedby={
                                    errors.help_contact_phone
                                        ? 'help_contact_phone-error help_contact_phone-help'
                                        : 'help_contact_phone-help'
                                }
                            />
                            <p
                                id="help_contact_phone-help"
                                className="text-sm text-muted-foreground"
                            >
                                Sebaiknya bukan nomor WhatsApp yang dipakai
                                sistem. Contoh: 0751 123456.
                            </p>
                            <InputError
                                id="help_contact_phone-error"
                                message={errors.help_contact_phone}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="help_contact_hours">
                                Jam layanan{' '}
                                <span className="font-normal text-muted-foreground">
                                    (opsional)
                                </span>
                            </Label>
                            <Input
                                id="help_contact_hours"
                                name="help_contact_hours"
                                autoComplete="off"
                                defaultValue={hours}
                                data-test="help-contact-hours-field"
                                className="bg-card"
                                {...errorProps(errors, 'help_contact_hours')}
                                aria-describedby={
                                    errors.help_contact_hours
                                        ? 'help_contact_hours-error help_contact_hours-help'
                                        : 'help_contact_hours-help'
                                }
                            />
                            <p
                                id="help_contact_hours-help"
                                className="text-sm text-muted-foreground"
                            >
                                Contoh: Senin–Sabtu, 08.00–16.00 WIB.
                            </p>
                            <InputError
                                id="help_contact_hours-error"
                                message={errors.help_contact_hours}
                            />
                        </div>

                        <div className="flex md:justify-end">
                            <Button
                                type="submit"
                                disabled={processing}
                                data-test="save-help-contact-button"
                                className="w-full md:w-auto"
                            >
                                {processing && <Spinner />}
                                Simpan
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </SettingsSection>
    );
}
