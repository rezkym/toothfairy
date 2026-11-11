import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { CONTROL_SIZE } from '@/components/form-sheet';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';

/**
 * Pesan wajib setelah akun sementara dibuat petugas (07-security §2.1 butir 5, D-145 butir 9, butir tambahan UI AUTH19-B):
 * server mengirimnya sebagai flash terpisah `temporaryAccountMessage` (bukan bagian toast). Toast hilang dalam beberapa
 * detik, padahal pesan ini wajib dibaca, jadi tampil sebagai alert warning di atas halaman dan tetap ada sampai petugas
 * menekan "Tutup" atau berpindah halaman (komponen ikut terlepas). Teks datang dari server apa adanya.
 */
export function TemporaryAccountNotice() {
    const [message, setMessage] = useState<string | null>(null);

    useEffect(() => {
        return router.on('flash', (event) => {
            const received = (event as CustomEvent).detail?.flash
                ?.temporaryAccountMessage as unknown;

            if (typeof received === 'string') {
                setMessage(received);
            }
        });
    }, []);

    if (message === null) {
        return null;
    }

    return (
        <Alert variant="warning" data-test="temporary-account-message">
            <AlertTitle>{message}</AlertTitle>
            <div className="col-start-2 mt-2">
                <Button
                    type="button"
                    variant="outline"
                    data-test="temporary-account-close"
                    className={`${CONTROL_SIZE} bg-card`}
                    onClick={() => setMessage(null)}
                >
                    Tutup
                </Button>
            </div>
        </Alert>
    );
}
