<?php

declare(strict_types=1);

namespace IndianOpinion\FeedItemBrief\Tests\Unit;

use IndianOpinion\FeedItemBrief\Admin\Pages;
use IndianOpinion\FeedItemBrief\Exception\ProviderException;
use IndianOpinion\FeedItemBrief\Model\LlmJsonClient;
use IndianOpinion\FeedItemBrief\ProviderUrl;
use IndianOpinion\FeedItemBrief\Tests\Support\TestCase;

final class ProviderUrlTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $dns = [
            'api.example.org' => ['93.184.215.14'],
            'internal.example.org' => ['10.1.2.3'],
            'mixed.example.org' => ['93.184.215.14', '192.168.1.5'],
            'v6local.example.org' => ['fd00::5'],
        ];
        ProviderUrl::setResolver(static fn (string $host): array => $dns[$host] ?? []);
    }

    protected function tearDown(): void
    {
        ProviderUrl::setResolver(null);
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    public static function urls(): array
    {
        return [
            'public host' => ['https://api.example.org/v1', null],
            'public address' => ['https://93.184.215.14/v1', null],
            'unresolved host' => ['https://nowhere.example.net/v1', null],
            'loopback' => ['https://127.0.0.1:8956/feed-item-brief', 'local_address'],
            'other loopback' => ['https://127.0.0.2:8956/x', 'local_address'],
            'localhost' => ['https://localhost:8080/v1', 'local_address'],
            'private 10/8' => ['https://10.0.0.5/v1', 'local_address'],
            'private 172.16/12' => ['https://172.20.0.1/v1', 'local_address'],
            'private 192.168/16' => ['https://192.168.0.10/v1', 'local_address'],
            'link-local metadata' => ['https://169.254.169.254/latest', 'local_address'],
            'shared 100.64/10' => ['https://100.64.0.1/v1', 'local_address'],
            'unspecified' => ['https://0.0.0.0/v1', 'local_address'],
            'IPv6 loopback' => ['https://[::1]/v1', 'local_address'],
            'IPv6 unique local' => ['https://[fd12::1]/v1', 'local_address'],
            'IPv6 link-local' => ['https://[fe80::1]/v1', 'local_address'],
            'IPv4-mapped loopback' => ['https://[::ffff:127.0.0.1]/v1', 'local_address'],
            'name resolving to private' => ['https://internal.example.org/v1', 'local_address'],
            'name with one private address' => ['https://mixed.example.org/v1', 'local_address'],
            'name resolving to IPv6 private' => ['https://v6local.example.org/v1', 'local_address'],
            'plain http to LAN' => ['http://10.0.0.5:8956/fib', 'plain_http'],
            'plain http to a public host' => ['http://api.example.org/v1', 'plain_http'],
            'not a URL' => ['ftp://api.example.org/', 'invalid'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('urls')]
    public function testPrivateAndLoopbackAddressesAreRefusedByDefault(string $url, ?string $problem): void
    {
        self::assertSame($problem, ProviderUrl::problem($url));
    }

    public function testTheOptInAllowsLocalProvidersButPlainHttpOnlyForLocalhost(): void
    {
        add_filter('feed_item_brief_allow_local_provider', static fn (): bool => true);

        self::assertNull(ProviderUrl::problem('https://10.0.0.5/v1'));
        self::assertNull(ProviderUrl::problem('http://localhost:11434/v1'));
        self::assertNull(ProviderUrl::problem('http://127.0.0.1:11434/v1'));
        self::assertSame('plain_http', ProviderUrl::problem('http://10.0.0.5:8956/fib'), 'the API key does not travel in clear text over the network');
    }

    public function testSettingsRefuseALocalBaseUrl(): void
    {
        self::assertSame('', Pages::sanitizeSettings(['base_url' => 'https://127.0.0.1:8956/feed-item-brief'])['base_url']);
        self::assertSame('', Pages::sanitizeSettings(['base_url' => 'http://10.0.0.5:8956/fib'])['base_url']);
        self::assertSame('https://api.example.org/v1', Pages::sanitizeSettings(['base_url' => 'https://api.example.org/v1'])['base_url']);
    }

    public function testTheCallIsRefusedBeforeAnyRequestWhenTheStoredUrlIsLocal(): void
    {
        $client = new LlmJsonClient('generic', 'key', 'model', 'https://127.0.0.1:8956/feed-item-brief');
        try {
            $client->complete([['role' => 'user', 'content' => 'x']], ['type' => 'object'], 30);
            self::fail('a loopback endpoint must be refused');
        } catch (ProviderException $e) {
            self::assertSame(ProviderException::CONFIG, $e->kind());
            self::assertStringContainsString('local_address', $e->getMessage());
        }
        self::assertSame([], \WpStub::$httpCalls);
    }
}
