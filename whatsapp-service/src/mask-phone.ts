const MASK = '****';
const MIN_DIGITS_TO_SHOW_EDGES = 10;
const VISIBLE_DIGITS = 4;

/**
 * Menyamarkan nomor untuk log: 6281234567890 -> 6281****7890
 * (04-security-privacy.md §Privasi (WhatsApp)). Input bukan hanya digit atau kurang dari 10 digit
 * disembunyikan seluruhnya (D-195); tidak pernah melempar error.
 */
export function maskPhone(phone: string): string {
    if (!/^\d+$/.test(phone) || phone.length < MIN_DIGITS_TO_SHOW_EDGES) {
        return MASK;
    }

    return `${phone.slice(0, VISIBLE_DIGITS)}${MASK}${phone.slice(-VISIBLE_DIGITS)}`;
}
