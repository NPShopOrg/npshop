<?php

namespace App\Console;

use App\Console\Commands\BackfillMercadoPagoDonations;
use App\Console\Commands\AssignAdminGovernanceRole;
use App\Console\Commands\AuditAffiliateLinksCommand;
use App\Console\Commands\BackupDatabaseToGoogleDrive;
use App\Console\Commands\CleanupTorrentTmpCommand;
use App\Console\Commands\ImportEdizonModules;
use App\Console\Commands\MonitorSwitchCheatSourcesCommand;
use App\Console\Commands\SanitizeMercadoLivreAffiliateLinksCommand;
use App\Console\Commands\SanitizeCheatsCommand;
use App\Console\Commands\ReconcileDonationsCommand;
use App\Console\Commands\SoftDeletePhantomUsers;
use App\Console\Commands\SyncAdminGovernancePermissions;
use App\Console\Commands\SyncAdminGovernanceRoles;
use App\Console\Commands\SyncSwitchCheatsDbCommand;
use App\Console\Commands\SyncMarketplaceOffers;
use App\Console\Commands\SyncTitledbVersionsCommand;
use App\Console\Commands\TorrentMonitorCommand;
use App\Console\Commands\TorrentProcessCompletedCommand;
use App\Jobs\AuditOriginalGameLinksJob;
use App\Jobs\CheckStorageFilesJob;
use App\Jobs\SendDiscordGameBatchJob;
use App\Jobs\RefreshInfraStorageStatsJob;
use App\Jobs\ReconcileB2CatalogMirrorJob;
use App\Jobs\SyncMercadoPagoDonationsJob;
use App\Jobs\Torrents\MonitorTorrentsJob;
use App\Jobs\ValidateBrokenGamesJob;
use App\Services\Storage\Dto\StorageFile;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        BackfillMercadoPagoDonations::class,
        AssignAdminGovernanceRole::class,
        AuditAffiliateLinksCommand::class,
        BackupDatabaseToGoogleDrive::class,
        CleanupTorrentTmpCommand::class,
        SyncAdminGovernancePermissions::class,
        SyncAdminGovernanceRoles::class,
        \App\Console\Commands\TinfoilRefreshTitle::class,
        ImportEdizonModules::class,
        MonitorSwitchCheatSourcesCommand::class,
        SanitizeMercadoLivreAffiliateLinksCommand::class,
        SanitizeCheatsCommand::class,
        ReconcileDonationsCommand::class,
        SoftDeletePhantomUsers::class,
        SyncSwitchCheatsDbCommand::class,
        SyncMarketplaceOffers::class,
        SyncTitledbVersionsCommand::class,
        TorrentMonitorCommand::class,
        TorrentProcessCompletedCommand::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param \Illuminate\Console\Scheduling\Schedule $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command(sprintf(
            'donations:sync --from=%s --to=%s --limit=50 --max-pages=3',
            now()->subDays(2)->toDateString(),
            now()->toDateString()
        ))
            ->everyFiveMinutes()
            ->withoutOverlapping(10)
            ->onOneServer();

        // Avisa quem tem um título da lista de desejos ("Em breve") que acabou de
        // entrar na biblioteca. Robusto a qualquer caminho de criação de jogo.
        $schedule->command('wishlist:notify-available')
            ->hourly()
            ->withoutOverlapping()
            ->onOneServer();

        // Mantém o cache do install.json (install_manifest) quente para que o ticket
        // NUNCA dependa de um fetch B2 ao vivo (que estoura sob carga → NRO cai no
        // legado → NSP cru deletado → BufferDataRange 404). Pula os já em cache.
        $schedule->command('nps:warm-install-json all')
            ->dailyAt('05:40')
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->job(new SendDiscordGameBatchJob)
            ->everyMinute()
            ->withoutOverlapping();

        $schedule->command('discord:sync-roles --chunk=150')
            ->everyTenMinutes()
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->command('storage:check --limit=25')
            ->dailyAt('03:30')
            ->withoutOverlapping()
            ->onOneServer();

        // Self-healing dos saves de cloud save NATIVO (NSO/olsc): o blob chega por relay do MITM a cada
        // finish_upload do console, então dá pra sobrar linha sem blob, metadado incompleto (o console
        // não manda game_name) ou duplicata. --fix aplica só os reparos seguros.
        $schedule->command('npshop:olsc-saves-audit --fix')
            ->dailyAt('03:45')
            ->withoutOverlapping()
            ->onOneServer();

        // Self-healing da disponibilidade de banners no CDN (games.has_banner).
        // Só reverifica os já conhecidos semanalmente; novos títulos (has_banner NULL)
        // são resolvidos todo dia de madrugada.
        $schedule->command('nps:backfill-banner-availability --only-unknown')
            ->dailyAt('04:10')
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->command('nps:backfill-banner-availability')
            ->weeklyOn(1, '04:30')
            ->withoutOverlapping()
            ->onOneServer();

        // Self-healing da ARTE: busca no tinfoil.media e sobe pro B2 os títulos
        // Switch cujo image/banner ainda está vazio/genérico (ex.: novidades do
        // catálogo). Conforme a arte aparece na fonte, entra sozinha. --sleep-ms
        // segura o ritmo p/ não martelar o tinfoil; withoutOverlapping evita pileup.
        $schedule->command('games:backfill-assets-cdn --only-missing --console=Switch --sleep-ms=150')
            ->dailyAt('04:50')
            ->withoutOverlapping()
            ->onOneServer();

        // Preenche games.title real onde ficou igual ao titleid (nome hex), a partir
        // do gamedata. Leve; roda após os jobs de dados de madrugada.
        $schedule->command('nps:fix-hex-titles')
            ->dailyAt('05:10')
            ->withoutOverlapping()
            ->onOneServer();

        // Sinaliza "Convertido/Parcial" na biblioteca a partir dos manifests v3.
        // Frequente porque a chunkagem está em andamento (base/update/dlc).
        $schedule->command('nps:sync-chunked-flag')
            ->everyFifteenMinutes()
            ->withoutOverlapping()
            ->onOneServer();

        // Rede de segurança: recupera installs travados (RUNNING sem progresso)
        // e falha após N tentativas — evita install preso em "queued" pra sempre.
        $schedule->command('nps:sysmodule-install-watchdog')
            ->everyMinute()
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->command('bandwidth:ensure-premium-quota')
            ->dailyAt('00:25')
            ->withoutOverlapping();

        $schedule->command('downloads:audit-missing-file-id --top=50')
            ->dailyAt('00:40')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/scheduler.log'));

        $schedule->command('devices:notify-outdated-app --hours=24')
            ->everyTwoHours()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/scheduler.log'));

        $schedule->command('premium:campaign-notifications')
            ->everyTenMinutes()
            ->withoutOverlapping();

        $schedule->command('donations:reconcile --limit=100 --since-minutes=180')
            ->everyFiveMinutes()
            ->withoutOverlapping();

        // Mantem o monitoramento de torrents independente da fila Redis.
        $schedule->command('torrent:monitor')
            ->everyMinute()
            ->withoutOverlapping()
            ->runInBackground();

        $schedule->command('torrent:process-completed')
            ->everyMinute()
            ->withoutOverlapping()
            ->runInBackground();

        // Último recurso de identificação: torrents que o import guardou como "aguardando"
        // (nome/índice/titledb não resolveram) — baixa só o CNMT e lê o title-ID. Espaçado
        // e com teto: é best-effort e depende de peer servir a VPS. --purge NÃO: deixa
        // pendente para nova tentativa (um seed pode aparecer depois).
        $schedule->command('nps:torrent-probe --limit=10')
            ->everyThirtyMinutes()
            ->withoutOverlapping()
            ->onOneServer()
            ->runInBackground();

        $schedule->command('torrent:cleanup-tmp --hours=3')
            ->hourly()
            ->withoutOverlapping()
            ->onOneServer();

        // Leftovers de conversão admin (AdminConvertAndPersistB2UploadJob): se o
        // worker é morto (memory/timeout) no meio, o finally não roda e ficam
        // ~8GB por tentativa em tmp_admin_uploads/conv_* — enchendo o disco (foi
        // o que causou o "table is full" no ibdata1). Poda os stale > 6h.
        $schedule->command('torrent:cleanup-tmp --hours=6 --pattern=conv_* --path=' . storage_path('app/tmp_admin_uploads'))
            ->hourly()
            ->withoutOverlapping()
            ->onOneServer();

        // Integridade do catálogo: fontes truncadas/corrompidas, chunk incompleto
        // e temporários vazados. Cacheia p/ a área admin e loga se achar problema.
        $schedule->command('nps:catalog-integrity')
            ->everyThreeHours()
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->job(new AuditOriginalGameLinksJob())
            ->dailyAt('04:20')
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->command('switch-cheats:monitor')
            ->everySixHours()
            ->withoutOverlapping()
            ->onOneServer();

        // DESABILITADO (11/jul/2026): b2_list_file_names do bucket inteiro em memória → OOM no worker
        // 'high' → downloads falhando. Ver RefreshInfraStorageStatsJob::handle(). Stats dispensável (curada).
        // $schedule->job(new RefreshInfraStorageStatsJob(), 'high')
        //     ->everyThreeHours()->withoutOverlapping()->onOneServer();

        // DESABILITADO (11/jul/2026): reconciliação do mirror B2 desnecessária (biblioteca curada) e
        // estava estourando 256MB no worker 'high' (scan do bucket inteiro em memória) → OOM → downloads
        // falhando. Ver ReconcileB2CatalogMirrorJob::handle(). Reative se voltar a precisar.
        // $schedule->job(new ReconcileB2CatalogMirrorJob('full'), 'high')
        //     ->dailyAt('02:10')->withoutOverlapping()->onOneServer();
        // $schedule->job(new ReconcileB2CatalogMirrorJob('incremental'), 'high')
        //     ->everyThreeHours()->withoutOverlapping()->onOneServer();

        $schedule->command('titledb:sync-versions')
            ->everySixHours()
            ->withoutOverlapping()
            ->onOneServer();

        // Atualiza o titledb (blawar) 1x/dia de madrugada. Alimenta a página
        // "Em breve" (release_date futuro), os nomes/publisher do catálogo e o
        // fix-hex-titles (que lê titledb). Pesado (6 JSONs, ~52k upsert, 4G) —
        // roda cedo pra os jobs de nomeação (04:xx/05:10) já pegarem o dado fresco.
        $schedule->command('titledb:sync')
            ->dailyAt('03:45')
            ->withoutOverlapping(120)
            ->onOneServer();
    }


    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
