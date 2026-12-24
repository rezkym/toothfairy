import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Sumber: D-265 (Data Table TanStack), D-285 (semua tabel daftar menjadi Data Table; pengecualian `staff/reports` dan
// `patient/family-members`, D-285 (4)), D-287 (cari lewat `DataTableToolbar`), D-291 (bar atas), D-294
// (`ui/pagination` primitif shadcn yang hanya dipakai `DataTablePagination`), D-304 (paginasi di baris bawah tabel, tanpa bar info), design/04-components/04-data-table.md §Pemakaian dan fitur, §Paginasi,
// 05-code-style-react.md §4.5 dan 05-code-style.md §7.3. Memindai halaman dan komponen semua tabel daftar.
const jsDir = join(process.cwd(), 'resources/js');

const AREAS = [
    {
        name: 'staff/queue',
        match: /^(pages\/staff\/queue\/|components\/queue\/)/,
    },
    {
        name: 'staff/approvals',
        match: /^(pages\/staff\/approvals\/|components\/appointments\/approval-)/,
    },
    {
        name: 'staff/patients',
        match: /^(pages\/staff\/patients\/index\.|components\/patients\/patient-(list|table)\.)/,
    },
    {
        name: 'staff/patients/show (tab Kunjungan, Lampiran, Kontrol)',
        match: /^components\/(visits-history\/staff-visit-history-table|medical-files\/patient-medical-file-table|follow-ups\/staff-patient-follow-up-table)\./,
    },
    {
        name: 'staff/visits/show (panel Lampiran, Kontrol, Riwayat dokter lain)',
        match: /^components\/(medical-files\/medical-file-list|follow-ups\/staff-follow-up-list|visits-history\/staff-visit-history-list)\./,
    },
    {
        name: 'staff/change-requests',
        match: /^(pages\/staff\/change-requests\/|components\/change-requests\/)/,
    },
    {
        name: 'staff/sessions',
        match: /^(pages\/staff\/sessions\/|components\/sessions\/)/,
    },
    {
        name: 'staff/schedules (jadwal rutin dan pengecualian)',
        match: /^(pages\/staff\/schedules\/|components\/schedules\/)/,
    },
    {
        name: 'staff/assistants',
        match: /^(pages\/staff\/assistants\/|components\/assistants\/)/,
    },
    {
        name: 'staff/delegations',
        match: /^(pages\/staff\/delegations\/|components\/delegations\/)/,
    },
    {
        name: 'admin/audit-log',
        match: /^(pages\/admin\/audit-log\.|components\/admin\/audit-log-)/,
    },
    {
        name: 'admin/users',
        match: /^(pages\/admin\/users\.|components\/admin\/user-(table|columns|cells|filters)\.)/,
    },
    {
        name: 'admin/doctors',
        match: /^(pages\/admin\/doctors\.|components\/doctors\/doctor-(table|columns)\.)/,
    },
    {
        name: 'admin/branches',
        match: /^(pages\/admin\/branches\.|components\/branches\/branch-(table|columns)\.)/,
    },
    {
        name: 'admin/consent-texts',
        match: /^(pages\/admin\/consent-texts\/index\.|components\/admin\/consent-text-table\.)/,
    },
    {
        name: 'admin/whatsapp',
        match: /^(pages\/admin\/whatsapp\.|components\/admin\/whatsapp-delivery-table\.)/,
    },
    {
        name: 'admin/tooth-conditions',
        match: /^(pages\/admin\/tooth-conditions\.|components\/admin\/tooth-condition-table\.)/,
    },
    {
        name: 'admin/treatments',
        match: /^(pages\/admin\/treatments\.|components\/admin\/treatment-table\.)/,
    },
    {
        name: 'patient/visits',
        match: /^(pages\/patient\/visits\/index\.|components\/visits-history\/patient-visit-table\.)/,
    },
    {
        name: 'patient/follow-ups',
        match: /^(pages\/patient\/follow-ups\/|components\/follow-ups\/patient-follow-up-table\.)/,
    },
];

// Satu-satunya berkas yang boleh mengimpor primitif `ui/pagination` [D-294 (4)]: halaman tidak memakainya langsung.
const PAGINATION_PRIMITIVE_USERS = [
    'components/data-table/data-table-pagination.tsx',
];

// Berkas di luar area daftar yang memang mengimpor `ui/table`: tiga bagian internal Data Table dan tabel laporan yang
// bergulir sendiri [D-285 (4), D-210 a].
const UI_TABLE_USERS = [
    'components/data-table/data-table-column-header.tsx',
    'components/data-table/data-table.tsx',
    'components/data-table/select-cells.tsx',
    'components/reports/report-table.tsx',
];

// Satu halaman memegang dua DataTable dengan satu paginator bersama (prioritas dan lainnya), jadi memasang baris atas
// (ringkasan pilihan + "Urutkan menurut") dan paginasi bawah sendiri sekali [D-291 (3) diganti D-304].
const SHARED_PAGINATOR_FILES = ['pages/staff/approvals/index.tsx'];

const walk = (dir: string): string[] =>
    readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);

        return statSync(path).isDirectory() ? walk(path) : [path];
    });

const stripComments = (source: string): string =>
    source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');

const files = walk(jsDir)
    .filter((path) => /\.tsx?$/.test(path) && !/\.test\.tsx?$/.test(path))
    .map((path) => ({
        name: relative(jsDir, path),
        code: stripComments(readFileSync(path, 'utf8')),
    }));

const areaFiles = (match: RegExp) =>
    files.filter(({ name }) => match.test(name));

const scanned = AREAS.flatMap(({ match }) => areaFiles(match));

const scannedWhere = (
    test: (code: string, name: string) => boolean,
): string[] =>
    scanned
        .filter(({ code, name }) => test(code, name))
        .map(({ name }) => name);

const importersOf = (specifier: string): string[] =>
    files
        .filter(({ code }) => code.includes(`from '${specifier}'`))
        .map(({ name }) => name)
        .sort((a, b) => a.localeCompare(b));

describe('Semua tabel daftar memakai Data Table (D-265, D-285)', () => {
    it.each(AREAS)(
        'memindai berkas $name dan ada yang memasang <DataTable (atau pembungkus AdminListSection, D-285 (1))',
        ({ match }) => {
            const area = areaFiles(match);

            expect(area.length).toBeGreaterThan(0);
            expect(
                area.some(({ code }) =>
                    /<(DataTable|AdminListSection)[\s>]/.test(code),
                ),
            ).toBe(true);
        },
    );

    it('D-285 (1): AdminListSection (Dokter, Cabang, Teks persetujuan, WhatsApp) sendiri memasang DataTable dan DataTableToolbar', () => {
        const code =
            files.find(
                ({ name }) =>
                    name === 'components/admin/admin-list-section.tsx',
            )?.code ?? '';

        expect(code).toMatch(/<DataTable[\s>]/);
        expect(code).toMatch(/<DataTableToolbar[\s>]/);
    });

    it('tidak ada <Table*> kit atau <table> native langsung: tabel dibangun DataTable', () => {
        expect(
            scannedWhere(
                (code) =>
                    /<Table(Header|Body|Footer|Row|Head|Cell|Caption)?[\s>]/.test(
                        code,
                    ) || /<(table|thead|tbody|tfoot|tr|th|td)[\s>]/.test(code),
            ),
        ).toEqual([]);
    });

    it('tidak mengimpor ui/table: tidak ada tabel buatan halaman', () => {
        expect(
            scannedWhere((code) =>
                /from '@\/components\/ui\/table'/.test(code),
            ),
        ).toEqual([]);
    });

    it('D-285 (4): di seluruh aplikasi hanya Data Table dan tabel laporan yang mengimpor ui/table', () => {
        expect(importersOf('@/components/ui/table')).toEqual(
            [...UI_TABLE_USERS].sort((a, b) => a.localeCompare(b)),
        );
    });

    it('D-287: tidak memakai SearchField langsung: kolom cari lewat DataTableToolbar', () => {
        expect(scannedWhere((code) => /\bSearchField\b/.test(code))).toEqual(
            [],
        );
    });

    it('D-294: ui/pagination hanya primitif di DataTablePagination; tidak ada halaman atau daftar yang mengimpornya', () => {
        expect(importersOf('@/components/ui/pagination')).toEqual(
            PAGINATION_PRIMITIVE_USERS,
        );
        expect(
            scannedWhere((code) =>
                /from '@\/components\/ui\/pagination'/.test(code),
            ),
        ).toEqual([]);
    });

    it('D-304: halaman dengan satu paginator untuk dua tabel memasang baris atas (DataTableTopRow) dan DataTablePagination bawah sendiri, tanpa bar info', () => {
        for (const name of SHARED_PAGINATOR_FILES) {
            const code = files.find((file) => file.name === name)?.code ?? '';

            expect(code).toMatch(/<DataTableTopRow[\s>]/);
            expect(code).toMatch(/<DataTablePagination[\s>]/);
            expect(code).not.toMatch(/DataTableInfoBar/);
        }
    });

    it('D-304: bar info dihapus: tidak ada berkas, impor, atau pemasangan DataTableInfoBar dan tidak ada data-test "-info" bar info', () => {
        expect(
            files
                .map(({ name }) => name)
                .filter((name) => name.includes('data-table-info-bar')),
        ).toEqual([]);
        expect(
            files
                .filter(({ code }) => /DataTableInfoBar/.test(code))
                .map(({ name }) => name),
        ).toEqual([]);
    });
});
