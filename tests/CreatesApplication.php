<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;

trait CreatesApplication
{
    public function createApplication()
    {
        $appEnv = strtolower(trim((string) getenv('APP_ENV')));
        $databaseName = trim((string) getenv('DB_DATABASE'));
        $protectedDatabases = ['npshop', 'mysql', 'information_schema', 'performance_schema', 'sys'];

        if ($appEnv !== 'testing') {
            throw new \RuntimeException('PHPUnit bloqueado fora de APP_ENV=testing.');
        }

        if ($databaseName === '' || in_array(strtolower($databaseName), $protectedDatabases, true)) {
            throw new \RuntimeException(
                'PHPUnit bloqueado: DB_DATABASE inseguro para testes (' . ($databaseName !== '' ? $databaseName : 'vazio') . ').'
            );
        }

        $app = require __DIR__ . '/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
