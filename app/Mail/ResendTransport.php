<?php

namespace App\Mail;

use Illuminate\Http\Client\Factory;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** One transactional message per request. Never retry an ambiguous send. */
final class ResendTransport extends AbstractTransport
{
    public function __construct(
        private readonly Factory $http,
        #[\SensitiveParameter] private readonly string $key,
        private readonly string $sender,
        private readonly ?\Closure $recipientGuard = null,
    ) {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'resend';
    }

    protected function doSend(SentMessage $sent): void
    {
        $mail = $sent->getOriginalMessage();
        if (!$mail instanceof Email || trim($this->key) === '' || !filter_var($this->sender, FILTER_VALIDATE_EMAIL)) {
            throw new TransportException('Resend transport configuration or message is invalid.');
        }
        $from = $mail->getFrom();
        $to = $mail->getTo();
        $envelope = $sent->getEnvelope();
        $recipients = $envelope->getRecipients();
        if (count($from) !== 1 || count($to) !== 1 || $mail->getCc() || $mail->getBcc()
            || count($recipients) !== 1 || $recipients[0]->getAddress() !== $to[0]->getAddress()
            || strcasecmp($from[0]->getAddress(), $this->sender) !== 0
            || strcasecmp($envelope->getSender()->getAddress(), $this->sender) !== 0) {
            throw new TransportException('Resend requires the configured sender and exactly one intended recipient.');
        }
        if ($this->recipientGuard !== null && !($this->recipientGuard)($to[0]->getAddress())) {
            throw new TransportException('Recipient is not authorized for hosted email.');
        }
        $address = static fn (Address $a): string => $a->toString();
        $reply = $mail->getReplyTo();
        if (count($reply) > 1 || ($reply && strcasecmp($reply[0]->getAddress(), $this->sender) !== 0)) {
            throw new TransportException('Resend reply-to must match the configured sender.');
        }
        $payload = [
            'from' => $address($from[0]), 'to' => [$to[0]->getAddress()],
            'reply_to' => $address($reply[0] ?? $from[0]), 'subject' => $mail->getSubject(),
            'tags' => [['name'=>'application','value'=>'mritcong']],
        ];
        if ($mail->getHtmlBody() !== null) $payload['html'] = $mail->getHtmlBody();
        if ($mail->getTextBody() !== null) $payload['text'] = $mail->getTextBody();
        if ((!isset($payload['html']) && !isset($payload['text'])) || !is_string($payload['subject']) || trim($payload['subject']) === '') {
            throw new TransportException('Resend requires a message body and subject.');
        }
        $total = 0;
        foreach ($mail->getAttachments() as $part) {
            $name = $part->getFilename();
            if (!is_string($name) || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,149}\.(?:pdf|png)\z/iD', $name)
                || $part->getContentType() !== (str_ends_with(strtolower($name), '.pdf') ? 'application/pdf' : 'image/png')
                || $part->getPreparedHeaders()->getHeaderBody('Content-Disposition') !== 'attachment') {
                throw new TransportException('Resend attachment type or name is unsupported.');
            }
            $bytes = $part->getBody();
            $total += strlen($bytes);
            if ($bytes === '' || $total > 8 * 1024 * 1024) throw new TransportException('Resend attachment size is unsupported.');
            $payload['attachments'][] = ['filename' => $name, 'content' => base64_encode($bytes)];
        }
        try {
            $response = $this->http->withToken($this->key)->acceptJson()->asJson()
                ->withoutRedirecting()->connectTimeout(10)->timeout(30)
                ->post('https://api.resend.com/emails', $payload);
            $id = $response->json('id');
            if (!in_array($response->status(), [200, 201], true) || !is_string($id) || $id === '' || strlen($id) > 255 || preg_match('/[\x00-\x20\x7f]/', $id)) {
                throw new TransportException('Resend acceptance not confirmed.');
            }
        } catch (\Throwable) {
            // Do not expose the request, API key, message body, recipient or provider response.
            throw new TransportException('Resend acceptance not confirmed; do not automatically retry.');
        }
        $sent->setMessageId($id);
    }
}
