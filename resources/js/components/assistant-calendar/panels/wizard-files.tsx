import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import {
    panelVisitOptions,
    RECORD_SAVE_ACCESS_LOST,
} from '@/components/assistant-calendar/panels/panel-visit';
import {
    ACCEPTED_FILE_TYPES,
    UPLOAD_HELP,
} from '@/components/medical-files/medical-file';
import type { StaffMedicalFile } from '@/components/medical-files/medical-file';
import { errorProps } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatFileSize } from '@/lib/format-file-size';
import { store as storeFiles } from '@/routes/staff/visits/files';

const INPUT_ID = 'wizard-files-input';

/**
 * Lampiran langkah 3 wizard (domains/08-assistant-calendar/ui-panels.md §3.11, D-308 (e)): daftar berkas kunjungan (nama, ukuran, tampil/tidak ke
 * pasien) dan input unggah yang langsung mengirim ke route lampiran lama saat berkas dipilih (di luar rantai Simpan).
 * Hanya bila `can_manage_files`; selain itu keterangan tanpa izin.
 */
export function WizardFiles({
    visitId,
    files,
    canManageFiles,
    onUploaded,
    onAccessLost,
}: {
    visitId: number;
    files: StaffMedicalFile[];
    canManageFiles: boolean;
    onUploaded: () => void;
    onAccessLost: (message: string) => void;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [processing, setProcessing] = useState(false);
    // Pasangan [kunci server, pesan]: kunci tetap unik walau dua berkas mendapat pesan yang sama.
    const [errors, setErrors] = useState<[string, string][]>([]);

    // Bukan di `onError`: saat galat diterima isian masih nonaktif sehingga `focus()` diabaikan.
    useEffect(() => {
        if (processing || errors.length === 0) {
            return;
        }

        const active = document.activeElement;

        // Fokus di isian atau tombol lain (bisa dicapai Tab) tidak direbut (D-1107). Wadah yang memuat isian unggah, seperti
        // isi langkah yang bergulir, bukan keduanya: ke sanalah fokus jatuh saat bagian kosongnya diklik.
        if (
            active instanceof HTMLElement &&
            active.tabIndex >= 0 &&
            !active.contains(input.current)
        ) {
            return;
        }

        input.current?.focus();
    }, [errors, processing]);

    if (!canManageFiles) {
        return (
            <p className="text-sm text-muted-foreground">
                {PANEL_TEXT.wizard.noFilePermission}
            </p>
        );
    }

    function upload(selected: File[]): void {
        if (selected.length === 0) {
            return;
        }

        router.post(
            storeFiles.url(visitId),
            { files: selected },
            {
                ...panelVisitOptions(onAccessLost, RECORD_SAVE_ACCESS_LOST),
                forceFormData: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors([]);
                },
                onSuccess: () => {
                    if (input.current !== null) {
                        input.current.value = '';
                    }

                    onUploaded();
                },
                onError: (received: Record<string, string>) => {
                    setErrors(Object.entries(received));
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <div className="grid gap-3">
            {files.length > 0 && (
                <ul className="divide-y divide-rule rounded-lg border border-border">
                    {files.map((file) => (
                        <li
                            key={file.id}
                            className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3 py-2 text-sm"
                        >
                            <span className="min-w-0 font-medium break-words">
                                {file.name}
                            </span>
                            <span className="flex gap-1 text-muted-foreground tabular-nums">
                                <span>{formatFileSize(file.size)}</span>
                                <span aria-hidden>·</span>
                                <span>
                                    {file.visible_to_patient
                                        ? PANEL_TEXT.wizard.fileVisible
                                        : PANEL_TEXT.wizard.fileHidden}
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            <div className="grid gap-2">
                <Label htmlFor={INPUT_ID}>{PANEL_TEXT.wizard.pickFiles}</Label>
                <div className="flex items-center gap-2">
                    <Input
                        ref={input}
                        id={INPUT_ID}
                        type="file"
                        multiple
                        accept={ACCEPTED_FILE_TYPES}
                        disabled={processing}
                        {...errorProps(
                            { [INPUT_ID]: errors[0]?.[1] },
                            INPUT_ID,
                            `${INPUT_ID}-help`,
                        )}
                        onChange={(event) =>
                            upload(Array.from(event.target.files ?? []))
                        }
                    />
                    {processing && <Spinner />}
                </div>
                <p
                    id={`${INPUT_ID}-help`}
                    className="text-sm text-muted-foreground"
                >
                    {UPLOAD_HELP}
                </p>
                {errors.length > 0 && (
                    <div id={`${INPUT_ID}-error`} className="grid gap-2">
                        {errors.map(([key, message]) => (
                            <InputError key={key} message={message} />
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
