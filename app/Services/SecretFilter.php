<?php

declare(strict_types=1);

namespace App\Services;

/** Removes credentials from anything headed for a log, an audit row or an MCP client. */
final class SecretFilter
{
    private const KEYS = '/(password|passwd|secret|token|api_?key|credential|authorization|upload_session|signature|verify_sign|card_no)/i';

    private const VALUES = '/(sk-[A-Za-z0-9_\-]{8,}|sk_[A-Za-z0-9]{16,}|r8_[A-Za-z0-9]{8,}|ya29\.[\w\-.]+|1\/\/[\w\-]{20,}|GOCSPX-[\w\-]+|ytmcp_[A-Za-z0-9]{8,}|Bearer\s+[\w\-.~+\/]+=*)/';

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function clean(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::KEYS, $key) === 1 && ! is_int($value) && ! is_bool($value) && $value !== null) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = $this->clean($value);
            } elseif (is_string($value)) {
                $data[$key] = $this->text($value);
            }
        }

        return $data;
    }

    public function text(string $value): string
    {
        return (string) preg_replace(self::VALUES, '[redacted]', $value);
    }
}
