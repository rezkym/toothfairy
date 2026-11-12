// Paket `qrcode` 1.5.4 tidak membawa tipe; hanya fungsi yang dipakai yang
// dideklarasikan (D-196). Tanpa @types/qrcode agar tidak menambah paket.
declare module 'qrcode' {
    type QrOptions = { margin?: number; width?: number };

    const QRCode: {
        toDataURL(text: string, options?: QrOptions): Promise<string>;
    };

    export default QRCode;
}
