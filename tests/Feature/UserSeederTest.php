<?php

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates the development account in a local environment', function (string $environment) {
    $this->app['env'] = $environment;

    (new UserSeeder)->run();

    expect(User::count())->toBe(1);
})->with(['local', 'testing']);

it('creates no account on a server', function (string $environment) {
    $this->app['env'] = $environment;

    (new UserSeeder)->run();

    expect(User::count())->toBe(0);
})->with(['staging', 'production']);
