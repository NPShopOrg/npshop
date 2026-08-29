<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Torrent extends Model
{
    use HasFactory;

    public const SOURCE_FILE = 'file';
    public const SOURCE_MAGNET = 'magnet';

    public const STATUS_QUEUED = 'queued';
    public const STATUS_DOWNLOADING = 'downloading';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_UPLOADING = 'uploading';
    public const STATUS_LIBRARY_SYNC = 'library_sync';
    public const STATUS_UPLOADED = 'uploaded';
    public const STATUS_FAILED = 'failed';

    public const LIBRARY_STATUS_PENDING = 'pending';
    public const LIBRARY_STATUS_SYNCING = 'syncing';
    public const LIBRARY_STATUS_SYNCED = 'synced';
    public const LIBRARY_STATUS_FAILED = 'failed';

    // Fases do pipeline (coluna `phases` JSON) — status observável por etapa.
    public const PHASE_DOWNLOAD = 'download';
    public const PHASE_CONVERT  = 'convert';
    public const PHASE_UPLOAD   = 'upload';
    public const PHASE_LIBRARY  = 'library';
    public const PHASE_CHUNK    = 'chunk';

    public const PHASE_ORDER = [
        self::PHASE_DOWNLOAD,
        self::PHASE_CONVERT,
        self::PHASE_UPLOAD,
        self::PHASE_CHUNK,
        self::PHASE_LIBRARY,
    ];

    // Estados possíveis de uma fase.
    public const PHASE_PENDING  = 'pending';
    public const PHASE_RUNNING  = 'running';
    public const PHASE_OK       = 'ok';
    public const PHASE_PARTIAL  = 'partial';   // sucesso parcial (alguns arquivos)
    public const PHASE_ERROR    = 'error';
    public const PHASE_SKIPPED  = 'skipped';   // não se aplica (ex.: sem NSZ p/ converter)
    public const PHASE_DEFERRED = 'deferred';  // adiado (ex.: aguardando recursos)

    protected $fillable = [
        'name',
        'hash',
        'source_type',
        'status',
        'progress',
        'download_progress',
        'upload_progress',
        'library_status',
        'uploaded_files',
        'chunk_status',
        'phases',
        'save_path',
        'force_download',
        'error',
        'archived_at',
    ];

    protected $casts = [
        'progress' => 'float',
        'download_progress' => 'float',
        'upload_progress' => 'float',
        'uploaded_files' => 'array',
        'chunk_status' => 'array',
        'phases' => 'array',
        'force_download' => 'boolean',
        'archived_at' => 'datetime',
    ];

    /**
     * Grava o status de uma fase e persiste na hora (o painel faz polling).
     * Faz merge — mantém as outras fases intactas.
     */
    public function setPhase(string $phase, string $state, ?float $progress = null, ?string $message = null): void
    {
        $phases = $this->phases ?? [];
        $entry = ['state' => $state, 'at' => now()->toIso8601String()];
        if ($progress !== null) {
            $entry['progress'] = max(0.0, min(100.0, $progress));
        }
        if ($message !== null && $message !== '') {
            $entry['message'] = mb_substr($message, 0, 300);
        }
        $phases[$phase] = $entry;
        // grava só a coluna phases sem sujar outros atributos em edição
        $this->phases = $phases;
        $this->saveQuietly();
    }

    /** Semeia todas as fases como 'pending' (chamado no início do processamento). */
    public function initPhases(): void
    {
        $phases = [];
        foreach (self::PHASE_ORDER as $p) {
            $phases[$p] = ['state' => self::PHASE_PENDING, 'at' => now()->toIso8601String()];
        }
        $this->phases = $phases;
        $this->saveQuietly();
    }

    /** Estado atual de uma fase (ou 'pending'). */
    public function phaseState(string $phase): string
    {
        return (string) (($this->phases[$phase]['state'] ?? null) ?: self::PHASE_PENDING);
    }

    /** Marca como 'error' a fase que estava rodando (ou a primeira não-terminada). */
    public function failRunningPhase(?string $message = null): void
    {
        $terminal = [self::PHASE_OK, self::PHASE_SKIPPED, self::PHASE_PARTIAL];
        $target = null;
        foreach (self::PHASE_ORDER as $p) {
            if ($this->phaseState($p) === self::PHASE_RUNNING) {
                $target = $p;
                break;
            }
        }
        if ($target === null) {
            foreach (self::PHASE_ORDER as $p) {
                if (!in_array($this->phaseState($p), $terminal, true)) {
                    $target = $p;
                    break;
                }
            }
        }
        if ($target !== null) {
            $this->setPhase($target, self::PHASE_ERROR, null, $message);
        }
    }

    /** Marca a fase em andamento como 'deferred' (ex.: aguardando recursos). */
    public function deferRunningPhase(?string $message = null): void
    {
        $terminal = [self::PHASE_OK, self::PHASE_SKIPPED, self::PHASE_PARTIAL];
        foreach (self::PHASE_ORDER as $p) {
            $st = $this->phaseState($p);
            if ($st === self::PHASE_RUNNING || ($st !== self::PHASE_ERROR && !in_array($st, $terminal, true))) {
                $this->setPhase($p, self::PHASE_DEFERRED, null, $message);
                return;
            }
        }
    }
}
