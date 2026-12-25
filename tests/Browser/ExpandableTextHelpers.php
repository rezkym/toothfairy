<?php

/**
 * Pembantu bersama Browser test untuk `ExpandableText` di daftar (06-testing-pola-browser.md §Teks panjang di daftar, D-955,
 * D-1106). Bukan berkas test (tanpa akhiran `Test.php`); dimuat `require_once`.
 */
const EXPANDABLE_TEXT_POSITIONS = <<<'JS'
async (selector, frames) => {
    await document.fonts.ready;
    const seen = new Set();

    for (let frame = 0; frame < frames; frame++) {
        await new Promise(requestAnimationFrame);
        const box = document.querySelector(selector).getBoundingClientRect();
        seen.add([box.x, box.y, box.width, box.height].join(','));
    }

    return [...seen];
}
JS;

const EXPANDABLE_TEXT_LINES = <<<'JS'
(selector) => {
    const paragraph = document.querySelector(selector);
    const copy = paragraph.cloneNode(true);
    copy.classList.remove('line-clamp-2');
    copy.style.position = 'absolute';
    copy.style.visibility = 'hidden';
    copy.style.width = `${paragraph.getBoundingClientRect().width}px`;
    paragraph.parentElement.append(copy);

    const lineCount = () => Math.round(copy.getBoundingClientRect().height / parseFloat(getComputedStyle(copy).lineHeight));
    const full = lineCount();
    copy.textContent = copy.textContent.trimEnd().replace(/\s+\S+$/, '');
    const withoutLastWord = lineCount();
    copy.remove();

    return [full, withoutLastWord];
}
JS;

/**
 * Posisi dan ukuran `$selector` yang berbeda-beda selama `$frames` frame, tanpa pembulatan. Satu nilai = diam. Dibaca sekali
 * (bukan `assertScript`, yang mengulang sampai lulus sehingga goyang yang berhenti sendiri bisa lolos).
 *
 * @return list<string>
 */
function expandableTextPositions(mixed $page, string $selector, int $frames = 40): array
{
    return $page->script(sprintf('() => (%s)(%s, %d)', EXPANDABLE_TEXT_POSITIONS, json_encode($selector), $frames));
}

/**
 * Syarat batas dua baris pada lebar paragraf saat ini: [baris teks utuh, baris tanpa kata terakhir]. Teks contoh hanya
 * menguji goyang bila hasilnya [3, 2].
 *
 * @return array{0: int, 1: int}
 */
function expandableTextLines(mixed $page, string $paragraph): array
{
    return $page->script(sprintf('() => (%s)(%s)', EXPANDABLE_TEXT_LINES, json_encode($paragraph)));
}
