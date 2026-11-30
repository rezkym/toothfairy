import { useRef } from 'react';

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
 * Dialog "Buang isian yang belum disimpan?" (design/04 §15.5, §8.1; design/07 §2d): muncul saat wizard berisi
 * perubahan akan ditutup (Batal, `>`, Esc, "×", overlay). Fokus awal "Kembali"; "Buang" destructive. Dialog ini
 * menjadi lapisan teratas, jadi Esc pertama menutupnya dulu.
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

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onCancel();
                }
            }}
        >
            <DialogContent
                data-test="discard-changes-dialog"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    backRef.current?.focus();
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
                        onClick={onCancel}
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
