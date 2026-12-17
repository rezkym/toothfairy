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
function hasNonTimeCharacters(text: string): boolean {
    return !TIME_CHARACTERS.test(text);
}

/** Jumlah angka jam dan menit yang sah ("08.30" = 4); batas panjang ketikan, pengganti atribut `maxLength`. */
const TIME_DIGITS = 4;

/** Jam dengan detik dari teks sekaligus: titik dua di kedua pemisah dan detik 00–59 ("14:30:00"); hanya jam dan menit yang dipakai. */
const TIME_WITH_SECONDS = /^(\d{1,2}):(\d{2}):[0-5]\d$/;

/** Jenis ubahan ketikan satu karakter; jenis `delete*` adalah penghapusan, semua jenis lain adalah teks sekaligus (D-768). */
const TYPED_CHARACTER = 'insertText';

/** Jenis yang dipakai untuk teks sekaligus yang datang sebagai `insertText` tanpa data atau berdata lebih dari satu karakter. */
const INSERTED_AT_ONCE = 'insertFromPaste';

/** Jenis ubahan urungkan dan ulangi: peramban mengembalikan teks dari riwayatnya sendiri, yang bisa berbeda dari teks yang tampil (D-768). */
const HISTORY_INPUT_TYPES = ['historyUndo', 'historyRedo'];

/** Teks yang seluruhnya angka. */
const DIGITS_ONLY = /^\d+$/;

/** `raw` sama dengan `previous` ditambah tepat satu karakter (dihitung per code point) di posisi mana pun. */
function addsOneCharacter(raw: string, previous: string): boolean {
    const after = Array.from(raw);
    const before = Array.from(previous);
    const firstDifference = before.findIndex(
        (character, index) => character !== after[index],
    );
    const inserted = firstDifference === -1 ? before.length : firstDifference;

    return (
        after.length === before.length + 1 &&
        after.slice(inserted + 1).join('') === before.slice(inserted).join('')
    );
}

/**
 * Jenis ubahan yang berlaku. Ketikan satu karakter dibaca `insertText`: `insertText` dengan `data` tepat satu karakter, atau
 * `insertCompositionText` yang teks barunya sama dengan teks sebelumnya ditambah tepat satu karakter (papan ketik ponsel mengirim ketikan
 * biasa begini, dengan `data` seluruh teks komposisi). `insertText` lain (tanpa `data` atau lebih dari satu karakter, seperti `fill`)
 * dibaca teks sekaligus. Jenis lain dikembalikan apa adanya; `toTyped` menganggap semua yang bukan ketikan dan bukan `delete*` teks sekaligus.
 */
export function effectiveInputType(
    inputType: string,
    data: string | null,
    raw: string,
    previous: string,
): string {
    if (inputType === TYPED_CHARACTER) {
        return data !== null && Array.from(data).length === 1
            ? TYPED_CHARACTER
            : INSERTED_AT_ONCE;
    }

    return inputType === 'insertCompositionText' &&
        addsOneCharacter(raw, previous)
        ? TYPED_CHARACTER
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
 * Teks sekaligus yang dipakai apa adanya supaya server menolaknya (D-768): memuat karakter selain angka, titik, dan titik dua, atau
 * lebih dari empat angka selain jam berdetik.
 */
function keptAtOnce(text: string): boolean {
    return (
        hasNonTimeCharacters(text) ||
        (digitCount(text) > TIME_DIGITS && !TIME_WITH_SECONDS.test(text))
    );
}

/** Teks berhuruf yang disunting (diketik di dalamnya atau dihapus sebagiannya) dipakai apa adanya selama masih berhuruf (D-768). */
function keptEdited(text: string, previous: string): boolean {
    return hasNonTimeCharacters(text) && hasNonTimeCharacters(previous);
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

/** Kursor berada di belakang jam dua angka dan tepat di depan titik ("0|.30" sesudah angka jam kedua diketik). */
function hourEndsBeforeSeparator({ text, caret }: Typed): boolean {
    return caret === HOUR_DIGITS && text.charAt(HOUR_DIGITS) === SEPARATOR;
}

function afterSeparator({ text, caret }: Typed): Typed {
    return { text, caret: caret + 1 };
}

/** Bentuk akhir sesudah menyisipkan: kursor melompati titik yang menyusul jam dua angka ("0|.30" + 9 menjadi "09.|30"). */
function settleInserted(cleaned: Typed): Typed {
    const shaped = shapeInserted(cleaned);

    return hourEndsBeforeSeparator(shaped) ? afterSeparator(shaped) : shaped;
}

/** Bentuk akhir sesudah menghapus: kursor melompati titik hanya bila titik itu karakter terakhir ("08|." sesudah menit dihapus). */
function settleDeleted(cleaned: Typed): Typed {
    const shaped = shapeDeleted(cleaned);

    return hourEndsBeforeSeparator(shaped) &&
        shaped.text.length === HOUR_DIGITS + 1
        ? afterSeparator(shaped)
        : shaped;
}

/**
 * Ketikan satu karakter yang ditolak: teks semula dan kursor sebelum karakter itu (D-768), bila angka itu membuat isian berisi lebih dari empat
 * angka; bila pemisah itu menjadi pemisah kedua pada isian berisi empat angka ("08.30" lalu "."); atau bila huruf, spasi, atau simbol
 * itu tidak menggantikan seleksi. `null` bila ketikan diterima.
 */
function rejectedKeystroke(
    raw: string,
    caret: number,
    previous: string,
): Typed | null {
    const added = addsOneCharacter(raw, previous);
    // Karakter yang ditambahkan bisa lebih dari satu satuan UTF-16 (emoji); kursor kembali ke depannya.
    const typedLength = added ? raw.length - previous.length : 1;
    const before = Math.max(caret - typedLength, 0);
    const typedCharacter = added ? raw.slice(before, caret) : '';
    const secondSeparator =
        /[.:]/.test(typedCharacter) &&
        digitCount(raw) === TIME_DIGITS &&
        raw.replace(/[^.:]/g, '').length > 1;
    const rejected =
        digitCount(raw) > TIME_DIGITS ||
        secondSeparator ||
        (added && hasNonTimeCharacters(raw));

    return rejected ? { text: previous, caret: before } : null;
}

/** Ketikan satu karakter: teks berhuruf disunting apa adanya, ketikan yang ditolak mengembalikan teks semula, selain itu dirapikan. */
function typed(raw: string, caret: number, previous: string): Typed {
    return keptEdited(raw, previous)
        ? { text: raw, caret }
        : (rejectedKeystroke(raw, caret, previous) ??
              settleInserted(sanitize(raw, caret)));
}

/** Penghapusan (Backspace, Delete, seleksi): teks berhuruf disunting apa adanya, titik dijaga, selain itu dirapikan tanpa nol baru. */
function deleted(
    raw: string,
    caret: number,
    previous: string,
    inputType: string,
): Typed {
    if (keptEdited(raw, previous)) {
        return { text: raw, caret };
    }

    return (
        backspaceBehindSeparator(raw, caret, previous, inputType) ??
        deleteForwardOfSeparator(raw, caret, previous, inputType) ??
        settleDeleted(sanitize(raw, caret))
    );
}

/**
 * Urungkan atau ulangi yang mengembalikan angka saja (spasi tepinya dibuang lebih dulu): dipakai apa adanya, tanpa titik dan tanpa nol
 * tambahan, karena angka itu berasal dari riwayat peramban dan bukan dari ketikan petugas ("1414" tidak menjadi jam 14.14). `null` bila bukan itu.
 */
function restoredDigits(
    raw: string,
    caret: number,
    inputType: string,
): Typed | null {
    const input = trimEdges(raw, caret);

    return HISTORY_INPUT_TYPES.includes(inputType) &&
        DIGITS_ONLY.test(input.text)
        ? input
        : null;
}

/** Teks sekaligus (tempel, seret, isi otomatis, urungkan, ulangi, komposisi utuh): spasi tepi dibuang, jam berdetik dipangkas, dan teks tak sah tidak diubah. */
function insertedAtOnce(raw: string, caret: number): Typed {
    const input = trimEdges(raw, caret);

    if (keptAtOnce(input.text)) {
        return input;
    }

    const source = withoutSeconds(input.text);

    return settleInserted(
        sanitize(source, source === input.text ? input.caret : source.length),
    );
}

/**
 * Teks hasil ketikan dan posisi kursornya (design/04-components/01-buttons-forms.md §9, D-767, D-768). Hanya ketikan satu karakter
 * (`insertText`, lihat `effectiveInputType`) dan penghapusan (`delete*`) yang disunting; semua jenis lain, termasuk `inputType` kosong
 * (nilai diganti skrip, ekstensi, atau pengelola isian), adalah teks sekaligus. Teks tak sah tidak diubah menjadi jam lain.
 * Urungkan dan ulangi yang mengembalikan angka saja dipakai apa adanya (`restoredDigits`).
 */
export function toTyped(
    raw: string,
    caret: number,
    previous: string,
    inputType: string,
): Typed {
    if (inputType === TYPED_CHARACTER) {
        return typed(raw, caret, previous);
    }

    return inputType.startsWith('delete')
        ? deleted(raw, caret, previous, inputType)
        : (restoredDigits(raw, caret, inputType) ?? insertedAtOnce(raw, caret));
}
