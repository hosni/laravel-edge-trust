<?php

declare(strict_types=1);

use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\IpFamily;
use Hosni\EdgeTrust\Enums\ProxySource;
use Hosni\EdgeTrust\Services\IpRangeValidator;

beforeEach(function () {
    $this->validator = new IpRangeValidator([
        'reject_non_global' => true,
    ]);
});

it('normalizes host IPs to CIDR', function () {
    expect($this->validator->normalize('1.2.3.4'))->toBe('1.2.3.4/32')
        ->and($this->validator->normalize('2001:db8::1'))->toEndWith('/128');
});

it('validates cidr syntax', function () {
    expect($this->validator->isValidCidr('173.245.48.0/20'))->toBeTrue()
        ->and($this->validator->isValidCidr('2400:cb00::/32'))->toBeTrue()
        ->and($this->validator->isValidCidr('999.0.0.0/8'))->toBeFalse()
        ->and($this->validator->isValidCidr('1.2.3.4/33'))->toBeFalse()
        ->and($this->validator->isValidCidr(''))->toBeFalse();
});

it('detects ip family', function () {
    expect($this->validator->family('1.2.3.0/24'))->toBe(IpFamily::V4)
        ->and($this->validator->family('2001:db8::/32'))->toBe(IpFamily::V6)
        ->and($this->validator->family('nope'))->toBeNull();
});

it('rejects non-global ranges by default', function () {
    expect($this->validator->isGlobal('10.0.0.0/8'))->toBeFalse()
        ->and($this->validator->isGlobal('127.0.0.1/32'))->toBeFalse()
        ->and($this->validator->isGlobal('173.245.48.0/20'))->toBeTrue();
});

it('validates a list and reports malformed entries', function () {
    $result = $this->validator->validateList([
        '173.245.48.0/20',
        'not-an-ip',
        '10.0.0.0/8',
        '173.245.48.0/20',
        '2400:cb00::/32',
    ]);

    expect($result->passed)->toBeFalse()
        ->and($result->validIpv4)->toBe(['173.245.48.0/20'])
        ->and($result->validIpv6)->toBe(['2400:cb00::/32'])
        ->and($result->errors)->not->toBeEmpty()
        ->and($result->warnings)->not->toBeEmpty();
});

it('enforces minimum prefix counts', function () {
    $set = new ProxyRangeSet(
        provider: 'test',
        displayName: 'Test',
        ipv4: ['173.245.48.0/20'],
        ipv6: [],
        source: ProxySource::Bundled,
    );

    $result = $this->validator->validate($set, ['min_prefixes' => 5]);

    expect($result->passed)->toBeFalse();
});

it('measures change thresholds', function () {
    $previous = new ProxyRangeSet('p', 'P', ['1.1.1.0/24', '1.1.2.0/24'], [], ProxySource::Bundled);
    $next = new ProxyRangeSet('p', 'P', ['1.1.1.0/24'], [], ProxySource::Bundled);

    $change = $this->validator->changeWithinThreshold($previous, $next, 40.0);

    expect($change['within_threshold'])->toBeFalse()
        ->and($change['change_percent'])->toBe(50.0);
});
