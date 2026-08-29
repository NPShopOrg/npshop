<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportNSWJson extends Command
{
    protected $signature = 'import:json {file}';
    protected $description = 'Importa JSON para o banco';

    public function handle()
    {
        $file = $this->argument('file');

        if (!file_exists($file)) {
            $this->error("Arquivo não encontrado");
            return;
        }

        $json = json_decode(file_get_contents($file), true);
        $json = $json['game_titles'];

        if (!$json) {
            $this->error("JSON inválido");
            return;
        }

        $batchSize = 500;
        $data = [];
        $count = 0;

        $this->info("Importando...");

        DB::beginTransaction();

        foreach ($json as $item) {
            $data[] = [
                'titleid' => $item['id'],
                'title' => $item['name'],
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (count($data) >= $batchSize) {
                DB::table('external_game_titles')->insertOrIgnore($data);
                $count += count($data);
                $data = [];

                $this->info("Inseridos: $count");
            }
        }

        // restante
        if (!empty($data)) {
            DB::table('external_game_titles')->insertOrIgnore($data);
            $count += count($data);
        }

        DB::commit();

        $this->info("Finalizado! Total: $count");
    }
}