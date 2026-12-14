<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PaymentMethods
{
    public static function available(int $setting): Collection
    {
        return DB::table('edition_payment_methods')->where('edition_setting_id', $setting)
            ->where('is_active', true)->whereIn('method_type', ['bank_transfer', 'e_wallet', 'cash'])
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'method_type', 'provider_name', 'account_name', 'account_number', 'instructions', 'payment_qr_path'])
            ->filter(fn ($method) => filled($method->provider_name)
                && ($method->method_type === 'cash' || (filled($method->account_name) && filled($method->account_number))))
            ->values();
    }

    public static function supportsQr(string $type, string $provider): bool
    {
        $name=strtolower(trim($provider));
        return ($type==='e_wallet' && $name==='gcash') || ($type==='bank_transfer' && $name==='rcbc');
    }

    public static function fingerprint(object $method): string
    {
        // Cash receipts use the configured provider as their receipt series when no
        // account identifier exists. Keep existing bank/wallet fingerprints unchanged.
        return hash('sha256', IndividualRegistration::normalize($method->provider_name).'|'.IndividualRegistration::reference((string) $method->account_number));
    }
}
