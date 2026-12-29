<?php

namespace Tests\Units;

use Illuminate\Support\Benchmark;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Models\Admin;
use Tests\Models\Customer;
use Tests\Models\User;

/**
 * Insert usernames directly, without generating them.
 */
function insertUsernames(array $usernames): void
{
    collect($usernames)
        ->map(fn (string $username) => [
            'name' => 'Existing',
            'username' => $username,
            'email' => "{$username}@example.com",
        ])
        ->chunk(500)
        ->each(fn (Collection $chunk) => DB::table('users')->insert($chunk->values()->all()));
}

function generateUsername(string $name = 'Luis Andrés Arce Cárdenas'): string
{
    return User::factory()->make(['name' => $name])->getUsername();
}

it('save the generated username', function () {
    $user = User::factory()
        ->create([
            'name' => 'Luis Andrés Arce Cárdenas',
        ]);

    expect($user->username)
        ->toBe('larcec');
});

it('adds a suffix to the username if a duplicate exists', function ($existing, $expected) {
    if (is_array($existing)) {
        $existing = array_map(fn ($username) => ['username' => $username], $existing);
    } else {
        $existing = [['username' => $existing]];
    }

    User::factory()->createManyQuietly($existing);

    $user = User::factory()
        ->create([
            'name' => 'Luis Andrés Arce Cárdenas',
        ]);

    expect($user->username)
        ->toBe($expected);
})->with([
    'no matches' => ['larcecos', 'larcec'],
    'with duplicate' => ['larcec', 'larcec1'],
    'with duplicate with suffix' => ['larcec18', 'larcec19'],
    'with similarities' => [
        [
            'larcecos',
            'larcec985',
            'larcec45',
            'larcec1445',
            'larcec2045',
            'larcecaz',
            'larceca75',
            'larcecaz85',
        ],
        'larcec2046',
    ],
]);

it('stores the generated username by first and last name separately by transforming it uppercase', function () {
    $customer = Customer::factory()
        ->create([
            'first_name' => 'Luis Andrés',
            'last_name' => 'Arce Cárdenas',
        ]);

    expect($customer->username)
        ->toBe('LARCEC');
});

it('compares the suffixes as numbers and not as text', function () {
    insertUsernames(['larcec', 'larcec9', 'larcec10', 'larcec007']);

    expect(generateUsername())->toBe('larcec11');
});

it('ignores usernames that continue with something other than a number', function () {
    insertUsernames(['larcec5abc', 'larcec-7', 'larcec.8', 'larcec_9', 'larceca10', 'larce11']);

    expect(generateUsername())->toBe('larcec');
});

it('does not treat the username as a pattern', function () {
    insertUsernames(['lxarce', 'lxarce5', 'larce']);

    $user = new class extends User
    {
        protected $table = 'users';

        protected function transformUsername(string $username): string
        {
            return 'l_arce';
        }
    };

    expect($user->forceFill(['name' => 'Luis Arce'])->getUsername())->toBe('l_arce');
});

it('generates a free username when a suffix is too long to be incremented', function () {
    insertUsernames(['larcec', 'larcec1', 'larcec99999999999999999999']);

    expect(generateUsername())->toBe('larcec2');
});

it('considers the soft deleted records', function () {
    User::factory()->create(['name' => 'Luis Andrés Arce Cárdenas'])->delete();

    expect(generateUsername())->toBe('larcec1');
});

it('considers the soft deleted records when the trait is inherited', function () {
    User::factory()->create(['name' => 'Luis Andrés Arce Cárdenas'])->delete();

    expect((new Admin)->forceFill(['name' => 'Luis Andrés Arce Cárdenas'])->getUsername())
        ->toBe('larcec1');
});

it('generates consecutive usernames around the limit of similar usernames', function (int $total) {
    insertUsernames(['larcec', ...array_map(fn (int $suffix) => "larcec{$suffix}", range(1, $total))]);

    expect(generateUsername())->toBe('larcec'.($total + 1));
})->with([998, 999, 1000, 1001, 1024, 2500]);

it('generates a free username when there are too many similar usernames with gaps', function () {
    $suffixes = array_diff(range(1, 3000), [700, 1500, 2047], range(2100, 2200));

    insertUsernames(['larcec', ...array_map(fn (int $suffix) => "larcec{$suffix}", $suffixes)]);

    $username = generateUsername();

    expect($username)->toMatch('/^larcec[1-9][0-9]*$/')
        ->and(DB::table('users')->where('username', $username)->exists())->toBeFalse();
});

it('uses a single query and reads a limited number of usernames', function () {
    insertUsernames(array_map(fn (int $suffix) => "larcec{$suffix}", range(1, 500)));

    DB::enableQueryLog();

    expect(generateUsername())->toBe('larcec501')
        ->and(DB::getQueryLog())->toHaveCount(1);
});

it('keeps the number of queries low with many similar usernames', function () {
    insertUsernames(['larcec', ...array_map(fn (int $suffix) => "larcec{$suffix}", range(1, 5_000))]);

    DB::enableQueryLog();

    expect(generateUsername())->toBe('larcec5001')
        ->and(count(DB::getQueryLog()))->toBeLessThanOrEqual(5);
});

it('performs a performance test on the query of similar users', function () {
    ini_set('memory_limit', '-1');

    $users = User::factory()->count(100_000)->make();

    $users
        ->chunk(500)
        ->each(function (Collection $chunk) {
            $records = $chunk
                ->map(fn (User $user) => $user->toArray())
                ->toArray();

            DB::table('users')->insert($records);
        });

    $user = User::factory()->make(['name' => 'Luis Andrés Arce Cárdenas']);

    Benchmark::dd(fn () => $user->getUsername(), 10);
})->skip();
