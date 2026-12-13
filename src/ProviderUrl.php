<?php

declare(strict_types=1);

namespace IndianOpinion\FeedItemBrief;

/**
 * Guard for the "Other chat completions endpoint" base URL. The plugin
 * sends the API key and article text to that address from the server, so
 * by default it must be a public host: loopback, private, link-local,
 * shared (carrier-grade NAT) and reserved addresses are refused, both as
 * a literal address and as what a host name resolves to. A site that runs
 * its own model server on the local network opts in with the constant
 * FEED_ITEM_BRIEF_ALLOW_LOCAL_PROVIDER or the filter
 * feed_item_brief_allow_local_provider; both are server-level, so a site
 * administrator on a network cannot turn the guard off from the settings.
 */
final class ProviderUrl
{
    /** @var (\Closure(string): list<string>)|null for tests */
    private static ?\Closure $resolver = null;

    public static function allowLocal(): bool
    {
        $default = defined('FEED_ITEM_BRIEF_ALLOW_LOCAL_PROVIDER') && constant('FEED_ITEM_BRIEF_ALLOW_LOCAL_PROVIDER') === true;

        return apply_filters('feed_item_brief_allow_local_provider', $default) === true;
    }

    /**
     * Why the URL may not be used, or null when it may. Reasons: "invalid",
     * "plain_http" (only allowed for localhost, and only with the opt-in)
     * and "local_address".
     */
    public static function problem(string $url, ?bool $allowLocal = null): ?string
    {
        $allowLocal ??= self::allowLocal();
        if (!Url::isValid($url)) {
            return 'invalid';
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = trim(Url::host($url), '[]');
        if ($scheme === 'http' && !($allowLocal && in_array($host, ['localhost', '127.0.0.1', '::1'], true))) {
            return 'plain_http';
        }
        if ($allowLocal) {
            return null;
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return 'local_address';
        }
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolve($host);
        foreach ($addresses as $address) {
            if (!self::isPublicAddress($address)) {
                return 'local_address';
            }
        }

        return null;
    }

    /**
     * True for a routable public IPv4 or IPv6 address.
     */
    public static function isPublicAddress(string $ip): bool
    {
        $packed = inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 16) {
            if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
                $v4 = inet_ntop(substr($packed, 12));

                return is_string($v4) && self::isPublicAddress($v4);
            }
            $first = ord($packed[0]);
            $second = ord($packed[1]);
            if (($first & 0xfe) === 0xfc || ($first === 0xfe && ($second & 0xc0) === 0x80) || $first === 0xff) {
                return false;
            }
        } else {
            $first = ord($packed[0]);
            $second = ord($packed[1]);
            if ($first === 100 && ($second & 0xc0) === 64) {
                return false;
            }
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * The addresses a host name resolves to (IPv4 and IPv6). Empty when it
     * does not resolve: the request then fails on its own.
     *
     * @return list<string>
     */
    public static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }
        $out = [];
        $v4 = gethostbynamel($host);
        foreach (is_array($v4) ? $v4 : [] as $ip) {
            $out[] = (string) $ip;
        }
        if (function_exists('dns_get_record')) {
            set_error_handler(static fn (): bool => true);
            try {
                $v6 = dns_get_record($host, DNS_AAAA);
            } finally {
                restore_error_handler();
            }
            foreach (is_array($v6) ? $v6 : [] as $record) {
                if (is_string($record['ipv6'] ?? null)) {
                    $out[] = $record['ipv6'];
                }
            }
        }

        return $out;
    }

    /**
     * Replace the resolver, for tests. Null restores the system resolver.
     *
     * @param (\Closure(string): list<string>)|null $resolver
     */
    public static function setResolver(?\Closure $resolver): void
    {
        self::$resolver = $resolver;
    }
}
