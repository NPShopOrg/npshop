<?php

namespace App\Console\Commands;

use App\Jobs\Torrents\MonitorTorrentsJob;
use App\Services\Torrent\QbitClient;
use Illuminate\Console\Command;

class TorrentMonitorCommand extends Command
{
    protected $signature   = 'torrent:monitor';
    protected $description = 'Monitora torrents no qBittorrent e atualiza status no banco (roda direto, sem fila)';

    public function handle(QbitClient $qbit): int
    {
        (new MonitorTorrentsJob())->handle($qbit);
        return 0;
    }
}
