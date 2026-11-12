import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import MedicalRecordVisibilityController from '@/actions/App/Http/Controllers/Staff/MedicalRecordVisibilityController';
import { CONTROL_SIZE } from '@/components/form-sheet';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import type {
    StaffVisibility,
    VisibilityFieldKey,
} from '@/components/visits/staff-visit';
import { VisibilityBadge } from '@/components/visits/visibility-badge';

/**
 * Tab Visibilitas `staff/visits/show` (design/06 §4, MED-08, ODONTO-07, D-25, D-36; kontrak D-181/D-182; keputusan D-183):
 * switch per field termasuk "Odontogram" (tanpa catatan internal) + status teks. Klik = PUT satu field, menunggu respons
 * (tidak optimistic); selama proses semua switch nonaktif; status baru datang dari props + toast server. Tanpa izin:
 * switch hanya-baca + alert info (+ "Minta izin ke dokter" bila server memberi URL prefill D-173). Catatan medis belum
 * ada: switch nonaktif + petunjuk. Galat 422 = alert danger.
 */
export function VisibilityPanel({
    visitId,
    patientName,
    visibility,
}: {
    visitId: number;
    patientName: string;
    visibility: StaffVisibility;
}) {
    const [savingKey, setSavingKey] = useState<VisibilityFieldKey | null>(null);
    const [error, setError] = useState<string | null>(null);
    const showNoRecord = visibility.can_update && !visibility.record_exists;
    const readOnly = !visibility.can_update || !visibility.record_exists;

    function toggle(key: VisibilityFieldKey, visible: boolean) {
        if (savingKey !== null) {
            return;
        }

        router.put(
            MedicalRecordVisibilityController.update.url(visitId),
            { field: key, is_visible_to_patient: visible },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setSavingKey(key);
                    setError(null);
                },
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
                onFinish: () => setSavingKey(null),
            },
        );
    }

    return (
        <section
            data-test="visibility-panel"
            aria-labelledby="visibility-title"
            className="grid gap-4 rounded-2xl border border-border bg-card p-4 md:p-5"
        >
            <div className="grid gap-1">
                <h2 id="visibility-title" className="text-base font-semibold">
                    Yang terlihat pasien
                </h2>
                <p className="text-sm text-muted-foreground">
                    {`Atur bagian catatan medis kunjungan ini yang dapat dilihat ${patientName} di portal pasien. Catatan internal tidak pernah terlihat pasien.`}
                </p>
            </div>

            {!visibility.can_update && (
                <Alert variant="info" data-test="visibility-no-permission">
                    <AlertDescription className="grid gap-3">
                        <p>
                            Anda belum punya izin mengatur apa yang dilihat
                            pasien.
                        </p>
                        {visibility.request_permission_url !== null && (
                            <Button
                                asChild
                                variant="outline"
                                className={`${CONTROL_SIZE} w-full text-foreground md:w-fit`}
                            >
                                <Link
                                    href={visibility.request_permission_url}
                                    data-test="visibility-request-permission"
                                >
                                    Minta izin ke dokter
                                </Link>
                            </Button>
                        )}
                    </AlertDescription>
                </Alert>
            )}
            {showNoRecord && (
                <Alert variant="info" data-test="visibility-no-record">
                    <AlertDescription>
                        Catatan medis kunjungan ini belum tersedia. Simpan
                        catatan medis di tab Pemeriksaan terlebih dahulu agar
                        pengaturan tampilan dapat disimpan.
                    </AlertDescription>
                </Alert>
            )}
            {error !== null && (
                <Alert variant="danger" data-test="visibility-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <ul className="grid">
                {visibility.fields.map((field) => {
                    const id = `visibility-${field.key}`;
                    const saving = savingKey === field.key;

                    return (
                        <li
                            key={field.key}
                            data-test={`visibility-row-${field.key}`}
                            className="flex min-h-11 items-center justify-between gap-4 border-t border-rule py-2 first:border-t-0 md:min-h-10"
                        >
                            <div className="flex min-w-0 flex-wrap items-center gap-2">
                                <label
                                    htmlFor={id}
                                    className="text-sm font-medium break-words"
                                >
                                    {field.label}
                                </label>
                                <VisibilityBadge
                                    id={`${id}-status`}
                                    visible={field.is_visible_to_patient}
                                    data-test={`visibility-status-${field.key}`}
                                />
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                {saving && (
                                    <Spinner
                                        aria-hidden
                                        className="text-muted-foreground"
                                    />
                                )}
                                <Switch
                                    id={id}
                                    checked={field.is_visible_to_patient}
                                    // Switch yang sedang disimpan tetap fokus (aria-disabled), yang lain nonaktif (D-183 b).
                                    disabled={
                                        readOnly ||
                                        (savingKey !== null && !saving)
                                    }
                                    aria-disabled={saving || undefined}
                                    aria-describedby={`${id}-status`}
                                    aria-busy={saving || undefined}
                                    data-test={`visibility-switch-${field.key}`}
                                    onCheckedChange={(visible) =>
                                        toggle(field.key, visible)
                                    }
                                />
                            </div>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
