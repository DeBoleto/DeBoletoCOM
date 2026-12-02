<?php

namespace Tests\Unit;

use App\Modules\BoxOffice\Support\SiteLink;
use PHPUnit\Framework\TestCase;

class SiteLinkTest extends TestCase
{
    public function test_a_bare_domain_gets_the_digital_ticket_path(): void
    {
        $this->assertSame('https://deboleto.com/boleto/digital/', SiteLink::base('https://deboleto.com', 'boleto/digital'));
        $this->assertSame('https://deboleto.com/boleto/digital/', SiteLink::base('https://deboleto.com/', 'boleto/digital'));
    }

    public function test_a_full_url_is_not_repeated(): void
    {
        $this->assertSame('https://qas.deboleto.com/boleto/digital/', SiteLink::base('https://qas.deboleto.com/boleto/digital/', 'boleto/digital'));
        $this->assertSame('https://deboleto.com/perfil/registro/bonos/', SiteLink::base('https://deboleto.com/perfil/registro/bonos', 'perfil/registro/bonos'));
    }
}
