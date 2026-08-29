<?php

namespace App\Console\Commands;

use App\Services\SupportMailer;
use Illuminate\Console\Command;

class MailTest extends Command
{
    protected $signature = 'npshop:mail-test {to=community@example.invalid}';
    protected $description = 'Envia um e-mail de teste usando a infraestrutura de suporte configurada no ambiente';

    public function handle(SupportMailer $supportMailer): int
    {
        $to = $this->argument('to');

        try {
            $supportMailer->send(
                $to,
                'Teste NPShop Support Mail',
                'Este e-mail confirma que o envio via Postfix local está funcionando.',
                [
                    'environment' => config('app.env'),
                    'command' => 'npshop:mail-test',
                ]
            );

            $this->info('OK');

            return 0;
        } catch (\Throwable $exception) {
            $this->error('FAIL: ' . $exception->getMessage());

            return 1;
        }
    }
}
