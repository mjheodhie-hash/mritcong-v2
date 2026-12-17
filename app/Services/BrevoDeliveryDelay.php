<?php
namespace App\Services;

/** Only delay an unsent, still-valid long-lived message; never repeat an ambiguous send. */
final class BrevoDeliveryDelay
{
    public const SECONDS = 900;
    public function __construct(private readonly ?\Closure $availability = null) {}

    public function seconds(object $message): int
    {
        if (!in_array($message->kind, ['registration_approved','registration_rejected','competition_approved','competition_rejected','certificate_issued','bulk_member_verification'], true)) return 0;
        if ($this->availability === null && (!app()->isProduction() || DeliveryTransport::provider() !== 'brevo')) return 0;
        try {
            $available = $this->availability !== null ? ($this->availability)() : BrevoSendBudget::operational()->available(time());
        } catch (\Throwable) {
            $available = false;
        }
        return $available ? 0 : self::SECONDS;
    }
}
