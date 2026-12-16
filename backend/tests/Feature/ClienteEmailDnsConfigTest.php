<?php

namespace Tests\Feature;

use App\Http\Requests\StoreClienteRequest;
use App\Http\Requests\UpdateClienteRequest;
use Illuminate\Http\Request;
use Tests\TestCase;

class ClienteEmailDnsConfigTest extends TestCase
{
    private function regraEmail(string $classe): array
    {
        $request = $classe::createFrom(Request::create('/api/clientes', 'POST'));

        return $request->rules()['email'];
    }

    public function test_checagem_de_dns_do_email_segue_a_configuracao(): void
    {
        foreach ([StoreClienteRequest::class, UpdateClienteRequest::class] as $classe) {
            config(['app.email_dns_check' => true]);
            $this->assertContains('email:rfc,dns', $this->regraEmail($classe), $classe);

            config(['app.email_dns_check' => false]);
            $this->assertContains('email:rfc', $this->regraEmail($classe), $classe);
            $this->assertNotContains('email:rfc,dns', $this->regraEmail($classe), $classe);
        }
    }
}
