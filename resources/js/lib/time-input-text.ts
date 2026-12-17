// Teks isian jam: tampilan, nilai, dan penyuntingan per ketikan (design/04-components/01-buttons-forms.md §9, D-766, D-767, D-768). Fungsi murni tanpa React.

/** Jam sah: jam 0–23 (satu atau dua angka) dan menit 00–59, dipisah titik. */
const VALID_TIME = /^(0?\d|1\d|2[0-3])\.([0-5]\d)$/;

/** Jam dan menit dua angka dari teks yang sah, atau `null` bila teks kosong, belum lengkap, atau tidak sah. */
function parseTime(text: string): { hour: string; minute: string } | null {
    const match = VALID_TIME.exec(text);

    return match ? { hour: match[1].padStart(2, '0'), minute: match[2] } : null;
}

/** Teks yang tampil untuk sebuah nilai: `HH:mm` menjadi `HH.mm`; nilai lain tampil apa adanya. */
export function toDisplay(value: string): string {
    const time = parseTime(value.replace(':', '.'));

    return time ? `${time.hour}.${time.minute}` : value;
}

/** Nilai untuk pemanggil dan server: `HH:mm` bila teks sah; selain itu teks apa adanya (kosong tetap kosong). */
export function toValue(text: string): string {
    const time = parseTime(text);

    return time ? `${time.hour}:${time.minute}` : text;
}

/** Karakter yang diterima isian jam: angka, titik, dan titik dua. */
const TIME_CHARACTERS = /^[0-9.:]*$/;

/** Teks memuat huruf, spasi, atau simbol lain di luar angka, titik, dan titik dua. */
export function hasNonTimeCharacters(text: string): boolean {
    return !TIME_CHARACTERS.test(text);
}

/** Jumlah angka jam dan menit yang sah ("08.30" = 4); batas panjang ketikan, pengganti atribut `maxLength`. */
const TIME_DIGITS = 4;

/** Jenis ubahan yang memasukkan teks utuh sekaligus (tempel, seret, isi otomatis), bukan ketikan satu per satu; `inputType` kosong juga dihitung sekaligus. */
const INSERTED_AT_ONCE = new Set([
    'insertFromPaste',
    'insertFromDrop',
    'insertReplacementText',
]);

/** Jam dengan detik ("14:30:00") dari teks sekaligus: hanya jam dan menit yang dipakai. */
const TIME_WITH_SECONDS = /^(\d{1,2})[.:](\d{2})[.:]\d{2}$/;

/**
 * Jenis ubahan yang berlaku: `insertText` dengan lebih dari satu karakter (peramban mengirim `fill` dan isian program lain begitu) adalah
 * teks sekaligus, bukan ketikan.
 */
export function effectiveInputType(
    inputType: string,
    data: string | null,
): string {
    return inputType === 'insertText' && data !== null && data.length > 1
        ? 'insertFromPaste'
        : inputType;
}

function withoutSeconds(raw: string): string {
    const match = TIME_WITH_SECONDS.exec(raw);

    return match ? `${match[1]}.${match[2]}` : raw;
}

function digitCount(text: string): number {
    return text.replace(/\D/g, '').length;
}

/** Teks hasil penyuntingan dan posisi kursor di dalamnya. */
type Typed = { text: string; caret: number };

/** Pemisah jam dan menit yang tampil. */
const SEPARATOR = '.';

/** Jumlah angka jam bila jam lengkap ("08", "23"); angka jam sah 0–23 dijaga `VALID_TIME`, bukan di sini. */
const HOUR_DIGITS = 2;

/** Angka pertama 3–9 tidak mungkin diikuti angka jam kedua yang sah, jadi langsung menjadi jam satu digit berawalan nol. */
const LONE_HOUR_DIGIT = /^[3-9]$/;

/**
 * Hanya angka dan titik yang tinggal (":" menjadi "."); pemisah yang diketik di samping pemisah yang sudah ada diabaikan.
 * Kursor dihitung ulang: jumlah karakter yang tinggal di kiri kursor semula.
 */
function sanitize(raw: string, caret: number): Typed {
    let text = '';
    let kept = 0;

    for (let index = 0; index < raw.length; index += 1) {
        const character = raw[index] === ':' ? SEPARATOR : raw[index];
        const ignored =
            !/[0-9.]/.test(character) ||
            (character === SEPARATOR && text.endsWith(SEPARATOR));

        if (!ignored) {
            text += character;
        }

        if (!ignored && index < caret) {
            kept += 1;
        }
    }

    return { text, caret: kept };
}

/**
 * Teks hanya angka: titik muncul begitu jam dua angka lengkap, dan angka pertama 3–9 menjadi jam satu digit berawalan nol
 * ("830" menjadi "08.30", "8" menjadi "08.", "083" menjadi "08.3"). Kursor tetap di belakang angka yang sama.
 */
function fromDigits({ text, caret }: Typed): Typed {
    const padded = LONE_HOUR_DIGIT.test(text.slice(0, 1));
    const hourDigits = padded ? 1 : HOUR_DIGITS;
    const hour = padded ? `0${text.slice(0, 1)}` : text.slice(0, HOUR_DIGITS);
    const hasSeparator = padded || text.length >= HOUR_DIGITS;
    const shaped = hasSeparator
        ? `${hour}${SEPARATOR}${text.slice(hourDigits)}`
        : text;

    // Posisi angka ke-`digit` di teks jadi: nol depan menggeser semua angka, titik otomatis menggeser angka sesudah jam.
    const positionOf = (digit: number): number =>
        digit + (padded ? 1 : 0) + (digit >= hourDigits ? 1 : 0);

    return {
        text: shaped,
        caret: caret === 0 ? 0 : positionOf(caret - 1) + 1,
    };
}

/** Jam satu angka 3–9 pada teks berpemisah diberi nol di depan, kursor ikut bergeser. */
function padLoneHour({ text, caret }: Typed): Typed {
    const hour = text.slice(0, text.indexOf(SEPARATOR));

    return LONE_HOUR_DIGIT.test(hour)
        ? { text: `0${text}`, caret: caret > 0 ? caret + 1 : 0 }
        : { text, caret };
}

/** Bentuk teks sesudah menyisipkan: yang sudah berpemisah diberi nol di depan jam satu angka, yang hanya angka diberi titik. */
function shapeInserted(cleaned: Typed): Typed {
    return cleaned.text.includes(SEPARATOR)
        ? padLoneHour(cleaned)
        : fromDigits(cleaned);
}

/** Bentuk teks sesudah menghapus: yang sudah berpemisah tidak dipasangi nol lagi, supaya "08.30" bisa disunting menjadi "18.30". */
function shapeDeleted(cleaned: Typed): Typed {
    return cleaned.text.includes(SEPARATOR) ? cleaned : fromDigits(cleaned);
}

/**
 * Backspace tepat di belakang titik menghapus angka sebelum titik. Titik tetap bila menit masih ada atau jam sudah dua angka,
 * selain itu ikut hilang. Kursor tetap di tempat angka itu berada. `null` bila ubahan bukan Backspace di belakang titik.
 */
function backspaceBehindSeparator(
    raw: string,
    caret: number,
    previous: string,
    inputType: string,
): Typed | null {
    const removedSeparator =
        inputType === 'deleteContentBackward' &&
        caret > 0 &&
        /\d/.test(previous.charAt(caret - 1)) &&
        previous.charAt(caret) === SEPARATOR &&
        previous.slice(0, caret) + previous.slice(caret + 1) === raw;

    if (!removedSeparator) {
        return null;
    }

    const hour = previous.slice(0, caret - 1);
    const minutes = previous.slice(caret + 1);
    const separator =
        minutes !== '' || hour.length >= HOUR_DIGITS ? SEPARATOR : '';

    return { text: `${hour}${separator}${minutes}`, caret: hour.length };
}

/** Delete (maju) tepat di depan titik tidak mengubah apa pun: teks dan kursor semula. `null` bila ubahan bukan itu. */
function deleteForwardOfSeparator(
    raw: string,
    caret: number,
    previous: string,
    inputType: string,
): Typed | null {
    const removedSeparator =
        inputType === 'deleteContentForward' &&
        previous.charAt(caret) === SEPARATOR &&
        previous.slice(0, caret) + previous.slice(caret + 1) === raw;

    return removedSeparator ? { text: previous, caret } : null;
}

/**
 * Teks sekaligus yang tidak boleh diubah menjadi jam lain dan teks berhuruf yang disunting dipakai apa adanya, supaya server menolaknya
 * (D-768): teks yang memuat karakter selain angka, titik, dan titik dua, bila masuk sekaligus atau bila teks sebelumnya sudah begitu;
 * dan teks sekaligus dengan lebih dari empat angka selain jam berdetik. `null` bila teks boleh diproses.
 */
function keptAsIs(
    raw: string,
    caret: number,
    previous: string,
    atOnce: boolean,
): Typed | null {
    const hasForeign =
        hasNonTimeCharacters(raw) && (atOnce || hasNonTimeCharacters(previous));
    const tooManyDigits =
        atOnce && digitCount(raw) > TIME_DIGITS && !TIME_WITH_SECONDS.test(raw);

    return hasForeign || tooManyDigits ? { text: raw, caret } : null;
}

/** Spasi putih (spasi, tab, baris baru, spasi tak terputus) di awal dan akhir dibuang; kursor ikut bergeser dan tetap di dalam teks. */
function trimEdges(raw: string, caret: number): Typed {
    const text = raw.trim();
    const removedBefore = raw.length - raw.trimStart().length;

    return {
        text,
        caret: Math.min(Math.max(caret - removedBefore, 0), text.length),
    };
}

/**
 * Teks hasil ketikan dan posisi kursornya (design/04-components/01-buttons-forms.md §9, D-767, D-768). Teks tak sah tidak diubah menjadi
 * jam lain. `inputType` kosong (nilai diganti skrip, ekstensi, atau pengelola isian, bukan ketikan peramban) dan jenis tempel, seret, atau
 * isi otomatis adalah teks sekaligus: spasi di tepinya dibuang, dan teks sekaligus tidak dianggap menghapus.
 */
export function toTyped(
    raw: string,
    caret: number,
    previous: string,
    inputType: string,
): Typed {
    const atOnce = inputType === '' || INSERTED_AT_ONCE.has(inputType);
    const input = atOnce ? trimEdges(raw, caret) : { text: raw, caret };
    const asIs = keptAsIs(input.text, input.caret, previous, atOnce);

    if (asIs) {
        return asIs;
    }

    const typing = inputType.startsWith('insert') && !atOnce;

    // Angka kelima yang diketik diabaikan: teks semula, kursor kembali ke tempat sebelum ketikan.
    if (typing && digitCount(input.text) > TIME_DIGITS) {
        return { text: previous, caret: Math.max(input.caret - 1, 0) };
    }

    const separatorEdit =
        backspaceBehindSeparator(
            input.text,
            input.caret,
            previous,
            inputType,
        ) ??
        deleteForwardOfSeparator(input.text, input.caret, previous, inputType);

    if (separatorEdit) {
        return separatorEdit;
    }

    const source = atOnce ? withoutSeconds(input.text) : input.text;
    const cleaned = sanitize(
        source,
        source === input.text ? input.caret : source.length,
    );
    const deleting = inputType.startsWith('delete');
    const shaped = deleting ? shapeDeleted(cleaned) : shapeInserted(cleaned);

    // Kursor melompati titik yang menyusul jam dua angka ("0|.30" + 9 menjadi "09.|30"). Saat menghapus hanya bila titik itu karakter
    // terakhir ("08|." sesudah menit dihapus), supaya angka berikutnya tidak menempel di depan titik.
    const jumpsOverSeparator =
        shaped.caret === HOUR_DIGITS &&
        shaped.text.charAt(HOUR_DIGITS) === SEPARATOR &&
        (!deleting || shaped.text.length === HOUR_DIGITS + 1);

    return jumpsOverSeparator
        ? { text: shaped.text, caret: shaped.caret + 1 }
        : shaped;
}
