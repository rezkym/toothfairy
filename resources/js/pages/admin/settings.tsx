import { Form, Head } from '@inertiajs/react';
import SystemSettingController from '@/actions/App/Http/Controllers/Admin/SystemSettingController';
import { AuditRetentionSection } from '@/components/admin/audit-retention-section';
import type { AuditRetentionRow } from '@/components/admin/audit-retention-section';
import { HelpContactSection } from '@/components/admin/help-contact-section';
import type { HelpContact } from '@/components/admin/help-contact-section';
import { SettingsSection } from '@/components/admin/settings-section';
import { errorProps, FocusFirstError } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/admin/settings';

/** Props kontrak D-108 (domains/11-admin-settings/backend.md §5): hanya key terdaftar. */
type Props = {
    systemSettings: { default_session_capacity: number };
    /** 15 baris menurut urutan server (kontrak PK-16a, domains/11-admin-settings/backend.md §5). */
    auditRetention: AuditRetentionRow[];
    helpContact: HelpContact;
};

const FIELDS = ['default_session_capacity'];

/**
 * `admin/settings` (domains/11-admin-settings/ui.md §2, OPS-07, SCHED-07; teks D-109): seksi "Kuota default sesi" (satu field, satu tombol
 * Simpan), seksi "Masa simpan catatan aktivitas" (D-605), dan seksi "Kontak bantuan" (D-610, D-614). Galat server `value` ditautkan ke field, galat `key` tampil di atas tombol.
 */
export default function Settings({
    systemSettings,
    auditRetention,
    helpContact,
}: Props) {
    const capacity = systemSettings.default_session_capacity;

    return (
        <>
            <Head title="Pengaturan sistem" />

            <div className="space-y-6">
                <header>
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Pengaturan sistem
                    </h1>
                </header>

                <SettingsSection
                    id="default-session-capacity"
                    title="Kuota default sesi"
                    description="Jumlah pasien yang dapat mendaftar pada satu sesi. Dipakai sebagai isian awal saat membuat jadwal atau sesi baru. Jadwal dan sesi yang sudah ada tidak berubah."
                >
                    <Form
                        key={capacity}
                        {...SystemSettingController.update.form()}
                        options={{ preserveScroll: true }}
                        className="space-y-6"
                    >
                        {({ processing, errors }) => {
                            // Galat server memakai kunci `value`; id field dipakai untuk fokus & aria (design/04-components/01-buttons-forms.md §5).
                            const fieldErrors = {
                                default_session_capacity: errors.value,
                            };

                            return (
                                <>
                                    <FocusFirstError
                                        errors={fieldErrors}
                                        processing={processing}
                                        fields={FIELDS}
                                    />
                                    <input
                                        type="hidden"
                                        name="key"
                                        value="default_session_capacity"
                                    />
                                    <div className="grid gap-2">
                                        <Label htmlFor="default_session_capacity">
                                            Kuota default
                                        </Label>
                                        <Input
                                            id="default_session_capacity"
                                            name="value"
                                            inputMode="numeric"
                                            autoComplete="off"
                                            defaultValue={capacity}
                                            className="bg-card md:max-w-xs"
                                            {...errorProps(
                                                fieldErrors,
                                                'default_session_capacity',
                                            )}
                                            aria-describedby={
                                                errors.value
                                                    ? 'default_session_capacity-error'
                                                    : 'default_session_capacity-help'
                                            }
                                        />
                                        <p
                                            id="default_session_capacity-help"
                                            className="text-sm text-muted-foreground"
                                        >
                                            Isi bilangan bulat 1–65535.
                                        </p>
                                        <InputError
                                            id="default_session_capacity-error"
                                            message={errors.value}
                                        />
                                    </div>

                                    <InputError
                                        id="key-error"
                                        message={errors.key}
                                    />

                                    <div className="flex md:justify-end">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            data-test="save-default-session-capacity-button"
                                            className="w-full md:w-auto"
                                        >
                                            {processing && <Spinner />}
                                            Simpan
                                        </Button>
                                    </div>
                                </>
                            );
                        }}
                    </Form>
                </SettingsSection>

                <AuditRetentionSection rows={auditRetention} />

                <HelpContactSection helpContact={helpContact} />
            </div>
        </>
    );
}

Settings.layout = {
    breadcrumbs: [
        {
            title: 'Pengaturan sistem',
            href: index(),
        },
    ],
};
