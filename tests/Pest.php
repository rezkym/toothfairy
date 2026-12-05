<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency');

/*
|--------------------------------------------------------------------------
| Cincin fokus keyboard [D-114]
|--------------------------------------------------------------------------
|
| Harapan dari design/02 baris 52 (2px, jarak 2px; warna `--ring` = `--primary` oranye #C94500 sejak D-252) dan design/04 aturan
| fokus. Cincin dibuat dengan outline, sehingga jaraknya transparan di atas latar apa pun.
| Warna dibaca lewat canvas 1×1 agar format browser (oklch/rgb) tidak berpengaruh.
|
*/

const DESIGN_FOCUS_RING = ['style' => 'solid', 'width' => '2px', 'offset' => '2px', 'color' => '#C94500'];

/**
 * Ekspresi JS: gaya outline elemen yang sedang fokus. Pakai bersama assertScript, yang diulang
 * otomatis sampai nilai akhir, karena sebagian elemen memakai transition-colors (outline-color
 * ikut beranimasi): `$page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)`.
 */
function activeElementFocusRing(): string
{
    return <<<'JS'
        () => {
            const element = document.activeElement;
            if (! element || element === document.body) {
                return null;
            }
            const style = getComputedStyle(element);
            const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            context.fillStyle = style.outlineColor;
            context.fillRect(0, 0, 1, 1);
            const [red, green, blue, alpha] = context.getImageData(0, 0, 1, 1).data;
            const color = alpha === 255
                ? '#' + [red, green, blue].map((value) => value.toString(16).padStart(2, '0')).join('').toUpperCase()
                : style.outlineColor;

            return { style: style.outlineStyle, width: style.outlineWidth, offset: style.outlineOffset, color };
        }
        JS;
}

/**
 * Tab dari keadaan fokus sekarang sampai `[data-test="{$dataTest}"]` terfokus, dengan batas atas tetap `$max` penekanan.
 * Membuktikan sasaran bisa dicapai hanya dengan keyboard (08 §5A, D-114). Deterministik: tidak memakai wait atau timeout,
 * berhenti begitu sasaran terfokus; bila tidak tercapai, pesan gagal menyebut elemen terakhir yang terfokus.
 */
function tabUntilFocused(mixed $page, string $dataTest, int $max = 80): mixed
{
    $describe = <<<'JS'
        () => {
            const element = document.activeElement;
            const label = (element.textContent || '').trim().slice(0, 40);

            return {
                test: element.dataset.test ?? null,
                description: element.tagName.toLowerCase() + (element.id ? '#' + element.id : '') + (element.dataset.test ? '[data-test=' + element.dataset.test + ']' : '') + ' "' + label + '"',
            };
        }
        JS;
    $focused = $page->script($describe);

    for ($presses = 0; $presses < $max && $focused['test'] !== $dataTest; $presses++) {
        $page->keys('html > body', ['Tab']);
        $focused = $page->script($describe);
    }

    expect($focused['test'])->toBe($dataTest, "Tab {$max} kali tidak mencapai [data-test={$dataTest}]; elemen terakhir yang terfokus: {$focused['description']}");

    return $page;
}
