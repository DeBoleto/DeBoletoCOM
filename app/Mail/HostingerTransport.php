<?php

namespace App\Mail;

use Hostinger\Api\AccountApi;
use Hostinger\Api\SendApi;
use Hostinger\ApiException;
use Hostinger\Model\V1SendAttachment;
use Hostinger\Model\V1SendRequest;
use Illuminate\Contracts\Cache\Repository as Cache;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;

class HostingerTransport extends AbstractTransport
{
    public function __construct(
        private readonly SendApi $send,
        private readonly AccountApi $account,
        private readonly Cache $cache,
        private readonly ?string $mailbox = null,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();

        $request = (new V1SendRequest)
            ->setTo($this->addresses($email->getTo()))
            ->setCc($this->addresses($email->getCc()) ?: null)
            ->setBcc($this->addresses($email->getBcc()) ?: null)
            ->setDisplayName($from->getName() ?: null)
            ->setSubject($email->getSubject())
            ->setText($this->body($email->getTextBody()))
            ->setHtml($this->body($email->getHtmlBody()))
            ->setAttachments(array_map($this->attachment(...), $email->getAttachments()) ?: null);

        try {
            $this->send->sendEmail($this->mailboxFor($from->getAddress()), $request);
        } catch (ApiException $e) {
            $body = (string) $e->getResponse()?->getBody();

            throw new TransportException('Hostinger Mail API: '.$e->getMessage().($body !== '' ? " {$body}" : ''), $e->getCode(), $e);
        }
    }

    private function mailboxFor(string $address): string
    {
        if ($this->mailbox) {
            return $this->mailbox;
        }

        $address = strtolower($address);

        $mailbox = $this->cache->remember("hostinger-mail:mailbox:{$address}", now()->addDay(), function () use ($address) {
            foreach ($this->account->getCurrentAccount()->getData()->getMailboxes() as $mailbox) {
                if (strtolower($mailbox->getAddress()) === $address) {
                    return $mailbox->getResourceId();
                }
            }

            return null;
        });

        return $mailbox ?? throw new TransportException("Hostinger Mail API: el token no tiene acceso al buzón {$address}.");
    }

    /**
     * @param  list<Address>  $addresses
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        return array_map(fn (Address $address) => $address->getAddress(), $addresses);
    }

    /**
     * @param  resource|string|null  $body
     */
    private function body(mixed $body): ?string
    {
        if (is_resource($body)) {
            rewind($body);
            $body = stream_get_contents($body);
        }

        return $body === null || $body === '' ? null : $body;
    }

    private function attachment(DataPart $part): V1SendAttachment
    {
        $attachment = (new V1SendAttachment)
            ->setFilename($part->getFilename() ?? 'adjunto')
            ->setContent(base64_encode($part->getBody()))
            ->setContentType($part->getMediaType().'/'.$part->getMediaSubtype());

        if ($part->getDisposition() === 'inline') {
            $attachment->setCid($part->getFilename() ?? $part->getContentId());
        }

        return $attachment;
    }

    public function __toString(): string
    {
        return 'hostinger';
    }
}
