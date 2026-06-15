<?php

declare(strict_types=1);

it('runs edge-trust:status successfully', function () {
    $this->artisan('edge-trust:status')
        ->assertSuccessful();
});

it('runs edge-trust:providers successfully', function () {
    $this->artisan('edge-trust:providers')
        ->assertSuccessful();
});

it('runs edge-trust:list and includes cloudflare ranges', function () {
    $this->artisan('edge-trust:list')
        ->assertSuccessful()
        ->expectsOutputToContain('173.245.48.0/20');
});

it('runs edge-trust:validate successfully', function () {
    $this->artisan('edge-trust:validate', ['--provider' => 'cloudflare'])
        ->assertSuccessful();
});

it('runs edge-trust:clear with force', function () {
    $this->artisan('edge-trust:clear', ['--force' => true])
        ->assertSuccessful();
});

it('lists provider-specific ranges as json', function () {
    $this->artisan('edge-trust:list', ['--provider' => 'cloudflare', '--json' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('"provider": "cloudflare"');
});
