<?php

declare(strict_types=1);

use Hosni\EdgeTrust\Providers\ArvanCloudProvider;
use Hosni\EdgeTrust\Providers\AwsCloudFrontProvider;
use Hosni\EdgeTrust\Providers\BunnyProvider;
use Hosni\EdgeTrust\Providers\CloudflareProvider;
use Hosni\EdgeTrust\Providers\FastlyProvider;
use Hosni\EdgeTrust\Providers\GoogleCloudProvider;
use Hosni\EdgeTrust\Services\IpRangeValidator;
use Illuminate\Support\Facades\Http;

function providerValidator(): IpRangeValidator
{
    return new IpRangeValidator(['reject_non_global' => true]);
}

it('parses cloudflare plain text responses', function () {
    Http::fake([
        'www.cloudflare.com/ips-v4' => Http::response(file_get_contents(__DIR__ . '/../Fixtures/cloudflare-v4.txt'), 200),
        'www.cloudflare.com/ips-v6' => Http::response(file_get_contents(__DIR__ . '/../Fixtures/cloudflare-v6.txt'), 200),
    ]);

    $set = (new CloudflareProvider(providerValidator()))->fetch();

    expect($set->provider)->toBe('cloudflare')
        ->and($set->ipv4Count())->toBe(2)
        ->and($set->ipv6Count())->toBe(2)
        ->and($set->all())->toContain('173.245.48.0/20');
});

it('parses fastly json', function () {
    Http::fake([
        'api.fastly.com/public-ip-list' => Http::response(file_get_contents(__DIR__ . '/../Fixtures/fastly.json'), 200),
    ]);

    $set = (new FastlyProvider(providerValidator()))->fetch();

    expect($set->displayName)->toBe('Fastly')
        ->and($set->ipv4)->toContain('23.235.32.0/20')
        ->and($set->ipv6)->toContain('2a04:4e40::/32');
});

it('filters aws cloudfront prefixes only', function () {
    $payload = [
        'syncToken' => '1',
        'prefixes' => [
            ['ip_prefix' => '1.2.3.0/24', 'service' => 'CLOUDFRONT'],
            ['ip_prefix' => '9.9.9.0/24', 'service' => 'EC2'],
        ],
        'ipv6_prefixes' => [
            ['ipv6_prefix' => '2600:9000::/28', 'service' => 'CLOUDFRONT'],
        ],
    ];

    Http::fake([
        'ip-ranges.amazonaws.com/ip-ranges.json' => Http::response($payload, 200),
    ]);

    $set = (new AwsCloudFrontProvider(providerValidator()))->fetch();

    expect($set->ipv4)->toBe(['1.2.3.0/24'])
        ->and($set->ipv6)->toHaveCount(1)
        ->and($set->ipv4)->not->toContain('9.9.9.0/24');
});

it('converts bunny hosts to cidr', function () {
    Http::fake([
        'bunnycdn.com/api/system/edgeserverlist' => Http::response(['1.2.3.4', '5.6.7.8'], 200),
        'bunnycdn.com/api/system/edgeserverlist/ipv6' => Http::response(['2001:4860:4860::8888'], 200),
    ]);

    $set = (new BunnyProvider(providerValidator()))->fetch();

    expect($set->ipv4)->toContain('1.2.3.4/32')
        ->and($set->ipv6[0])->toEndWith('/128');
});

it('parses google goog.json prefixes', function () {
    $payload = [
        'syncToken' => 'x',
        'prefixes' => [
            ['ipv4Prefix' => '8.8.8.0/24'],
            ['ipv6Prefix' => '2001:4860::/32'],
        ],
    ];

    Http::fake([
        'www.gstatic.com/ipranges/goog.json' => Http::response($payload, 200),
    ]);

    $set = (new GoogleCloudProvider(providerValidator()))->fetch();

    expect($set->metadata['limitation'])->toBeString()
        ->and($set->ipv4)->toContain('8.8.8.0/24');
});

it('parses arvancloud text and rejects malformed and non-global', function () {
    Http::fake([
        'www.arvancloud.ir/fa/ips.txt' => Http::response(file_get_contents(__DIR__ . '/../Fixtures/arvancloud.txt'), 200),
    ]);

    $set = (new ArvanCloudProvider(providerValidator()))->fetch();

    expect($set->displayName)->toBe('ArvanCloud')
        ->and($set->ipv4)->toContain('185.143.232.0/22')
        ->and($set->ipv4)->not->toContain('10.0.0.0/8')
        ->and($set->ipv4)->not->toContain('not-an-ip');
});
