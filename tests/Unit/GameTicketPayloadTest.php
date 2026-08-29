<?php

namespace Tests\Unit;

use App\Http\Controllers\GameController;
use ReflectionClass;
use Tests\TestCase;

class GameTicketPayloadTest extends TestCase
{
    public function test_accounting_grant_is_not_exposed_as_authorization_token(): void
    {
        $payload = $this->normalize([
            'download_url' => 'https://community.example.invalid/file/npshop/game.nsp',
            'grant_id' => '11111111-2222-3333-4444-555555555555',
        ]);

        $this->assertSame('11111111-2222-3333-4444-555555555555', $payload['grant_id']);
        $this->assertNull($payload['authorization_token']);
    }

    public function test_explicit_provider_authorization_token_is_preserved(): void
    {
        $payload = $this->normalize([
            'download_url' => 'https://www.googleapis.com/download/file',
            'grant_id' => '11111111-2222-3333-4444-555555555555',
            'authorization_token' => 'provider-access-token',
        ]);

        $this->assertSame('provider-access-token', $payload['authorization_token']);
    }

    private function normalize(array $payload): array
    {
        $reflection = new ReflectionClass(GameController::class);
        $controller = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('normalizeTicketSuccessPayload');

        return $method->invoke($controller, $payload);
    }
}
