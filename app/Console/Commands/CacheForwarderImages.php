<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class CacheForwarderImages extends Command
{
    private const B2_IMAGE_URL_TTL = 157680000; // 5 years
    private const BLOCKED_IMAGE_HASHES = [
        // Placeholder padrão do NPShop
        '170fe4bfb88f9f913d2f16c8a4a647c4eb451eaacf4e873c6be2883cb03aa091',
        // Logo indevida encontrada em massa no cache local
        'cede7893219f98e73ffbcc6dee76a68cf736093b5bd363f9eab0a537c7f09588',
        // Placeholder remoto detectado em múltiplos TITLEIDs
        'a5fd8698cfbbd61ab4fd4ce2698fc5dcab4862436d84da0ab11325cae4480f54',
    ];

    protected $signature = 'forwarders:cache-images
        {--only-missing : Baixa apenas quando arquivos locais nao existem}
        {--force : Rebaixa e sobrescreve arquivos locais existentes}
        {--id= : Processa apenas um TitleID (16 hex)}
        {--limit=0 : Limita quantidade de registros processados}';

    protected $description = 'Baixa imagens dos forwarders e salva em storage/app/public/site/images como {TITLEID}.jpg';
    private ?B2StorageProvider $b2 = null;
    private ?User $b2User = null;

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $baseDir = 'site/images';
        $onlyMissing = (bool) $this->option('only-missing');
        $force = (bool) $this->option('force');
        $limit = max(0, (int) $this->option('limit'));
        $singleId = strtoupper(trim((string) $this->option('id')));
        $this->b2 = app(B2StorageProvider::class);
        $this->b2User = new User();

        if (!$disk->exists($baseDir)) {
            $disk->makeDirectory($baseDir);
        }

        $query = DB::table('forwarders')
            ->select(['id', 'icon_url'])
            ->whereNotNull('icon_url')
            ->where('icon_url', '!=', '')
            ->whereRaw('id REGEXP ?', ['^[0-9A-Fa-f]{16}$'])
            ->orderBy('id');

        if ($singleId !== '') {
            $query->whereRaw('UPPER(id) = ?', [$singleId]);
        }

        if ($limit > 0) {
            $query->limit($limit);
        }

        $rows = $query->get();

        if ($rows->isEmpty()) {
            $this->warn('Nenhum forwarder encontrado para processar.');
            return self::SUCCESS;
        }

        $processed = 0;
        $downloaded = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($rows as $row) {
            $processed++;
            $id = strtoupper((string) $row->id);
            $url = trim((string) $row->icon_url);

            $bannerRel = "site/images/{$id}.jpg";

            $hasBanner = $this->isValidCachedAsset($disk, $bannerRel);

            if (($onlyMissing && $hasBanner) || (!$force && $hasBanner)) {
                $assetUrl = $this->assetUrl($disk, $bannerRel);
                if ($assetUrl) {
                    DB::table('forwarders')->where('id', $id)->update(['icon_url' => $assetUrl]);
                }
                $skipped++;
                continue;
            }

            try {
                $resp = Http::withHeaders([
                    'User-Agent' => 'NPShop/1.0 (+forwarder-image-cache)',
                    'Accept' => 'image/*,*/*;q=0.8',
                ])->timeout(20)->connectTimeout(8)->get($url);

                if (!$resp->successful()) {
                    $failed++;
                    $this->line("Falha HTTP {$resp->status()} em {$id}");
                    continue;
                }

                $jpg = $this->toJpeg((string) $resp->body());
                if ($jpg === null) {
                    $failed++;
                    $this->line("Falha ao converter imagem para JPG em {$id}");
                    continue;
                }

                // Para forwarders, salvamos um unico asset; o resolver usa esse mesmo arquivo como fallback para icon.
                $disk->put($bannerRel, $jpg, ['visibility' => 'public']);
                $assetUrl = $this->assetUrl($disk, $bannerRel);
                if ($assetUrl) {
                    DB::table('forwarders')->where('id', $id)->update(['icon_url' => $assetUrl]);
                }
                $downloaded++;
            } catch (\Throwable $e) {
                $failed++;
                $this->line("Erro {$id}: {$e->getMessage()}");
            }
        }

        $this->info("Processados: {$processed} | Baixados: {$downloaded} | Pulados: {$skipped} | Falhas: {$failed}");
        return self::SUCCESS;
    }

    private function isValidLocal($disk, string $relPath): bool
    {
        if (!$disk->exists($relPath)) {
            return false;
        }

        try {
            $size = (int) $disk->size($relPath);
            if ($size <= 1024) {
                return false;
            }
            $raw = $disk->get($relPath);
            if (!is_string($raw) || $raw === '' || $this->isBlockedImageBytes($raw)) {
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function toJpeg(string $bytes): ?string
    {
        if ($bytes === '' || $this->isBlockedImageBytes($bytes)) {
            return null;
        }

        $img = @imagecreatefromstring($bytes);
        if (!$img) {
            return null;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $canvas = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);

        ob_start();
        imagejpeg($canvas, null, 88);
        $jpg = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($img);

        if (!is_string($jpg) || $jpg === '' || $this->isBlockedImageBytes($jpg)) {
            return null;
        }

        return $jpg;
    }

    private function isBlockedImageBytes(string $bytes): bool
    {
        return $bytes === '' || in_array(hash('sha256', $bytes), self::BLOCKED_IMAGE_HASHES, true);
    }

    private function isValidCachedAsset($disk, string $relPath): bool
    {
        return $this->b2Exists($relPath) || $this->isValidLocal($disk, $relPath);
    }

    private function assetUrl($disk, string $relPath): ?string
    {
        if ($this->b2Exists($relPath)) {
            return $this->b2PublicUrl($relPath);
        }

        if ($this->isValidLocal($disk, $relPath)) {
            if ($this->publishAndCleanupLocal($disk, $relPath)) {
                return $this->b2PublicUrl($relPath);
            }

            return $disk->url($relPath);
        }

        return null;
    }

    private function b2Exists(string $relPath): bool
    {
        try {
            return $this->b2?->fileExists($this->b2User ?? new User(), ltrim($relPath, '/')) ?? false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function b2PublicUrl(string $relPath): ?string
    {
        try {
            return $this->b2?->generateCdnUrl(ltrim($relPath, '/'), self::B2_IMAGE_URL_TTL);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function publishAndCleanupLocal($disk, string $relPath): bool
    {
        $localPath = $disk->path($relPath);
        if (!is_string($localPath) || !is_file($localPath)) {
            return false;
        }

        $uploaded = (bool) ($this->b2?->uploadLocalFile($localPath, ltrim($relPath, '/')) ?? false);
        if ($uploaded) {
            @unlink($localPath);
        }

        return $uploaded;
    }
}
