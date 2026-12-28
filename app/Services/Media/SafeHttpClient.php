<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Exceptions\ProviderException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Fetches URLs suggested by a model or a user. Each hop must resolve only to
 * public addresses, and the connection is pinned to the address that was checked,
 * so neither redirects nor DNS rebinding can reach internal services.
 */
class SafeHttpClient
{
    private const MAX_BYTES = 2_000_000;

    public function get(string $url): Response
    {
        for ($hop = 0; $hop < 4; $hop++) {
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = (string) ($parts['host'] ?? '');
            $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
            if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || ! in_array($port, [80, 443], true)) {
                throw new ProviderException('That address is not allowed.', 'blocked_url');
            }
            $ip = $this->publicAddress($host);

            $response = Http::withUserAgent('Mozilla/5.0 (compatible; SourceCheck/1.0)')->connectTimeout(5)->timeout(15)->withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"], CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS],
                'progress' => function (int $total, int $now): void {
                    if ($now > self::MAX_BYTES) {
                        throw new ProviderException('The page is too large.', 'too_large');
                    }
                },
            ])->get($url);

            if (! $response->redirect()) {
                return $response;
            }
            $location = $response->header('Location');
            $url = str_starts_with($location, '/') && ! str_starts_with($location, '//') ? "{$scheme}://{$host}{$location}" : $location;
        }

        throw new ProviderException('Too many redirects.', 'too_many_redirects');
    }

    private function publicAddress(string $host): string
    {
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolve($host);
        if ($addresses === []) {
            throw new ProviderException('That address does not exist.', 'dns_failed');
        }
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) === false) {
                throw new ProviderException('That address is not allowed.', 'blocked_url');
            }
        }

        return $addresses[0];
    }

    /** @return list<string> IPv4 only, so there is one address family to reason about. */
    protected function resolve(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }
}
