<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use React\Socket\Server;
use React\EventLoop\Factory;
use App\Http\Controllers\FtpServerController;
use Illuminate\Support\Facades\App;

class StartFtpServer extends Command
{
    protected $signature = 'ftp:start {port=2121}';
    protected $description = 'Inicia um servidor FTP para receber arquivos';

    public function handle()
    {
        $loop = Factory::create();
        $port = $this->argument('port') ?? 2121;

        $server = new Server("69.49.241.45:$port", $loop);

        $server->on('connection', function ($connection) {
            $controller = App::make(FtpServerController::class);

            $connection->write("220 Bem-vindo ao servidor FTP\r\n");

            $connection->on('data', function ($data) use ($connection, $controller) {
                $commands = explode("\r\n", $data);
                foreach ($commands as $command) {
                    $parts = explode(' ', $command, 2);
                    $cmd = strtoupper(trim($parts[0]));
                    $args = isset($parts[1]) ? trim($parts[1]) : '';

                    switch ($cmd) {
                        case 'USER':
                            $connection->write("331 Senha requerida para $args\r\n");
                            $this->username = $args;
                            break;

                        case 'PASS':
                            // Autentica o usuário
                            $response = $controller->authenticate(new \Illuminate\Http\Request([
                                'username' => $this->username,
                                'tinfoilpassword' => $args,
                            ]));

                            if ($response->status() === 200) {
                                $connection->write("230 Usuário autenticado com sucesso\r\n");
                                $this->authenticated = true;
                            } else {
                                $connection->write("530 Credenciais inválidas\r\n");
                                $this->authenticated = false;
                            }
                            break;

                        case 'STOR':
                            if (!$this->authenticated) {
                                $connection->write("530 Você deve se autenticar antes de enviar arquivos\r\n");
                                break;
                            }

                            // Lida com o envio de arquivos
                            $filename = $args;
                            $connection->write("150 Iniciando envio do arquivo $filename\r\n");

                            $connection->on('data', function ($fileData) use ($filename, $controller, $connection) {
                                // Envia o arquivo para o controlador
                                $request = new \Illuminate\Http\Request([
                                    'username' => $this->username,
                                    'password' => $this->password,
                                    'file' => $fileData,
                                ]);

                                $response = $controller->upload($request);

                                if ($response->status() === 200) {
                                    $connection->write("226 Arquivo $filename enviado com sucesso\r\n");
                                } else {
                                    $connection->write("550 Erro ao enviar o arquivo $filename\r\n");
                                }
                            });
                            break;

                        case 'QUIT':
                            $connection->write("221 Adeus\r\n");
                            $connection->end();
                            break;

                        default:
                            $connection->write("502 Comando não implementado\r\n");
                            break;
                    }
                }
            });
        });

        $this->info("Servidor FTP rodando na porta $port");
        $loop->run();
    }
}
