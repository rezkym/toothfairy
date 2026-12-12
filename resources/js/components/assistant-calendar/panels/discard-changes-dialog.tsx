import { useRef, useState } from 'react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

/**
 * Dialog "Buang isian yang belum disimpan?" (domains/08-assistant-calendar/ui-panels.md §3.11, design/04-components/05-overlays-feedback.md §1; domains/08-assistant-calendar/ui.md §4): muncul saat wizard berisi
 * perubahan akan ditutup (Batal, `>`, Esc, "×", overlay). Fokus awal "Kembali"; "Buang" destructive. Dialog ini
 * menjadi lapisan teratas, jadi Esc pertama menutupnya dulu. Dialog tanpa `Dialog.Trigger`: "Kembali"/Esc mengembalikan
 * fokus ke elemen yang fokus saat dialog dibuka (tombol Batal, isian), atau ke judul panel teratas bila pemicu tidak
 * diketahui (klik di Safari tidak memfokuskan tombol, V4 T6); tidak pernah ke BODY (design/04-components/05-overlays-feedback.md §1; BR2 putaran 3).
 * "Buang" tidak memulihkan fokus di sini: panel yang tertutup mengurusnya (domains/08-assistant-calendar/ui.md §3.8).
 */
export function DiscardChangesDialog({
    open,
    patientName,
    onCancel,
    onDiscard,
}: {
    open: boolean;
    patientName: string;
    onCancel: () => void;
    onDiscard: () => void;
}) {
    const backRef = useRef<HTMLButtonElement>(null);
    // Pemicu dicatat saat dialog berpindah ke terbuka (fokus masih di tombol/isian panel wizard).
    const [opener, setOpener] = useState<HTMLElement | null>(null);
    const [wasOpen, setWasOpen] = useState(open);
    const restoreFocus = useRef(false);

    if (open !== wasOpen) {
        setWasOpen(open);

        if (open) {
            const active = document.activeElement;
            setOpener(
                active instanceof HTMLElement && active !== document.body
                    ? active
                    : null,
            );
        }
    }

    function cancel(): void {
        restoreFocus.current = true;
        onCancel();
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    cancel();
                }
            }}
        >
            <DialogContent
                data-test="discard-changes-dialog"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();

                    if (!restoreFocus.current) {
                        return;
                    }

                    restoreFocus.current = false;
                    const target =
                        opener !== null && opener.isConnected
                            ? opener
                            : document.querySelector<HTMLElement>(
                                  '[data-test^="calendar-panel-"]:not([inert]) h2',
                              );
                    target?.focus();
                }}
            >
                <DialogHeader>
                    <DialogTitle>{PANEL_TEXT.discardDialog.title}</DialogTitle>
                    <DialogDescription>
                        {PANEL_TEXT.discardDialog.description(patientName)}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        ref={backRef}
                        type="button"
                        variant="outline"
                        onClick={cancel}
                    >
                        {PANEL_TEXT.back}
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={onDiscard}
                    >
                        {PANEL_TEXT.discardDialog.confirm}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
