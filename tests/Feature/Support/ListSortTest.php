<?php

use App\Http\Requests\SearchListRequest;
use App\Models\Doctor;
use App\Models\User;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;

// Sumber: D-265 (urut kolom di server: whitelist kolom per halaman, kolom di luar whitelist ditolak oleh validasi,
// urutan bawaan tetap menjadi kunci terakhir, tanpa N+1), D-255 (urutan deterministik), jawaban orchestrator Q1
// (tanpa trait: `ListSort::rules()`; whitelist dipakai bersama FormRequest dan controller), 05-code-style-laravel.md §3.9.

/** Contoh pola pemakaian untuk halaman: FormRequest memegang whitelist, controller memanggil `apply()`. */
class ListSortProbeRequest extends SearchListRequest
{
    public function listSort(): ListSort
    {
        return new ListSort(
            columns: ['name' => 'display_name'],
            defaultOrder: fn (Builder $query) => $query->orderBy('id'),
        );
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->listSort()->rules()];
    }
}

function doctorListSort(string $sortKey = 'sort', string $directionKey = 'direction'): ListSort
{
    return new ListSort(
        columns: [
            'name' => 'display_name',
            'account' => fn (Builder $query, string $direction) => $query->orderBy(
                User::query()->select('name')->whereColumn('users.id', 'doctors.user_id'),
                $direction,
            ),
        ],
        defaultOrder: fn (Builder $query) => $query->orderByDesc('id'),
        sortKey: $sortKey,
        directionKey: $directionKey,
    );
}

/**
 * @param  array<string, string>  $validated
 * @return list<string>
 */
function sortedDoctorNames(array $validated, ?ListSort $listSort = null): array
{
    $query = Doctor::query();
    ($listSort ?? doctorListSort())->apply($query, $validated);

    return $query->pluck('display_name')->all();
}

beforeEach(function () {
    Doctor::factory()->for(User::factory()->state(['name' => 'Zara Akun']))->create(['display_name' => 'drg. Bima']);
    Doctor::factory()->for(User::factory()->state(['name' => 'Anton Akun']))->create(['display_name' => 'drg. Citra']);
    Doctor::factory()->for(User::factory()->state(['name' => 'Mira Akun']))->create(['display_name' => 'drg. Ayu']);
});

it('D-265: kunci query bawaan satu sumber, sort dan direction', function () {
    expect(ListSort::DEFAULT_SORT_KEY)->toBe('sort')
        ->and(ListSort::DEFAULT_DIRECTION_KEY)->toBe('direction');
});

it('D-265: keys() = id kolom whitelist yang sama dengan id kolom di frontend', function () {
    expect(doctorListSort()->keys())->toBe(['name', 'account']);
});

describe('aturan validasi rules()', function () {
    it('D-265: kolom di luar whitelist ditolak, bukan diabaikan diam-diam', function () {
        $validator = Validator::make(['sort' => 'password'], doctorListSort()->rules());

        expect($validator->fails())->toBeTrue()
            ->and($validator->errors()->keys())->toBe(['sort']);
    });

    it('D-265: arah selain asc/desc ditolak', function () {
        $validator = Validator::make(['sort' => 'name', 'direction' => 'sideways'], doctorListSort()->rules());

        expect($validator->fails())->toBeTrue()
            ->and($validator->errors()->keys())->toBe(['direction']);
    });

    it('D-265: kolom whitelist dengan asc atau desc lolos; kosong/tanpa sort juga lolos (urutan bawaan)', function (array $input) {
        expect(Validator::make($input, doctorListSort()->rules())->passes())->toBeTrue();
    })->with([
        'asc' => [['sort' => 'name', 'direction' => 'asc']],
        'desc' => [['sort' => 'account', 'direction' => 'desc']],
        'tanpa arah' => [['sort' => 'name']],
        'kosong' => [['sort' => null, 'direction' => null]],
        'tanpa apa pun' => [[]],
    ]);

    it('D-265: daftar dengan nama kunci sendiri memvalidasi kunci itu saja', function () {
        $listSort = doctorListSort('invites_sort', 'invites_direction');

        expect(Validator::make(['invites_sort' => 'bogus'], $listSort->rules())->errors()->keys())->toBe(['invites_sort'])
            ->and(Validator::make(['sort' => 'bogus'], $listSort->rules())->passes())->toBeTrue()
            ->and(Validator::make(['invites_sort' => 'name', 'invites_direction' => 'desc'], $listSort->rules())->passes())->toBeTrue();
    });
});

describe('lewat FormRequest dan route (pola halaman)', function () {
    beforeEach(function () {
        Route::get('/_probe/list-sort', function (ListSortProbeRequest $request) {
            $query = Doctor::query();
            $request->listSort()->apply($query, $request->validated());

            return $query->pluck('display_name');
        });
    });

    it('D-265: kolom asing → 422 dengan galat pada sort', function () {
        $this->getJson('/_probe/list-sort?sort=password&direction=asc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sort');
    });

    it('D-265: arah tidak valid → 422 dengan galat pada direction', function () {
        $this->getJson('/_probe/list-sort?sort=name&direction=up')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('direction');
    });

    it('D-265: sort valid mengurutkan hasil; tanpa sort = urutan bawaan', function () {
        $this->getJson('/_probe/list-sort?sort=name&direction=desc')
            ->assertOk()
            ->assertExactJson(['drg. Citra', 'drg. Bima', 'drg. Ayu']);

        $this->getJson('/_probe/list-sort')
            ->assertOk()
            ->assertExactJson(['drg. Bima', 'drg. Citra', 'drg. Ayu']);
    });
});

describe('apply()', function () {
    it('D-265: tanpa sort hasilnya persis urutan bawaan (perilaku halaman sekarang tidak berubah)', function () {
        expect(sortedDoctorNames([]))->toBe(['drg. Ayu', 'drg. Citra', 'drg. Bima'])
            ->and(sortedDoctorNames(['sort' => null, 'direction' => null]))->toBe(['drg. Ayu', 'drg. Citra', 'drg. Bima']);
    });

    it('D-265: kolom model sendiri, asc dan desc', function () {
        expect(sortedDoctorNames(['sort' => 'name', 'direction' => 'asc']))->toBe(['drg. Ayu', 'drg. Bima', 'drg. Citra'])
            ->and(sortedDoctorNames(['sort' => 'name', 'direction' => 'desc']))->toBe(['drg. Citra', 'drg. Bima', 'drg. Ayu']);
    });

    it('D-265: sort tanpa direction = asc; direction tanpa sort diabaikan', function () {
        expect(sortedDoctorNames(['sort' => 'name']))->toBe(['drg. Ayu', 'drg. Bima', 'drg. Citra'])
            ->and(sortedDoctorNames(['direction' => 'desc']))->toBe(['drg. Ayu', 'drg. Citra', 'drg. Bima']);
    });

    it('D-265: kolom relasi lewat closure (subquery) mengurutkan menurut kolom relasi', function () {
        expect(sortedDoctorNames(['sort' => 'account', 'direction' => 'asc']))->toBe(['drg. Citra', 'drg. Ayu', 'drg. Bima'])
            ->and(sortedDoctorNames(['sort' => 'account', 'direction' => 'desc']))->toBe(['drg. Bima', 'drg. Ayu', 'drg. Citra']);
    });

    it('D-265, D-255: urutan bawaan menjadi kunci terakhir sehingga nilai kembar tidak membuat paginasi goyah', function () {
        Doctor::factory()->for(User::factory()->state(['name' => 'Akun Kembar']))->create(['display_name' => 'drg. Bima']);
        $twinIds = function (string $direction): array {
            $query = Doctor::query()->where('display_name', 'drg. Bima');
            doctorListSort()->apply($query, ['sort' => 'name', 'direction' => $direction]);

            return $query->pluck('id')->all();
        };

        // Bawaan = id menurun, tetap berlaku sebagai kunci kedua baik asc maupun desc.
        expect($twinIds('asc'))->toBe(collect($twinIds('asc'))->sortDesc()->values()->all())
            ->and($twinIds('desc'))->toBe(collect($twinIds('desc'))->sortDesc()->values()->all());
    });

    it('D-265: kunci sort yang tidak ada di whitelist (lolos validasi karena bug) dilempar, bukan diabaikan', function () {
        expect(fn () => sortedDoctorNames(['sort' => 'password']))->toThrow(InvalidArgumentException::class);
    });

    it('D-265: nama kunci sendiri dibaca dari array tervalidasi', function () {
        $listSort = doctorListSort('invites_sort', 'invites_direction');

        expect(sortedDoctorNames(['invites_sort' => 'name', 'invites_direction' => 'desc'], $listSort))->toBe(['drg. Citra', 'drg. Bima', 'drg. Ayu'])
            ->and(sortedDoctorNames(['sort' => 'name', 'direction' => 'desc'], $listSort))->toBe(['drg. Ayu', 'drg. Citra', 'drg. Bima']);
    });

    it('D-265, D-255: urut kolom relasi tetap satu query (tanpa N+1, tanpa memuat relasi)', function () {
        DB::enableQueryLog();
        sortedDoctorNames(['sort' => 'account', 'direction' => 'asc']);

        expect(DB::getQueryLog())->toHaveCount(1);
    });
});
