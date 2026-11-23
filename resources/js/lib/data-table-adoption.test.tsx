import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';

import { describe, expect, it } from 'vite-plus/test';

// Sumber: D-265 (delapan daftar memakai Data Table), D-267 (b), design/04 §7.1a, 06-code-style.md §C2 dan §F3,
// m13-fase-4.md MT-T13.7-01. Memindai halaman dan komponen delapan daftar; tabel lain (admin/users, doctors, branches, dst.)
// tetap `ui/table` langsung [OQ-48].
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
        name: 'staff/change-requests',
        match: /^(pages\/staff\/change-requests\/|components\/change-requests\/)/,
    },
    {
        name: 'staff/sessions',
        match: /^(pages\/staff\/sessions\/|components\/sessions\/)/,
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
];

// Satu halaman memegang dua DataTable dengan satu paginator bersama (prioritas dan lainnya), jadi memasang `Pagination` sendiri.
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

describe('Delapan daftar memakai Data Table (D-265)', () => {
    it.each(AREAS)(
        'memindai berkas $name dan ada yang memasang <DataTable',
        ({ match }) => {
            const area = areaFiles(match);

            expect(area.length).toBeGreaterThan(0);
            expect(area.some(({ code }) => /<DataTable[\s>]/.test(code))).toBe(
                true,
            );
        },
    );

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

    it('tidak memakai SearchField: pencarian lewat DataTableToolbar', () => {
        expect(scannedWhere((code) => /\bSearchField\b/.test(code))).toEqual(
            [],
        );
    });

    it('paginasi di dalam DataTable: ui/pagination hanya di halaman dengan satu paginator untuk dua tabel', () => {
        const direct = scannedWhere((code) =>
            /from '@\/components\/ui\/pagination'/.test(code),
        );

        expect(direct.sort()).toEqual([...SHARED_PAGINATOR_FILES].sort());
    });
});
