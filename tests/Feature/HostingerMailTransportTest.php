<?php

namespace Tests\Feature;

use App\Mail\HostingerTransport;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Hostinger\Api\AccountApi;
use Hostinger\Api\SendApi;
use Hostinger\Configuration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class HostingerMailTransportTest extends TestCase
{
    /** @var list<array{request: RequestInterface}> */
    private array $history = [];

    private function transport(array $responses, ?string $mailbox = 'MB123'): HostingerTransport
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $config = (new Configuration)->setAccessToken('secret');
        $client = new Client(['handler' => $stack, 'base_uri' => $config->getHost()]);

        return new HostingerTransport(new SendApi($config, $client), new AccountApi($config, $client), Cache::store(), $mailbox);
    }

    private function email(): Email
    {
        return (new Email)
            ->from(new Address('boletos@deboleto.mx', 'DeBoleto'))
            ->to(new Address('cliente@example.com', 'Cliente'))
            ->bcc('copia@example.com')
            ->subject('Gracias por tu compra')
            ->text('Tus boletos')
            ->html('<p>Tus boletos</p>')
            ->attach('%PDF-1.4 boletos', 'boletos-10.pdf', 'application/pdf');
    }

    public function test_the_hostinger_mailer_uses_the_api_transport(): void
    {
        config(['mail.mailers.hostinger.token' => 'secret']);

        $this->assertInstanceOf(HostingerTransport::class, Mail::mailer('hostinger')->getSymfonyTransport());
    }

    public function test_sends_the_message_through_the_mail_api(): void
    {
        $this->transport([new Response(202)])->send($this->email());

        $request = $this->history[0]['request'];
        $body = json_decode((string) $request->getBody(), true);

        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/api/v1/mailboxes/MB123/send', $request->getUri()->getPath());
        $this->assertSame('Bearer secret', $request->getHeaderLine('Authorization'));
        $this->assertSame(['cliente@example.com'], $body['to']);
        $this->assertSame(['copia@example.com'], $body['bcc']);
        $this->assertSame('DeBoleto', $body['display_name']);
        $this->assertSame('Gracias por tu compra', $body['subject']);
        $this->assertSame('Tus boletos', $body['text']);
        $this->assertSame('<p>Tus boletos</p>', $body['html']);
        $this->assertSame('boletos-10.pdf', $body['attachments'][0]['filename']);
        $this->assertSame('application/pdf', $body['attachments'][0]['content_type']);
        $this->assertSame('%PDF-1.4 boletos', base64_decode($body['attachments'][0]['content']));
    }

    public function test_finds_the_mailbox_of_the_sender_when_none_is_configured(): void
    {
        $account = json_encode(['data' => ['order_resource_id' => 'OR1', 'mailboxes' => [
            ['resource_id' => 'MB-OTRO', 'address' => 'hola@deboleto.mx'],
            ['resource_id' => 'MB-BOLETOS', 'address' => 'Boletos@DeBoleto.mx'],
        ]]]);

        $transport = $this->transport([new Response(200, ['Content-Type' => 'application/json'], $account), new Response(202), new Response(202)], null);
        $transport->send($this->email());
        $transport->send($this->email());

        $this->assertCount(3, $this->history);
        $this->assertSame('/api/v1/me', $this->history[0]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/mailboxes/MB-BOLETOS/send', $this->history[1]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/mailboxes/MB-BOLETOS/send', $this->history[2]['request']->getUri()->getPath());
    }

    public function test_api_errors_fail_the_send(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Daily sending limit reached');

        $this->transport([new Response(429, [], '{"message":"Daily sending limit reached"}')])->send($this->email());
    }
}
