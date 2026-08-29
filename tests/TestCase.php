<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        $defaultConnection = (string) config('database.default');
        $databaseName = (string) config("database.connections.{$defaultConnection}.database");
        $isSqliteMemory = $defaultConnection === 'sqlite' && in_array($databaseName, [':memory:', ''], true);
        $looksLikeTestDatabase = str_contains(strtolower($databaseName), 'test');

        if (!app()->environment('testing')) {
            throw new RuntimeException('Testes bloqueados fora do ambiente testing.');
        }

        if (!$isSqliteMemory && !$looksLikeTestDatabase) {
            throw new RuntimeException(
                "Testes bloqueados: banco ativo '{$databaseName}' não parece um banco de testes."
            );
        }
    }
}
