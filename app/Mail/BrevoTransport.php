<?php

namespace App\Mail;

use Illuminate\Http\Client\Factory;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** One transactional message per request. Never retry an ambiguous send. */
final class BrevoTransport extends AbstractTransport
{
    public function __construct(
        private readonly Factory $http,
        #[\SensitiveParameter] private readonly string $key,
        private readonly string $sender,
        private readonly ?\Closure $recipientGuard = null,
        private readonly ?\Closure $budgetGuard = null,
    ) {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'brevo';
    }

    protected function doSend(SentMessage $sent): void
    {
        $mail = $sent->getOriginalMessage();
        if (!$mail instanceof Email || trim($this->key) === '' || !filter_var($this->sender, FILTER_VALIDATE_EMAIL)) {
            throw new TransportException('Brevo transport configuration or message is invalid.');
        }
        $from = $mail->getFrom();
        $to = $mail->getTo();
        $envelope = $sent->getEnvelope();
        $recipients = $envelope->getRecipients();
        if (count($from) !== 1 || count($to) !== 1 || $mail->getCc() || $mail->getBcc()
            || count($recipients) !== 1 || $recipients[0]->getAddress() !== $to[0]->getAddress()
            || strcasecmp($from[0]->getAddress(), $this->sender) !== 0
            || strcasecmp($envelope->getSender()->getAddress(), $this->sender) !== 0) {
            throw new TransportException('Brevo requires the configured sender and exactly one intended recipient.');
        }
        if ($this->recipientGuard !== null && !($this->recipientGuard)($to[0]->getAddress())) {
            throw new TransportException('Recipient is not authorized for hosted email.');
        }
        $address = static fn (Address $a): array => array_filter([
            'email' => $a->getAddress(), 'name' => $a->getName(),
        ], static fn ($v) => $v !== '');
        $reply = $mail->getReplyTo();
        if (count($reply) > 1 || ($reply && strcasecmp($reply[0]->getAddress(), $this->sender) !== 0)) {
            throw new TransportException('Brevo reply-to must match the configured sender.');
        }
        $payload = [
            'sender' => $address($from[0]), 'to' => [$address($to[0]) + ['contactPixelTrackingConsent' => false, 'removeTrackingPixel' => true]],
            'replyTo' => $address($reply[0] ?? $from[0]), 'subject' => $mail->getSubject(),
            'tags' => ['mritcong'],
        ];
        if ($mail->getHtmlBody() !== null) $payload['htmlContent'] = $mail->getHtmlBody();
        if ($mail->getTextBody() !== null) {
            $payload['textContent'] = $mail->getTextBody();
            // Preserve literal text and line breaks for the API's HTML representation.
            $payload['htmlContent'] ??= '<html><body>'.nl2br(htmlspecialchars($mail->getTextBody(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</body></html>';
        }
        if (!isset($payload['htmlContent']) || !is_string($payload['subject']) || trim($payload['subject']) === '') {
            throw new TransportException('Brevo requires a message body and subject.');
        }
        $total = 0;
        foreach ($mail->getAttachments() as $part) {
            $name = $part->getFilename();
            if (!is_string($name) || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,149}\.(?:pdf|png)\z/iD', $name)
                || $part->getContentType() !== (str_ends_with(strtolower($name), '.pdf') ? 'application/pdf' : 'image/png')
                || $part->getPreparedHeaders()->getHeaderBody('Content-Disposition') !== 'attachment') {
                throw new TransportException('Brevo attachment type or name is unsupported.');
            }
            $bytes = $part->getBody();
            $total += strlen($bytes);
            if ($bytes === '' || $total > 8 * 1024 * 1024) throw new TransportException('Brevo attachment size is unsupported.');
            $payload['attachment'][] = ['name' => $name, 'content' => base64_encode($bytes)];
        }
        if ($this->budgetGuard !== null) {
            try { $reserved=($this->budgetGuard)(); }
            catch (\Throwable) { $reserved=false; }
            if (!$reserved) throw new BrevoBudgetBlocked('Email send budget unavailable or exhausted. No provider request was made.');
        }
        try {
            $response = $this->http->withHeaders(['api-key' => $this->key])->acceptJson()->asJson()
                ->withoutRedirecting()->connectTimeout(10)->timeout(30)
                ->post('https://api.brevo.com/v3/smtp/email', $payload);
            $id = $response->json('messageId');
            if ($response->status() !== 201 || !is_string($id) || $id === '' || strlen($id) > 255 || preg_match('/[\x00-\x20\x7f]/', $id)) {
                throw new TransportException('Brevo acceptance not confirmed.');
            }
        } catch (\Throwable) {
            // Do not expose the request, API key, message body, recipient or provider response.
            throw new TransportException('Brevo acceptance not confirmed; do not automatically retry.');
        }
        $sent->setMessageId($id);
    }
}
