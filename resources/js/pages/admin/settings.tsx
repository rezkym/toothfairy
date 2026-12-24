import { Head } from '@inertiajs/react';
import { AuditRetentionSection } from '@/components/admin/audit-retention-section';
import type { AuditRetentionRow } from '@/components/admin/audit-retention-section';
import { HelpContactSection } from '@/components/admin/help-contact-section';
import type { HelpContact } from '@/components/admin/help-contact-section';
import { SessionQuotaSection } from '@/components/admin/session-quota-section';
import type {
    SessionQuotaRow,
    SessionQuotaValues,
} from '@/components/admin/session-quota-types';
import { index } from '@/routes/admin/settings';

/**
 * Props `admin/settings` (domains/11-admin-settings/backend.md §5, D-625): `quotaDefaults`, `auditRetention`, dan `helpContact` hanya dikirim ke
 * Superadmin; Admin cabang hanya menerima kuota cabangnya.
 */
type Props = {
    sessionQuotas: SessionQuotaRow[];
    quotaDefaults?: SessionQuotaValues;
    canApplyToAll: boolean;
    /** 17 baris (16 kelompok + Pengiriman WhatsApp) menurut urutan server (kontrak PK-16a, domains/11-admin-settings/backend.md §5). */
    auditRetention?: AuditRetentionRow[];
    helpContact?: HelpContact;
};

/**
 * `admin/settings` (domains/11-admin-settings/ui.md §2, OPS-07, SCHED-07; teks D-109): seksi "Kuota per cabang" (D-624), lalu untuk Superadmin
 * seksi "Masa simpan catatan aktivitas" (D-605) dan "Kontak bantuan" (D-610, D-614). Admin cabang hanya melihat seksi kuota.
 */
export default function Settings({
    sessionQuotas,
    quotaDefaults,
    canApplyToAll,
    auditRetention,
    helpContact,
}: Props) {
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

                <SessionQuotaSection
                    rows={sessionQuotas}
                    defaults={quotaDefaults}
                    canApplyToAll={canApplyToAll}
                />

                {auditRetention !== undefined && (
                    <AuditRetentionSection rows={auditRetention} />
                )}

                {helpContact !== undefined && (
                    <HelpContactSection helpContact={helpContact} />
                )}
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
