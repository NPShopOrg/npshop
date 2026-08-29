<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;

abstract class ApiController extends Controller
{
    /**
     * Serializa um jogo para o app (shape consumido pelo Flutter).
     */
    protected function gameArray($g): array
    {
        return [
            'title_id' => strtoupper(trim((string) ($g->titleid ?? ''))),
            'title' => (string) ($g->title ?? $g->filename ?? $g->titleid ?? '—'),
            'console' => (string) ($g->console ?? 'Switch'),
            'image_url' => $g->image_url ?? null,
            'file_size' => (int) ($g->fileSize ?? 0),
        ];
    }

    /**
     * @param iterable<int,mixed> $games
     */
    protected function gameList($games): array
    {
        return collect($games)->map(fn ($g) => $this->gameArray($g))->values()->all();
    }
}
