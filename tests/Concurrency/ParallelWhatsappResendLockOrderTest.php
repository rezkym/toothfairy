<?php

use App\Models\AppointmentWhatsappMessage;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;
use Tests\Support\ResendDelay;

it('menyelesaikan Kirim ulang dan aksi antrean serentak', function (string $action, string $first) {
    $this->travelTo(Carbon::parse('2036-11-10 02:10 UTC'));
    expect(app()->environment())->toBe('testing')->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $s = WhatsappScenario::make();
    $s->session->update(['ends_at' => '2036-11-10 05:00:00']);
    $actor = User::factory()->withCurrentConsent()->adminOf($s->branch)->create();
    if ($action === 'call') {
        $s->appointment->update(['status' => 'waiting']);
    }
    $history = ResendDelay::save($s, $actor);
    $link = ResendDelay::failed($s, $history, in_array($action, ['check', 'send'], true) ? 'approved' : 'session_delayed');
    $dir = sys_get_temp_dir().'/resend-'.bin2hex(random_bytes(8));
    mkdir($dir);
    $children = [];
    try {
        foreach (['resend', $action] as $side => $operation) {
            $children[] = Process::path(base_path())->env(['APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'database', 'SESSION_DRIVER' => 'array'])->timeout(90)->start([PHP_BINARY, 'tests/Support/attempt-resend-lock.php', $dir, (string) $side, $operation, $first, (string) $actor->id, (string) $link->id, (string) $history]);
        }
        $results = array_map(fn ($child) => $child->wait(), $children);
        foreach ($results as $side => $result) {
            expect($result->exitCode())->toBe(0, $result->errorOutput().$result->output());
            expect($result->errorOutput())->not->toMatch('/1213|deadlock/i');
            expect(is_file("$dir/lock$side"))->toBeTrue();
        }
        $out = $results[0]->output();
        $links = AppointmentWhatsappMessage::where('type', $link->type)->where('id', '>', $link->id)->get();
        expect($links)->toHaveCount($out === 'success' ? 1 : 0);
        if ($action === 'change') {
            expect($s->session->fresh()->delay_minutes)->toBe(60);
            expect($out)->toBe($first === '0' ? 'success' : 'delay_changed');
            if ($first === '0') {
                expect($links->sole()->delay_minutes)->toBe(40);
            }
        } elseif ($action === 'send') {
            expect($out)->toBe('success');
            expect(AppointmentWhatsappMessage::where('type', 'session_delayed')->count())->toBeGreaterThan(0);
        } else {
            expect($s->appointment->fresh()->status->value)->toBe($action === 'check' ? 'waiting' : 'in_service');
            expect($out)->toBeIn(['success', 'appointment_changed']);
            if ($first === '1') {
                expect($out)->toBe('appointment_changed');
            }
        }
    } finally {
        foreach ($children as $child) {
            if ($child->running()) {
                $child->stop();
            }
        }
        foreach (glob("$dir/*") as $file) {
            unlink($file);
        }
        rmdir($dir);
    }
})->with([['check', 'both'], ['send', 'both'], ['change', '0'], ['change', '1'], ['call', '1']]);
