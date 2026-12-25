import { readdirSync, readFileSync } from 'node:fs';
import { basename, dirname, join, relative, resolve, sep } from 'node:path';

import ts from 'typescript';
import { describe, expect, it } from 'vite-plus/test';

// Aturan penempatan berkas pendukung: project_doc/06-testing-konvensi.md §Fixture, harness, dan data golden.
const jsDir = join(process.cwd(), 'resources/js');
const supportDir = join(jsDir, 'test-support');
const supportName =
    /(?:-fixtures?\.tsx?|-harness\.tsx|-expectation\.ts|\.golden\..+)$|^stub-.*\.ts$/;
const files = readdirSync(jsDir, { withFileTypes: true, recursive: true })
    .filter((entry) => entry.isFile() && !/\.test\./.test(entry.name))
    .map((entry) => join(entry.parentPath, entry.name))
    .filter((file) => !file.startsWith(`${supportDir}${sep}`))
    .sort();

function moduleSpecifier(node: ts.Node): ts.Expression | undefined {
    if (ts.isImportDeclaration(node) || ts.isExportDeclaration(node)) {
        return node.moduleSpecifier;
    }

    if (
        ts.isCallExpression(node) &&
        node.expression.kind === ts.SyntaxKind.ImportKeyword
    ) {
        return node.arguments[0];
    }

    if (ts.isImportTypeNode(node) && ts.isLiteralTypeNode(node.argument)) {
        return node.argument.literal;
    }
}

function importsTestSupport(file: string): boolean {
    const source = ts.createSourceFile(
        file,
        readFileSync(file, 'utf8'),
        ts.ScriptTarget.Latest,
    );

    function scan(node: ts.Node): true | undefined {
        const specifier = moduleSpecifier(node);

        if (specifier && ts.isStringLiteralLike(specifier)) {
            const name = specifier.text;
            const target = name.startsWith('@/')
                ? resolve(jsDir, name.slice(2))
                : name.startsWith('./') || name.startsWith('../')
                  ? resolve(dirname(file), name)
                  : undefined;

            if (
                target === supportDir ||
                target?.startsWith(`${supportDir}${sep}`)
            ) {
                return true;
            }
        }

        return ts.forEachChild(node, scan);
    }

    return scan(source) === true;
}

describe('berkas pendukung test JavaScript', () => {
    it('kode aplikasi tidak mengimpor dari test-support (D-1118)', () => {
        const sourceFiles = files.filter((file) => /\.tsx?$/.test(file));

        expect(sourceFiles.length).toBeGreaterThan(0);
        expect(
            sourceFiles
                .filter(importsTestSupport)
                .map((file) => relative(jsDir, file)),
        ).toEqual([]);
    });

    it('semua berkas pendukung test berada di test-support (D-470, D-1118)', () => {
        const misplaced = files.filter((file) =>
            supportName.test(basename(file)),
        );

        expect(misplaced.map((file) => relative(jsDir, file))).toEqual([]);
    });
});
