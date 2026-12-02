<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class HttpsMediaUrl implements ValidationRule
{
    /** @var list<string> Unsafe schemes/reprotocols that must be rejected */
    private const UNSAFE_SCHEMES = ['http:', 'javascript:', 'data:', 'ftp:', 'file:'];

    /** @var list<string> Host exclusions */
    private const HOST_EXCLUSIONS = ['localhost', '127.0.0.1', '::1'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(new PotentiallyTranslatedString('The :attribute must be a string.'));
            return;
        }

        $value = trim($value);

        // Must parse successfully
        $parse = parse_url($value);
        if (! $parse) {
            $fail(new PotentiallyTranslatedString('The :attribute must be a valid URL.'));
            return;
        }

        // Scheme must be https exactly
        if ($parse['scheme'] !== 'https') {
            $fail(new PotentiallyTranslatedString('The :attribute must use the https scheme.'));
            return;
        }

        // Reject unsafe schemes (re-protocolled)
        foreach (self::UNSAFE_SCHEMES as $scheme) {
            if (str_starts_with($parse['scheme'] ?? '', $scheme)) {
                $fail(new PotentiallyTranslatedString('The :attribute uses an unsafe scheme.'));
                return;
            }
        }

        // Host must be present, lower-cased, not an IP literal
        $host = strtolower($parse['host'] ?? '');
        if (! $host) {
            $fail(new PotentiallyTranslatedString('The :attribute must have a host.'));
            return;
        }

        // Reject IP literals (IPv4 and IPv6)
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $fail(new PotentiallyTranslatedString('The :attribute must not use an IP literal host.'));
            return;
        }

        // Reject localhost and local TLDs
        foreach (self::HOST_EXCLUSIONS as $exclusion) {
            if ($host === $exclusion || str_ends_with($host, '.'.$exclusion)) {
                $fail(new PotentiallyTranslatedString('The :attribute must not use a localhost or local host.'));
                return;
            }
        }

        // No user:pass@ allowed
        if (isset($parse['user'])) {
            $fail(new PotentiallyTranslatedString('The :attribute must not contain user credentials.'));
            return;
        }

        // Port must be empty or 443
        $port = $parse['port'] ?? '';
        if ($port !== '' && $port !== '443') {
            $fail(new PotentiallyTranslatedString('The :attribute port must be empty or 443.'));
            return;
        }

        // Length ≤ 2048
        if (strlen($value) > 2048) {
            $fail(new PotentiallyTranslatedString('The :attribute must not exceed 2048 characters.'));
            return;
        }

        // No control characters or spaces
        if (preg_match('/[\x00-\x1F\x7F]/', $value) || str_contains($value, ' ')) {
            $fail(new PotentiallyTranslatedString('The :attribute must not contain control characters or spaces.'));
            return;
        }

        // No path traversal or dangerous content
        if (str_contains($value, '..') || str_contains($value, '%2e')) {
            $fail(new PotentiallyTranslatedString('The :attribute must not contain path traversal sequences.'));
            return;
        }
    }
}
