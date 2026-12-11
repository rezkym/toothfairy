import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { PatientProfilePanel } from '@/components/patients/patient-profile-panel';
import type { StaffPatient } from '@/components/patients/patient-options';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        preserveScroll: _preserveScroll,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        preserveScroll?: boolean;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

beforeEach(() => {
    // Umur dihitung dari "hari ini" di zona klinik: kunci tanggalnya, biarkan timer lain berjalan.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2036-03-10T05:00:00Z'));
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

/** Elemen dengan `data-test` (konvensi proyek; bukan `data-testid`). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

const SITI: StaffPatient = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2036-00001',
    phone: '6281234567890',
    account_user_id: 3,
    relationship_to_account: 'child',
    relationship_label: 'Anak',
    account_name: 'Budi Pemilik Akun',
    account_phone: '6281399990000',
    nik: '1234567890123456',
    birth_date: '1990-01-02',
    gender: 'female',
    gender_label: 'Perempuan',
    address: 'Jalan Fiktif 1',
};

const DEFAULTS = {
    patient: SITI,
    clinicTimezone: 'Asia/Jakarta',
    active: 'summary' as const,
    canViewClinical: true,
    canWalkIn: true,
    canMoveAccount: true,
    canLinkAccount: false,
    canResetPassword: true,
    onAction: () => undefined,
};

function openMenu() {
    fireEvent.keyDown(byTest('patient-menu'), { key: 'Enter' });
}

// D-340 (design/03-layout-navigation-tab.md §7a, domains/01-auth-account/ui.md §3): panel kiri `staff/patients/show` = SATU Card berisi profil (avatar inisial, nama,
// meta "umur · jenis kelamin", badge No. RM, aksi "Lainnya" + "Daftarkan ke sesi"), menu tegak bagian, lalu blok
// Identitas dan Kontak & akun. Izin, data identitas, dan isi menu "Lainnya" tidak berubah dari header lama.
describe('PatientProfilePanel (D-340)', () => {
    it('satu Card berisi profil, menu bagian, dan dua blok informasi (tidak ada Card lain di dalamnya)', () => {
        render(<PatientProfilePanel {...DEFAULTS} />);

        const panel = byTest('patient-profile-panel');

        expect(panel.getAttribute('data-slot')).toBe('card');
        expect(panel.querySelectorAll('[data-slot="card"]')).toHaveLength(0);
        expect(
            panel.querySelector('[data-test="patient-tabs"]'),
        ).not.toBeNull();
        expect(
            panel.querySelector('[data-test="patient-info-identity"]'),
        ).not.toBeNull();
        expect(
            panel.querySelector('[data-test="patient-info-contact"]'),
        ).not.toBeNull();
    });

    it('avatar inisial (hiasan, aria-hidden), nama di h1 yang hanya tampil ≥1024px, badge No. RM', () => {
        render(<PatientProfilePanel {...DEFAULTS} />);

        const avatar = byTest('patient-avatar');
        const heading = screen.getByRole('heading', { level: 1 });

        expect(avatar.classList.contains('size-14')).toBe(true);
        expect(avatar.textContent).toBe('SA');
        expect(avatar.closest('[aria-hidden="true"]')).not.toBeNull();
        expect(heading.textContent).toBe('Siti Aminah');
        expect(heading.className).toContain('hidden');
        expect(heading.className).toContain('lg:block');
        expect(byTest('patient-rm-badge').textContent).toBe('RM-2036-00001');
    });

    it('D-392 (S4): nama lengkap juga tampil di kotak profil sebagai paragraf non-heading di samping avatar, hanya di bawah 1024px, tidak terpotong dan aria-hidden (h1 top bar sudah membacanya)', () => {
        render(
            <PatientProfilePanel
                {...DEFAULTS}
                patient={{
                    ...DEFAULTS.patient,
                    name: 'Dewi Kusumaningrum Pratiwi Ramadhani',
                }}
            />,
        );

        const copy = byTest('patient-name-compact');

        expect(copy.tagName).toBe('P');
        expect(copy.textContent).toBe('Dewi Kusumaningrum Pratiwi Ramadhani');
        expect(copy.getAttribute('aria-hidden')).toBe('true');
        // Satu-satunya heading level 1 tetap h1 panel (≥1024px); salinan ini bukan heading.
        expect(screen.getAllByRole('heading', { level: 1 })).toHaveLength(1);
        expect(screen.queryAllByRole('heading', { name: /Dewi/ })).toHaveLength(
            1,
        );
        // Di samping avatar: satu baris profil yang sama dengan avatar.
        expect(byTest('patient-avatar').parentElement?.contains(copy)).toBe(
            true,
        );
        expect(copy.classList.contains('lg:hidden')).toBe(true);
        expect(copy.classList.contains('break-words')).toBe(true);
        expect(copy.classList.contains('truncate')).toBe(false);
        expect(copy.className).not.toMatch(/line-clamp|text-ellipsis/);
        // h1 panel tidak berubah (D-46): tersembunyi di bawah 1024px, tampil mulai lg.
        expect(screen.getByRole('heading', { level: 1 }).className).toContain(
            'lg:block',
        );
    });

    it('meta = "umur · jenis kelamin" (tanpa akun keluarga; itu pindah ke blok Kontak & akun)', () => {
        render(<PatientProfilePanel {...DEFAULTS} />);

        expect(byTest('patient-meta').textContent).toBe('46 th · Perempuan');
    });

    it('meta memakai bagian yang ada saja; tanpa umur dan jenis kelamin barisnya tidak dirender', () => {
        render(
            <PatientProfilePanel
                {...DEFAULTS}
                patient={{ ...SITI, gender: null, gender_label: null }}
            />,
        );
        expect(byTest('patient-meta').textContent).toBe('46 th');

        cleanup();
        render(
            <PatientProfilePanel
                {...DEFAULTS}
                patient={{
                    ...SITI,
                    birth_date: null,
                    gender: null,
                    gender_label: null,
                }}
            />,
        );
        expect(document.querySelector('[data-test="patient-meta"]')).toBeNull();
    });

    it('menu "Lainnya" berurutan Ubah identitas, Pindahkan ke akun lain, Reset password dan memanggil onAction', () => {
        const onAction = vi.fn();

        render(<PatientProfilePanel {...DEFAULTS} onAction={onAction} />);
        openMenu();

        expect(
            screen.getAllByRole('menuitem').map((item) => item.textContent),
        ).toEqual([
            'Ubah identitas',
            'Pindahkan ke akun lain',
            'Reset password',
        ]);

        fireEvent.click(
            screen.getByRole('menuitem', { name: 'Ubah identitas' }),
        );
        expect(onAction).toHaveBeenCalledWith('identity');
    });

    it('item akun mengikuti prop: Tautkan ke akun hanya bila canLinkAccount; Pindahkan dan Reset password hanya bila diizinkan', () => {
        render(
            <PatientProfilePanel
                {...DEFAULTS}
                canMoveAccount={false}
                canLinkAccount
                canResetPassword={false}
            />,
        );
        openMenu();

        expect(
            screen.getAllByRole('menuitem').map((item) => item.textContent),
        ).toEqual(['Ubah identitas', 'Tautkan ke akun']);
    });

    it('"Daftarkan ke sesi": tautan walk-in dengan patient_id bila canWalkIn; tidak dirender untuk dokter', () => {
        render(<PatientProfilePanel {...DEFAULTS} />);

        const link = byTest('register-session-button');

        expect(link.getAttribute('href')).toContain('patient_id=7');
        expect(link.textContent).toBe('Daftarkan ke sesi');

        cleanup();
        render(<PatientProfilePanel {...DEFAULTS} canWalkIn={false} />);
        expect(
            document.querySelector('[data-test="register-session-button"]'),
        ).toBeNull();
        expect(byTest('patient-menu')).not.toBeNull();
    });

    it('D-343, D-344 butir 1: Card tanpa padding/jarak bawaan (gap-0 p-0), lebar 320px mulai 1280px, seksi punya padding sendiri', () => {
        render(<PatientProfilePanel {...DEFAULTS} />);

        const panel = byTest('patient-profile-panel');

        expect([...panel.classList]).toEqual(
            expect.arrayContaining(['gap-0', 'p-0', 'md:p-0', 'xl:w-80']),
        );
        expect(panel.className).not.toMatch(/(^|\s)lg:/);
        // Seksi 1 = profil + aksi (tanpa garis atas), seksi 2 = menu bagian, seksi 3 = blok informasi.
        const sections = [...panel.children] as HTMLElement[];

        expect(sections).toHaveLength(3);
        expect(sections[0].className).toContain('p-4');
        expect(sections[0].className).toContain('md:p-5');
        expect(sections[0].className).not.toContain('border-t');
        expect(
            sections[1].querySelector('[data-test="patient-tabs"]'),
        ).not.toBeNull();
        expect(sections[1].className).toContain('xl:border-t');
        expect(
            sections[2].querySelector('[data-test="patient-info-identity"]'),
        ).not.toBeNull();
        expect(sections[2].className).toContain('border-t');
    });

    it('D-344 butir 2: profil menumpuk avatar di atas nama mulai 1280px (xl:flex-col); h1 tetap muncul mulai lg (D-46)', () => {
        render(<PatientProfilePanel {...DEFAULTS} />);

        const row = byTest('patient-avatar').parentElement;

        expect(row?.className).toContain('flex');
        expect(row?.className).toContain('xl:flex-col');
        // `items-start` sudah berlaku di semua lebar, jadi tumpukan kolom tetap rata kiri.
        expect(row?.className).toContain('items-start');
        expect(screen.getByRole('heading', { level: 1 }).className).toContain(
            'break-words',
        );
    });

    it('urutan DOM = urutan visual: "Lainnya" lalu tombol utama, di atas menu bagian; nama sebelum aksi', () => {
        render(<PatientProfilePanel {...DEFAULTS} />);

        const follows = (a: HTMLElement, b: HTMLElement) =>
            Boolean(
                a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING,
            );

        expect(
            follows(byTest('patient-menu'), byTest('register-session-button')),
        ).toBe(true);
        expect(
            follows(byTest('register-session-button'), byTest('patient-tabs')),
        ).toBe(true);
        expect(
            follows(byTest('patient-tabs'), byTest('patient-info-identity')),
        ).toBe(true);
        expect(
            follows(byTest('patient-rm-badge'), byTest('patient-menu')),
        ).toBe(true);
        expect(panelHasOrderClass()).toBe(false);
    });

    it('target sentuh ≥44px di ponsel pada "Lainnya" dan tombol utama (size-11 / h-11, mengecil mulai 768px)', () => {
        render(<PatientProfilePanel {...DEFAULTS} />);

        expect(byTest('patient-menu').className).toContain('size-11');
        expect(byTest('register-session-button').className).toContain('h-11');
    });

    it('tanpa hak klinis (Admin, Superadmin): tidak ada menu bagian, blok Identitas dan Kontak & akun tetap ada', () => {
        render(<PatientProfilePanel {...DEFAULTS} canViewClinical={false} />);

        expect(byTest('patient-profile-panel').children).toHaveLength(2);

        expect(document.querySelector('[data-test="patient-tabs"]')).toBeNull();
        expect(byTest('patient-info-identity')).not.toBeNull();
        expect(byTest('patient-info-contact')).not.toBeNull();
    });
});

/** Utas kelas `order-*` di panel (mengacak urutan visual tanpa mengubah DOM, dilarang design/06-accessibility.md §Fokus keyboard). */
function panelHasOrderClass(): boolean {
    return [...byTest('patient-profile-panel').querySelectorAll('*')].some(
        (element) =>
            [...element.classList].some((name) => /(^|:)order-/.test(name)),
    );
}
