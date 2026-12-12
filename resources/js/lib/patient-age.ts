/**
 * Umur pasien untuk header `staff/patients/show` (design/03-layout-navigation.md §5, D-133 butir 8): "{n} th" bila sudah >= 1 tahun,
 * "{n} bln" (bulan penuh) bila < 1 tahun. `birthDate` = `Y-m-d` tanpa zona (domains/01-auth-account/ui.md §3); "hari ini" dibaca di zona
 * klinik (`timeZone` dari shared prop `clinicTimezone`, D-73) agar hari ulang tahun tidak bergeser. `now` hanya untuk test.
 */
export function formatPatientAge(
    birthDate: string,
    timeZone: string,
    now: Date = new Date(),
): string {
    const today = Object.fromEntries(
        new Intl.DateTimeFormat('en-CA', {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            timeZone,
        })
            .formatToParts(now)
            .map((part) => [part.type, Number(part.value)]),
    );
    const [year, month, day] = birthDate.split('-').map(Number);
    const months =
        (today.year - year) * 12 +
        (today.month - month) -
        (today.day < day ? 1 : 0);

    return months >= 12 ? `${Math.floor(months / 12)} th` : `${months} bln`;
}
