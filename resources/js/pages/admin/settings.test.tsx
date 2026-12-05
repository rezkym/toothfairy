import { cleanup, render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vite-plus/test";

import Settings from "@/pages/admin/settings";

const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock("@inertiajs/react", () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    Form: ({ children }: { children: (state: object) => ReactNode }) => (
        <form>{children({ processing: false, errors: state.errors })}</form>
    ),
}));

beforeEach(() => {
    state.errors = {};
});

afterEach(cleanup);

function renderPage(capacity = 5) {
    return render(
        <Settings systemSettings={{ default_session_capacity: capacity }} />,
    );
}

function text(selector: string): string | null | undefined {
    return document.querySelector(selector)?.textContent;
}

const SECTION = '[data-test="settings-section-default-session-capacity"]';

// Harapan dipindah dari Browser (D-402): OPS-07, D-109 (teks halaman: judul, h1, seksi "Kuota default sesi" dengan label dan
// deskripsi kiri, field kanan, bantuan, satu tombol Simpan, inputmode numerik) dan design/04 §2.1 (galat di bawah field,
// `aria-invalid`, `aria-describedby`, fokus ke field; galat hilang saat nilai diperbaiki). Pesan galat Indonesia dari server dibuktikan
// Feature `SystemSettingManagementTest`.
describe("admin/settings (OPS-07, D-109)", () => {
    it("OPS-07, D-109: judul, h1, seksi kuota default (label + deskripsi kiri, field kanan) dan tombol Simpan", () => {
        renderPage(5);

        expect(text("title")).toBe("Pengaturan sistem");
        expect(text("h1")).toBe("Pengaturan sistem");
        expect(text(`${SECTION} h2`)).toBe("Kuota default sesi");
        expect(text('[data-test="settings-section-label"]')).toContain(
            "Jumlah pasien yang dapat mendaftar pada satu sesi. Dipakai sebagai isian awal saat membuat jadwal atau sesi baru. Jadwal dan sesi yang sudah ada tidak berubah.",
        );
        expect(text('label[for="default_session_capacity"]')).toBe(
            "Kuota default",
        );
        expect(
            (
                document.querySelector(
                    "#default_session_capacity",
                ) as HTMLInputElement
            ).value,
        ).toBe("5");
        expect(text("#default_session_capacity-help")).toBe(
            "Isi bilangan bulat 1–65535.",
        );
        expect(
            document
                .querySelector("#default_session_capacity")
                ?.getAttribute("inputmode"),
        ).toBe("numeric");
        expect(text('[data-test="save-default-session-capacity-button"]')).toBe(
            "Simpan",
        );
        expect(document.querySelectorAll('button[type="submit"]').length).toBe(
            1,
        );
    });

    it("D-108: nilai awal mengikuti props, kunci pengaturan terkirim sebagai input tersembunyi", () => {
        renderPage(12);

        expect(
            (
                document.querySelector(
                    "#default_session_capacity",
                ) as HTMLInputElement
            ).value,
        ).toBe("12");
        expect(
            document.querySelector('input[name="key"]')?.getAttribute("value"),
        ).toBe("default_session_capacity");
    });

    it("design/04 §2.1: tanpa galat, field tidak ditandai invalid dan menunjuk bantuan", () => {
        renderPage();
        const field = document.querySelector("#default_session_capacity");

        expect(field?.getAttribute("aria-invalid")).toBeNull();
        expect(field?.getAttribute("aria-describedby")).toBe(
            "default_session_capacity-help",
        );
        expect(text("#default_session_capacity-error")).toBeUndefined();
    });

    it.each([
        "Isi kuota default.",
        "Kuota default minimal 1.",
        "Kuota default maksimal 65535.",
        "Kuota default harus berupa bilangan bulat.",
    ])(
        'design/04 §2.1, D-108: galat "%s" di bawah field dengan aria-invalid, aria-describedby, dan fokus ke field',
        (message) => {
            state.errors = { value: message };
            renderPage();
            const field = document.querySelector("#default_session_capacity");

            expect(text("#default_session_capacity-error")).toBe(message);
            expect(field?.getAttribute("aria-invalid")).toBe("true");
            expect(field?.getAttribute("aria-describedby")).toBe(
                "default_session_capacity-error",
            );
            expect(document.activeElement).toBe(field);
        },
    );

    it("design/04 §2.1: galat key tampil di atas tombol dan galat value hilang setelah nilai diperbaiki", () => {
        state.errors = { key: "Pengaturan ini tidak tersedia." };
        const { unmount } = renderPage();

        expect(text("#key-error")).toBe("Pengaturan ini tidak tersedia.");
        expect(screen.queryByText("Kuota default minimal 1.")).toBeNull();
        unmount();

        state.errors = {};
        renderPage();

        expect(document.querySelector("#key-error")).toBeNull();
        expect(
            document.querySelector("#default_session_capacity-error"),
        ).toBeNull();
    });
});
