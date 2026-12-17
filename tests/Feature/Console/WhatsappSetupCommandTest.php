<?php

use App\Console\Commands\WhatsappSetupCommand;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Laravel\Prompts\Prompt;
use Symfony\Component\Console\Input\InputInterface;

beforeEach(function () {
    $this->originalEnvironmentPath = $this->app->environmentPath();
    $this->setupDirectory = storage_path('framework/testing/whatsapp-setup-'.bin2hex(random_bytes(8)));
    $this->serviceDirectory = $this->setupDirectory.'/whatsapp-service';
    File::makeDirectory($this->serviceDirectory, 0700, true);
    $this->rootEnvironment = $this->setupDirectory.'/.env';
    $this->serviceEnvironment = $this->serviceDirectory.'/.env';
    File::put($this->rootEnvironment, "APP_ENV=local\nWHATSAPP_SERVICE_SECRET=\n");
    File::put($this->serviceEnvironment, "PORT=3001\nWHATSAPP_SERVICE_SECRET=\n");
    File::put($this->serviceDirectory.'/.env.example', "PORT=3001\nWHATSAPP_SERVICE_SECRET=\n");
    $this->app->useEnvironmentPath($this->setupDirectory);

    if (class_exists(WhatsappSetupCommand::class)) {
        $command = new class($this->serviceDirectory) extends WhatsappSetupCommand
        {
            public function __construct(private readonly string $fixtureDirectory)
            {
                parent::__construct();
            }

            protected function serviceDirectory(): string
            {
                return $this->fixtureDirectory;
            }

            protected function configurePrompts(InputInterface $input): void
            {
                parent::configurePrompts($input);

                // APP_ENV=production mematikan runningUnitTests(); pertahankan adapter prompt test.
                Prompt::interactive(true);
                Prompt::fallbackWhen(true);
            }
        };
        $this->app->make(Kernel::class)->registerCommand($command);
    }
});

afterEach(function () {
    $this->app->useEnvironmentPath($this->originalEnvironmentPath);
    (new Filesystem)->deleteDirectory($this->setupDirectory);
});

it('OPS-01, DL-58: menyimpan kunci sama 64 hex tanpa membocorkannya di seluruh output', function () {
    $this->withoutMockingConsoleOutput();

    expect($this->artisan('app:whatsapp-setup'))->toBe(0);
    preg_match('/^WHATSAPP_SERVICE_SECRET=([0-9a-f]{64})$/m', File::get($this->rootEnvironment), $matches);
    expect($matches)->toHaveCount(2);
    $secret = $matches[1];
    $output = Artisan::output();

    expect(File::get($this->serviceEnvironment))->toBe("PORT=3001\nWHATSAPP_SERVICE_SECRET={$secret}\n")
        ->and($output)->not->toContain($secret)
        ->and($output)->toContain('Kunci bersama berhasil disimpan di .env dan whatsapp-service/.env.')
        ->toContain('Nyalakan ulang composer run dev dan layanan WhatsApp (npm --prefix whatsapp-service run start).');
});

it('DL-58: mempertahankan komentar urutan akhir baris dan izin root serta mengamankan file layanan', function (string $ending, string $empty) {
    $root = "# Komentar{$ending}APP_ENV=local{$ending}WHATSAPP_SERVICE_SECRET={$empty}{$ending}OTHER=utuh";
    $service = "# Layanan{$ending}PORT=3001{$ending}WHATSAPP_SERVICE_SECRET={$empty}{$ending}# Akhir{$ending}";
    File::put($this->rootEnvironment, $root);
    File::put($this->serviceEnvironment, $service);
    chmod($this->rootEnvironment, 0640);
    chmod($this->serviceEnvironment, 0644);

    $this->artisan('app:whatsapp-setup')->assertExitCode(0);

    expect(preg_replace('/WHATSAPP_SERVICE_SECRET=[^\r\n]*/', 'WHATSAPP_SERVICE_SECRET=', File::get($this->rootEnvironment)))
        ->toBe(str_replace('WHATSAPP_SERVICE_SECRET='.$empty, 'WHATSAPP_SERVICE_SECRET=', $root))
        ->and(preg_replace('/WHATSAPP_SERVICE_SECRET=[^\r\n]*/', 'WHATSAPP_SERVICE_SECRET=', File::get($this->serviceEnvironment)))
        ->toBe(str_replace('WHATSAPP_SERVICE_SECRET='.$empty, 'WHATSAPP_SERVICE_SECRET=', $service));
    clearstatcache();
    expect(fileperms($this->rootEnvironment) & 0777)->toBe(0640)
        ->and(fileperms($this->serviceEnvironment) & 0777)->toBe(0600);
})->with([["\n", ''], ["\r\n", '""'], ["\n", "''"], ["\n", '   ']]);

it('DL-58: membuat file layanan dari contoh jika belum ada', function () {
    File::delete($this->serviceEnvironment);

    $this->artisan('app:whatsapp-setup')->assertExitCode(0);

    expect(File::get($this->serviceEnvironment))->toMatch('/^PORT=3001\nWHATSAPP_SERVICE_SECRET=[0-9a-f]{64}\n$/');
    clearstatcache();
    expect(fileperms($this->serviceEnvironment) & 0777)->toBe(0600);
});

it('DL-58: menolak kunci lama di salah satu file tanpa mengubah kedua file', function (string $file, string $value) {
    File::put($this->{$file}, "WHATSAPP_SERVICE_SECRET={$value}\n");
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('Kunci WhatsApp sudah terisi. Gunakan --force untuk mengganti kunci di kedua file. Setelah diganti, nyalakan ulang aplikasi dan layanan WhatsApp yang sedang berjalan.')
        ->assertExitCode(1);

    expect(File::get($this->rootEnvironment))->toBe($root)
        ->and(File::get($this->serviceEnvironment))->toBe($service);
})->with([['rootEnvironment', 'lama'], ['serviceEnvironment', '"lama dengan spasi"']]);

it('DL-58: force mengganti nilai lama berkutip dan spasi assignment di kedua file', function () {
    File::put($this->rootEnvironment, "# WHATSAPP_SERVICE_SECRET=komentar\n WHATSAPP_SERVICE_SECRET = 'lama-root'\n");
    File::put($this->serviceEnvironment, "PORT=3001\nWHATSAPP_SERVICE_SECRET=\"lama-service\"\n");

    $this->artisan('app:whatsapp-setup', ['--force' => true])->assertExitCode(0);

    preg_match('/^WHATSAPP_SERVICE_SECRET=([0-9a-f]{64})$/m', File::get($this->serviceEnvironment), $matches);
    expect($matches)->toHaveCount(2);
    expect(File::get($this->rootEnvironment))->toBe("# WHATSAPP_SERVICE_SECRET=komentar\nWHATSAPP_SERVICE_SECRET={$matches[1]}\n");
});

it('DL-58: production meminta konfirmasi dan penolakan tidak mengubah file', function (bool $confirmed) {
    $this->app->instance('env', 'production');
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);

    $this->artisan('app:whatsapp-setup')
        ->expectsConfirmation('Are you sure you want to run this command?', $confirmed ? 'yes' : 'no')
        ->assertExitCode($confirmed ? 0 : 1);

    if (! $confirmed) {
        expect(File::get($this->rootEnvironment))->toBe($root)
            ->and(File::get($this->serviceEnvironment))->toBe($service);
    } else {
        expect(File::get($this->rootEnvironment))->not->toBe($root);
    }
})->with([false, true]);

it('DL-58: force melewati konfirmasi production seperti ConfirmableTrait', function () {
    $this->app->instance('env', 'production');

    $this->artisan('app:whatsapp-setup', ['--force' => true])->assertExitCode(0);
});

it('DL-58: baris kunci hilang menghentikan penulisan kedua file', function (string $file) {
    File::put($this->{$file}, "# WHATSAPP_SERVICE_SECRET=\nPORT=3001\n");
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);
    $label = $file === 'rootEnvironment' ? '.env' : 'whatsapp-service/.env';

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput("Baris WHATSAPP_SERVICE_SECRET tidak ditemukan di {$label}. Tambahkan baris WHATSAPP_SERVICE_SECRET= lalu coba lagi.")
        ->assertExitCode(1);

    expect(File::get($this->rootEnvironment))->toBe($root)
        ->and(File::get($this->serviceEnvironment))->toBe($service);
})->with(['rootEnvironment', 'serviceEnvironment']);

it('DL-58: root tidak ada ditolak tanpa membuatnya atau mengubah layanan', function () {
    File::delete($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('File .env tidak ditemukan. Salin .env.example ke .env terlebih dahulu.')
        ->assertExitCode(1);

    expect(File::exists($this->rootEnvironment))->toBeFalse()
        ->and(File::get($this->serviceEnvironment))->toBe($service);
});

it('DL-58: contoh layanan hilang ditolak sebelum root diubah', function () {
    File::delete([$this->serviceEnvironment, $this->serviceDirectory.'/.env.example']);
    $root = File::get($this->rootEnvironment);

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('File whatsapp-service/.env.example tidak ditemukan. Siapkan file contoh layanan WhatsApp terlebih dahulu.')
        ->assertExitCode(1);

    expect(File::get($this->rootEnvironment))->toBe($root)
        ->and(File::exists($this->serviceEnvironment))->toBeFalse();
});

it('DL-58: konfigurasi cache hanya diberi petunjuk tanpa menghapus cache', function () {
    $this->app->instance('config_loaded_from_cache', true);

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('Konfigurasi sedang di-cache. Jalankan php artisan config:clear sebelum menyalakan ulang aplikasi.')
        ->assertExitCode(0);

    expect($this->app->configurationIsCached())->toBeTrue();
});

it('DL-58: gagal menulis layanan memulihkan root tanpa membocorkan secret', function (bool $rollbackFails) {
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);
    $filesystem = new Filesystem;
    File::shouldReceive('get')->andReturnUsing(fn (string $path) => $filesystem->get($path));
    File::shouldReceive('exists')->andReturnUsing(fn (string $path) => $filesystem->exists($path));
    File::shouldReceive('replace')->once()->with($this->rootEnvironment, Mockery::type('string'), Mockery::type('int'))
        ->andReturnUsing(fn (string $path, string $content, int $mode) => $filesystem->replace($path, $content, $mode));
    File::shouldReceive('replace')->once()->with($this->serviceEnvironment, Mockery::type('string'), 0600)
        ->andThrow(new RuntimeException('secret-sensitive-exception'));
    $rollback = File::shouldReceive('replace')->once()->with($this->rootEnvironment, $root, Mockery::type('int'));
    if ($rollbackFails) {
        $rollback->andThrow(new RuntimeException('secret-sensitive-rollback'));
    } else {
        $rollback->andReturnUsing(fn (string $path, string $content, int $mode) => $filesystem->replace($path, $content, $mode));
    }

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput($rollbackFails
            ? 'Kunci bersama gagal disimpan dan pemulihan gagal. Periksa kedua file sebelum menyalakan layanan.'
            : 'Kunci bersama gagal disimpan. Periksa izin akses kedua file, lalu coba lagi.')
        ->doesntExpectOutputToContain('secret-sensitive')
        ->assertExitCode(1);

    if (! $rollbackFails) {
        expect($filesystem->get($this->rootEnvironment))->toBe($root);
    }
    expect($filesystem->get($this->serviceEnvironment))->toBe($service);
    File::swap($filesystem);
})->with([false, true]);

/** Lima baris database layanan seperti di whatsapp-service/.env.example (D-736). */
function whatsappDatabaseLines(string $password = '', string $ending = "\n"): string
{
    return implode($ending, [
        'WHATSAPP_DB_HOST=127.0.0.1',
        'WHATSAPP_DB_PORT=3306',
        'WHATSAPP_DB_DATABASE=toothfairy_whatsapp',
        'WHATSAPP_DB_USERNAME=toothfairy_whatsapp',
        'WHATSAPP_DB_PASSWORD='.$password,
    ]).$ending;
}

it('D-737: pemasangan baru mengisi sandi database layanan acak 64 hex tanpa menampilkannya', function () {
    $this->withoutMockingConsoleOutput();
    File::put($this->serviceDirectory.'/.env.example', "PORT=3001\nWHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines());
    File::delete($this->serviceEnvironment);

    expect($this->artisan('app:whatsapp-setup'))->toBe(0);

    $output = Artisan::output();
    $pattern = '/^PORT=3001\nWHATSAPP_SERVICE_SECRET=([0-9a-f]{64})\nWHATSAPP_DB_HOST=127\.0\.0\.1\nWHATSAPP_DB_PORT=3306\nWHATSAPP_DB_DATABASE=toothfairy_whatsapp\nWHATSAPP_DB_USERNAME=toothfairy_whatsapp\nWHATSAPP_DB_PASSWORD=([0-9a-f]{64})\n$/';
    expect(File::get($this->serviceEnvironment))->toMatch($pattern);
    preg_match($pattern, File::get($this->serviceEnvironment), $matches);

    expect($matches[2])->not->toBe($matches[1])
        ->and($output)->not->toMatch('/[0-9a-f]{64}/')
        ->toContain('Kunci bersama berhasil disimpan di .env dan whatsapp-service/.env.')
        ->toContain('docker/mysql/whatsapp-database.sh')
        ->toContain('Nyalakan ulang composer run dev dan layanan WhatsApp (npm --prefix whatsapp-service run start).');
});

it('D-737: kunci sama dan sandi kosong hanya mengisi sandi tanpa mengubah kunci dan .env akar', function () {
    $this->withoutMockingConsoleOutput();
    $key = str_repeat('ab', 32);
    $root = "APP_ENV=local\nWHATSAPP_SERVICE_SECRET={$key}\nOTHER=utuh";
    $service = "PORT=3001\nWHATSAPP_SERVICE_SECRET={$key}\n";
    File::put($this->rootEnvironment, $root);
    File::put($this->serviceEnvironment, $service.whatsappDatabaseLines());
    File::put($this->serviceDirectory.'/.env.example', "PORT=3001\nWHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines());
    chmod($this->serviceEnvironment, 0644);

    expect($this->artisan('app:whatsapp-setup'))->toBe(0);

    $output = Artisan::output();
    $filled = File::get($this->serviceEnvironment);
    expect(File::get($this->rootEnvironment))->toBe($root)
        ->and($filled)->toMatch('/WHATSAPP_DB_PASSWORD=[0-9a-f]{64}\n$/')
        ->and(preg_replace('/WHATSAPP_DB_PASSWORD=[0-9a-f]{64}/', 'WHATSAPP_DB_PASSWORD=', $filled))->toBe($service.whatsappDatabaseLines())
        ->and($output)->not->toMatch('/[0-9a-f]{64}/')
        ->toContain('Kunci bersama tidak diubah.')
        ->toContain('docker/mysql/whatsapp-database.sh')
        ->toContain('Nyalakan ulang composer run dev dan layanan WhatsApp (npm --prefix whatsapp-service run start).');
    clearstatcache();
    expect(fileperms($this->serviceEnvironment) & 0777)->toBe(0600);
});

it('D-737: kunci dan sandi terisi lengkap ditolak tanpa mengubah kedua file', function () {
    $key = str_repeat('cd', 32);
    File::put($this->rootEnvironment, "WHATSAPP_SERVICE_SECRET={$key}\n");
    File::put($this->serviceEnvironment, "WHATSAPP_SERVICE_SECRET={$key}\n".whatsappDatabaseLines('sandi-lama'));
    File::put($this->serviceDirectory.'/.env.example', "WHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines());
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('Kunci WhatsApp sudah terisi. Gunakan --force untuk mengganti kunci di kedua file. Setelah diganti, nyalakan ulang aplikasi dan layanan WhatsApp yang sedang berjalan.')
        ->assertExitCode(1);

    expect(File::get($this->rootEnvironment))->toBe($root)
        ->and(File::get($this->serviceEnvironment))->toBe($service);
});

it('D-737: kunci berbeda di kedua file dengan sandi kosong ditolak tanpa mengubah file', function () {
    File::put($this->rootEnvironment, 'WHATSAPP_SERVICE_SECRET='.str_repeat('11', 32)."\n");
    File::put($this->serviceEnvironment, 'WHATSAPP_SERVICE_SECRET='.str_repeat('22', 32)."\n".whatsappDatabaseLines());
    File::put($this->serviceDirectory.'/.env.example', "WHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines());
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('Kunci WhatsApp sudah terisi. Gunakan --force untuk mengganti kunci di kedua file. Setelah diganti, nyalakan ulang aplikasi dan layanan WhatsApp yang sedang berjalan.')
        ->assertExitCode(1);

    expect(File::get($this->rootEnvironment))->toBe($root)
        ->and(File::get($this->serviceEnvironment))->toBe($service);
});

it('D-737: force mengganti kunci tetapi tidak pernah mengganti sandi yang sudah terisi', function (string $password, bool $passwordIsNew) {
    $this->withoutMockingConsoleOutput();
    File::put($this->rootEnvironment, 'WHATSAPP_SERVICE_SECRET='.str_repeat('11', 32)."\n");
    File::put($this->serviceEnvironment, 'WHATSAPP_SERVICE_SECRET='.str_repeat('22', 32)."\n".whatsappDatabaseLines($password));
    File::put($this->serviceDirectory.'/.env.example', "WHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines());

    expect($this->artisan('app:whatsapp-setup', ['--force' => true]))->toBe(0);

    $output = Artisan::output();
    preg_match('/^WHATSAPP_SERVICE_SECRET=([0-9a-f]{64})$/m', File::get($this->serviceEnvironment), $key);
    expect($key)->toHaveCount(2)
        ->and($key[1])->not->toBe(str_repeat('22', 32))
        ->and(File::get($this->rootEnvironment))->toBe("WHATSAPP_SERVICE_SECRET={$key[1]}\n");

    if ($passwordIsNew) {
        expect(File::get($this->serviceEnvironment))->toMatch('/^WHATSAPP_DB_PASSWORD=[0-9a-f]{64}$/m');
        expect($output)->toContain('docker/mysql/whatsapp-database.sh');
    } else {
        expect(File::get($this->serviceEnvironment))->toContain("\nWHATSAPP_DB_PASSWORD={$password}\n");
        expect($output)->not->toContain('docker/mysql/whatsapp-database.sh')
            ->toContain('Kunci bersama berhasil disimpan di .env dan whatsapp-service/.env.');
    }
})->with([
    'sandi terisi' => ['sandi-lama-jangan-diganti', false],
    'sandi kosong' => ['', true],
]);

it('D-737: file layanan lama tanpa baris database mendapat baris dari contoh sesuai akhir barisnya', function (string $ending, bool $trailingEnding) {
    $service = "PORT=3001{$ending}WHATSAPP_SERVICE_SECRET=".($trailingEnding ? $ending : '');
    File::put($this->serviceEnvironment, $service);
    File::put($this->serviceDirectory.'/.env.example', "PORT=3001\nHOST=\nWHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines());

    $this->artisan('app:whatsapp-setup')->assertExitCode(0);

    $e = preg_quote($ending, '/');
    expect(File::get($this->serviceEnvironment))->toMatch(
        "/^PORT=3001{$e}WHATSAPP_SERVICE_SECRET=([0-9a-f]{64}){$e}WHATSAPP_DB_HOST=127\\.0\\.0\\.1{$e}WHATSAPP_DB_PORT=3306{$e}WHATSAPP_DB_DATABASE=toothfairy_whatsapp{$e}WHATSAPP_DB_USERNAME=toothfairy_whatsapp{$e}WHATSAPP_DB_PASSWORD=([0-9a-f]{64}){$e}\$/",
    );
})->with([
    'LF' => ["\n", true],
    'CRLF' => ["\r\n", true],
    'tanpa baris baru di akhir' => ["\n", false],
]);

it('D-737: kunci dan sandi terisi tetapi ada baris database yang kurang hanya menambah baris itu', function () {
    $this->withoutMockingConsoleOutput();
    $key = str_repeat('ef', 32);
    $root = "WHATSAPP_SERVICE_SECRET={$key}\n";
    $service = "PORT=3001\nWHATSAPP_SERVICE_SECRET={$key}\nWHATSAPP_DB_PORT=3307\nWHATSAPP_DB_DATABASE=db_lain\nWHATSAPP_DB_USERNAME=akun_lain\nWHATSAPP_DB_PASSWORD=sandi-lama\n";
    File::put($this->rootEnvironment, $root);
    File::put($this->serviceEnvironment, $service);
    File::put($this->serviceDirectory.'/.env.example', "PORT=3001\nWHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines());

    expect($this->artisan('app:whatsapp-setup'))->toBe(0);

    $output = Artisan::output();
    expect(File::get($this->rootEnvironment))->toBe($root)
        ->and(File::get($this->serviceEnvironment))->toBe($service."WHATSAPP_DB_HOST=127.0.0.1\n")
        ->and($output)->toContain('Kunci bersama tidak diubah.')
        ->not->toContain('docker/mysql/whatsapp-database.sh');
});

it('D-747: file layanan lama mendapat baris alamat laporan dari contoh tanpa mengubah baris lain', function (string $ending) {
    $this->withoutMockingConsoleOutput();
    $key = str_repeat('ef', 32);
    $root = "WHATSAPP_SERVICE_SECRET={$key}\n";
    $service = "PORT=3001{$ending}# catatan{$ending}WHATSAPP_SERVICE_SECRET={$key}{$ending}".whatsappDatabaseLines('sandi-lama', $ending);
    File::put($this->rootEnvironment, $root);
    File::put($this->serviceEnvironment, $service);
    File::put($this->serviceDirectory.'/.env.example', "PORT=3001\nWHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines()."WHATSAPP_CALLBACK_URL=http://127.0.0.1:8000/internal/whatsapp/events\n");

    expect($this->artisan('app:whatsapp-setup'))->toBe(0)
        ->and(File::get($this->rootEnvironment))->toBe($root)
        ->and(File::get($this->serviceEnvironment))->toBe($service."WHATSAPP_CALLBACK_URL=http://127.0.0.1:8000/internal/whatsapp/events{$ending}");
})->with([
    'LF' => "\n",
    'CRLF' => "\r\n",
]);

it('D-747: alamat laporan yang sudah terisi tidak diubah, juga dengan force', function () {
    $this->withoutMockingConsoleOutput();
    $address = 'WHATSAPP_CALLBACK_URL=http://aplikasi.test/internal/whatsapp/events';
    File::put($this->serviceEnvironment, "WHATSAPP_SERVICE_SECRET=\n{$address}\n".whatsappDatabaseLines('sandi-lama'));
    File::put($this->serviceDirectory.'/.env.example', "WHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines()."WHATSAPP_CALLBACK_URL=http://127.0.0.1:8000/internal/whatsapp/events\n");

    expect($this->artisan('app:whatsapp-setup', ['--force' => true]))->toBe(0)
        ->and(substr_count(File::get($this->serviceEnvironment), 'WHATSAPP_CALLBACK_URL='))->toBe(1)
        ->and(File::get($this->serviceEnvironment))->toContain("\n{$address}\n");
});

it('D-737: sandi database tidak muncul di keluaran saat sukses maupun saat gagal menulis', function (bool $writeFails) {
    $this->withoutMockingConsoleOutput();
    File::put($this->serviceDirectory.'/.env.example', "PORT=3001\nWHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines());
    File::put($this->serviceEnvironment, "PORT=3001\nWHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines());
    $root = File::get($this->rootEnvironment);
    $filesystem = new Filesystem;

    if ($writeFails) {
        File::shouldReceive('get')->andReturnUsing(fn (string $path) => $filesystem->get($path));
        File::shouldReceive('exists')->andReturnUsing(fn (string $path) => $filesystem->exists($path));
        File::shouldReceive('replace')->once()->with($this->rootEnvironment, Mockery::type('string'), Mockery::type('int'))
            ->andReturnUsing(fn (string $path, string $content, int $mode) => $filesystem->replace($path, $content, $mode));
        File::shouldReceive('replace')->once()->with($this->serviceEnvironment, Mockery::type('string'), 0600)
            ->andThrow(new RuntimeException('sandi-sensitif-0123456789abcdef'));
        File::shouldReceive('replace')->once()->with($this->rootEnvironment, $root, Mockery::type('int'))
            ->andReturnUsing(fn (string $path, string $content, int $mode) => $filesystem->replace($path, $content, $mode));
    }

    $exitCode = $this->artisan('app:whatsapp-setup');
    $output = Artisan::output();

    expect($exitCode)->toBe($writeFails ? 1 : 0)
        ->and($output)->not->toMatch('/[0-9a-f]{64}/')
        ->not->toContain('sandi-sensitif');

    if ($writeFails) {
        File::swap($filesystem);
    }
})->with([false, true]);

it('D-737: gagal menulis saat hanya sandi yang diisi membiarkan kedua file lama utuh', function () {
    $key = str_repeat('ab', 32);
    File::put($this->rootEnvironment, "WHATSAPP_SERVICE_SECRET={$key}\n");
    File::put($this->serviceEnvironment, "WHATSAPP_SERVICE_SECRET={$key}\n".whatsappDatabaseLines());
    File::put($this->serviceDirectory.'/.env.example', "WHATSAPP_SERVICE_SECRET=\n".whatsappDatabaseLines());
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);
    $filesystem = new Filesystem;
    File::shouldReceive('get')->andReturnUsing(fn (string $path) => $filesystem->get($path));
    File::shouldReceive('exists')->andReturnUsing(fn (string $path) => $filesystem->exists($path));
    File::shouldReceive('replace')->never()->with($this->rootEnvironment, Mockery::any(), Mockery::any());
    File::shouldReceive('replace')->once()->with($this->serviceEnvironment, Mockery::type('string'), 0600)
        ->andThrow(new RuntimeException('sandi-sensitif-abcdef'));

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('Sandi database layanan gagal disimpan. Periksa izin akses whatsapp-service/.env, lalu coba lagi.')
        ->doesntExpectOutputToContain('sandi-sensitif')
        ->assertExitCode(1);

    expect($filesystem->get($this->rootEnvironment))->toBe($root)
        ->and($filesystem->get($this->serviceEnvironment))->toBe($service);
    File::swap($filesystem);
});

it('D-736, D-747: contoh env layanan asli memuat kelima baris database, sandi kosong, dan alamat laporan', function (string $file, array $expected) {
    $example = File::get(base_path($file));

    foreach ($expected as $name => $value) {
        expect(preg_match_all('/^'.$name.'=([^\r\n]*)$/m', $example, $matches))->toBe(1, "{$file}: {$name}")
            ->and($matches[1][0])->toBe($value, "{$file}: {$name}");
    }
})->with([
    'lokal' => ['whatsapp-service/.env.example', [
        'WHATSAPP_DB_HOST' => '127.0.0.1',
        'WHATSAPP_DB_PORT' => '3306',
        'WHATSAPP_DB_DATABASE' => 'toothfairy_whatsapp',
        'WHATSAPP_DB_USERNAME' => 'toothfairy_whatsapp',
        'WHATSAPP_DB_PASSWORD' => '',
        'WHATSAPP_CALLBACK_URL' => 'http://127.0.0.1:8000/internal/whatsapp/events',
    ]],
    'staging' => ['whatsapp-service/.env.staging.example', [
        'WHATSAPP_SERVICE_SECRET' => '',
        'WHATSAPP_DB_HOST' => 'mysql',
        'WHATSAPP_DB_PORT' => '3306',
        'WHATSAPP_DB_DATABASE' => 'toothfairy_whatsapp_staging',
        'WHATSAPP_DB_USERNAME' => 'toothfairy_whatsapp',
        'WHATSAPP_DB_PASSWORD' => '',
        'WHATSAPP_CALLBACK_URL' => 'http://web:8081/internal/whatsapp/events',
    ]],
]);
