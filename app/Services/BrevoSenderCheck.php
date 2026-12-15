<?php

namespace App\Services;

use Illuminate\Http\Client\Factory;

/** Explicit read-only provider diagnostic. Never sends email, retries or logs response data. */
final class BrevoSenderCheck
{
    public static function verify(Factory $http, #[\SensitiveParameter] string $key, string $sender): string
    {
        if ($key === '' || preg_match('/[\x00-\x20\x7f]/', $key) !== 0 || !filter_var($sender, FILTER_VALIDATE_EMAIL)) return 'invalid_configuration';
        try {
            $response = $http->withHeaders(['api-key' => $key])->acceptJson()->withoutRedirecting()
                ->connectTimeout(10)->timeout(15)->get('https://api.brevo.com/v3/senders');
            $status = $response->status();
            if ($status === 401 || $status === 403) return 'authorization_failed';
            if ($status === 429) return 'rate_limited';
            if ($status !== 200) return 'provider_unavailable';
            $senders = $response->json('senders');
            if (!is_array($senders) || !array_is_list($senders)) return 'invalid_response';
            foreach ($senders as $entry) {
                if (!is_array($entry) || !is_string($entry['email'] ?? null) || !is_bool($entry['active'] ?? null)) return 'invalid_response';
            }
            foreach ($senders as $entry) {
                if (strcasecmp($entry['email'], $sender) === 0 && $entry['active'] === true) return 'active_sender';
            }
            return 'sender_not_active';
        } catch (\Throwable) {
            return 'provider_unavailable';
        }
    }
}
