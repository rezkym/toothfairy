<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

// D-17: hanya mode terang. Tidak ada halaman pengaturan tampilan, toggle tema,
// blok `.dark`, maupun kelas `dark:` (design/02-design-tokens.md §1 dan §12 butir 2; 05-code-style-react.md §4.3; domains/01-auth-account/ui.md §1).

it('D-17: route appearance kit tidak terdaftar', function () {
    expect(Route::has('appearance.edit'))->toBeFalse();
});

it('D-17: halaman settings/appearance menghasilkan 404', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/settings/appearance')
        ->assertNotFound();
});

it('D-17: halaman tidak menerima prop appearance', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $this->actingAs($user)
        ->withUnencryptedCookie('appearance', 'dark')
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('appearance'));
});

it('D-17: dokumen HTML tidak memasang tema gelap walau cookie appearance=dark', function () {
    $html = $this->withUnencryptedCookie('appearance', 'dark')
        ->get(route('login'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->not->toMatch('/<html[^>]*class="[^"]*\bdark\b/')
        ->not->toContain('prefers-color-scheme')
        ->not->toContain('html.dark');
});

it('D-17: app.css tidak punya blok .dark maupun varian dark', function () {
    $css = File::get(resource_path('css/app.css'));

    expect($css)
        ->not->toMatch('/^\s*\.dark\s*\{/m')
        ->not->toContain('@custom-variant dark');
});

it('D-17: tidak ada kelas dark: di resources/js', function () {
    $offenders = collect(File::allFiles(resource_path('js')))
        ->filter(fn (SplFileInfo $file) => str_contains(File::get($file->getPathname()), 'dark:'))
        ->map(fn (SplFileInfo $file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});
