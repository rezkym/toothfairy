import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';

import {
    panelVisitOptions,
    STATUS_ACTION_ACCESS_LOST,
} from '@/components/assistant-calendar/panels/panel-visit';
import type { WhatsappFields } from '@/components/whatsapp/whatsapp-send-choice';
import { whatsappError } from '@/components/whatsapp/whatsapp-send-choice';
import { WhatsappSendDialog } from '@/components/whatsapp/whatsapp-send-dialog';
import { approve as approveRoute } from '@/routes/staff/appointments';

/** Pendaftaran yang diminta disetujui: id untuk route, nama untuk judul dialog. */
export type ApproveTarget = { id: number; patientName: string };

/**
 * Setujui pendaftaran menunggu dari kalender (domains/08-assistant-calendar/ui-calendar-grid.md §3.5, domains/08-assistant-calendar/ui-panels.md §3.9, §3.10; R2-REVIEW R5): satu perilaku untuk kotak
 * kalender, panel detail, dan panel daftar sesi. `request` membuka dialog setujui berisi pop-up Kirim WhatsApp (domains/09-notifications/ui.md
 * §3.3, D-847); `onDialogOpenChange` memberi tahu pemanggil agar polling kalender dijeda selama dialog terbuka atau menyimpan. "Setujui"
 * di dialog = `POST approve` berisi field `whatsapp_*` lewat `router` (flash toast sukses dari server). 422 `whatsapp_*` = alert danger
 * di dalam dialog yang tetap terbuka; 422 lain (sesi ditutup/berakhir) = dialog ditutup, toast error pesan server yang tetap tampil +
 * `onDone` (muat ulang); 403/404 = dialog ditutup, `onAccessLost` bila ada (panel menutup tumpukan), selain itu toast akses hilang +
 * `onDone`; galat jaringan = toast error (`panelVisitOptions`).
 */
export function useApproveAppointment({
    onDone,
    onAccessLost,
    onDialogOpenChange,
    fallbackFocus,
}: {
    onDone: () => void;
    onAccessLost?: (message: string) => void;
    onDialogOpenChange?: (open: boolean) => void;
    /** Tujuan fokus bila tombol pemicu sudah hilang (mis. kaki panel berganti setelah disetujui). */
    fallbackFocus?: () => HTMLElement | null;
}) {
    const [approvingId, setApprovingId] = useState<number | null>(null);
    const [target, setTarget] = useState<ApproveTarget | null>(null);
    const [open, setOpen] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    // Pemicu dialog: fokus kembali ke sini setelah dialog tertutup bila masih ada.
    const triggerRef = useRef<HTMLElement | null>(null);

    function setDialogOpen(next: boolean): void {
        setOpen(next);
        onDialogOpenChange?.(next);
    }

    function accessLost(message: string): void {
        setDialogOpen(false);

        if (onAccessLost !== undefined) {
            onAccessLost(message);

            return;
        }

        toast.error(message, { duration: Infinity });
        onDone();
    }

    function approve(id: number, fields: WhatsappFields): void {
        router.post(approveRoute.url(id), fields, {
            ...panelVisitOptions(accessLost, STATUS_ACTION_ACCESS_LOST),
            onStart: () => {
                setApprovingId(id);
                setErrors({});
            },
            onSuccess: () => {
                setDialogOpen(false);
                onDone();
            },
            onError: (received: Record<string, string>) => {
                if (whatsappError(received) !== undefined) {
                    setErrors(received);

                    return;
                }

                setDialogOpen(false);
                const message = Object.values(received)[0];

                if (message !== undefined) {
                    toast.error(message, { duration: Infinity });
                }

                onDone();
            },
            onFinish: () => setApprovingId(null),
        });
    }

    function request(next: ApproveTarget, trigger: HTMLElement | null): void {
        triggerRef.current = trigger;
        setTarget(next);
        setErrors({});
        setDialogOpen(true);
    }

    const dialog = (
        <WhatsappSendDialog
            target={
                target === null
                    ? null
                    : {
                          kind: 'approve',
                          appointmentId: target.id,
                          patientName: target.patientName,
                      }
            }
            open={open}
            onOpenChange={setDialogOpen}
            onCloseAutoFocus={(event) => {
                const trigger = triggerRef.current;
                const target =
                    trigger !== null && trigger.isConnected
                        ? trigger
                        : (fallbackFocus?.() ?? null);

                if (target !== null) {
                    event.preventDefault();
                    target.focus();
                }
            }}
            onConfirm={(fields) => {
                if (target !== null) {
                    approve(target.id, fields);
                }
            }}
            processing={approvingId !== null}
            errors={errors}
        />
    );

    return { approvingId, approve, request, dialog };
}
