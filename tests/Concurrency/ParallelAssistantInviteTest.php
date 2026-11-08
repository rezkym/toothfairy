<?php

use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Spatie\Activitylog\Models\Activity;

it('TC-12, D-23, D-83: penerimaan paralel hanya memakai satu kode atau satu assignment sekali', function (bool $sameCode) {
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $owner = User::factory()->doctor()->create();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->create();
    $assistant->assignRole('assistant');
    $secondAssistant = $assistant;
    if ($sameCode) {
        $secondAssistant = User::factory()->create();
        $secondAssistant->assignRole('assistant');
    }
    $codes = ['ABCDEFG2', $sameCode ? 'ABCDEFG2' : 'BCDEFGH2'];
    foreach (array_unique($codes) as $code) {
        DoctorAssistantInvite::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'code_hash' => hash('sha256', $code)]);
    }
    $results = Process::pool(function (Pool $pool) use ($codes, $assistant, $secondAssistant): void {
        foreach ([$assistant, $secondAssistant] as $index => $receiver) {
            $pool->path(base_path())->env([
                'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
            ])->input($codes[$index])->command([PHP_BINARY, base_path('tests/Support/accept-assistant-invite.php'), (string) $receiver->id]);
        }
    })->start()->wait();
    $outcomes = [];
    foreach ($results as $result) {
        expect($result->exitCode())->toBe(0, $result->errorOutput());
        $output = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
        expect($output['database'])->toBe('toothfairy_poli_gigi_testing');
        $outcomes[] = $output['accepted'];
    }
    expect($outcomes)->toEqualCanonicalizing([true, false]);
    expect(DoctorAssistantAssignment::query()->count())->toBe(1)
        ->and(DoctorAssistantInvite::query()->where('status', InviteStatus::Accepted)->count())->toBe(1)
        ->and(DoctorAssistantInvite::query()->sum('used_count'))->toBe('1')
        ->and(Activity::query()->where('description', 'accept_assistant_invite')->count())->toBe(1);
    $this->assertDatabaseHas('doctor_assistant_assignments', ['status' => 'pending_configuration', 'configured_at' => null]);
})->with(['dua asisten satu kode' => true, 'satu asisten dua kode' => false]);
