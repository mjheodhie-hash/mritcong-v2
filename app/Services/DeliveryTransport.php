<?php

namespace App\Services;

final class DeliveryTransport
{
    public static function configured(): bool
    {
        if (!filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) || !filled(config('mail.from.name'))) return false;
        if (QaMailPolicy::enforced()) {
            return QaMailPolicy::current()->valid() && config('mail.default') === 'array'
                && config('mail.mailers.array.transport') === 'array' && self::brevoConfigured();
        }
        return match (config('mail.default')) {
            'brevo' => app()->environment('testing') && self::brevoConfigured(),
            'smtp' => !filled(config('mail.mailers.smtp.url')) && filled(config('mail.mailers.smtp.host'))
                && filled(config('mail.mailers.smtp.username')) && filled(config('mail.mailers.smtp.password'))
                && config('mail.from.address') === config('mail.mailers.smtp.username'),
            default => false,
        };
    }

    private static function brevoConfigured(): bool
    {
        return config('mail.mailers.brevo.transport') === 'brevo'
            && is_string(config('mail.mailers.brevo.key')) && trim(config('mail.mailers.brevo.key')) !== '';
    }

    public static function provider(): string
    {
        return QaMailPolicy::enforced() || config('mail.default') === 'brevo' ? 'brevo' : 'smtp';
    }
}
