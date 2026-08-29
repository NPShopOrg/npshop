<?php

namespace App\Services\Catalog;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Versionamento do cache do catálogo (hbindex).
 *
 * O catálogo é cacheado por 5 min em muitas variantes de chave (user/console/
 * modo/device/faixa-etária). Enumerar e apagar cada variante é inviável, então
 * embutimos ESTE contador na chave: um bump() torna TODAS as chaves antigas
 * inalcançáveis de uma vez, e elas expiram sozinhas pelo TTL.
 *
 * Fixado no store redis de propósito: comandos de console (ex.: storage:check)
 * trocam cache.default para 'array' em runtime; sem o pin, um bump disparado por
 * um observer dentro desses comandos iria pro store errado e o cache web (redis)
 * nunca seria invalidado.
 */
class CatalogCacheVersion
{
    private const KEY = 'hb_catalog_version';

    private static function store()
    {
        return Cache::store('redis');
    }

    /** Versão atual (inicializa em 1 se ausente). */
    public static function current(): int
    {
        $v = self::store()->get(self::KEY);
        if ($v === null) {
            self::store()->forever(self::KEY, 1);
            return 1;
        }

        return (int) $v;
    }

    /**
     * Invalida todo o cache do catálogo avançando a versão.
     * Nunca lança: invalidação de cache jamais deve derrubar a ingestão.
     */
    public static function bump(): void
    {
        try {
            if (self::store()->get(self::KEY) === null) {
                self::store()->forever(self::KEY, 1);
            }
            self::store()->increment(self::KEY);
        } catch (\Throwable $e) {
            Log::warning('catalog_cache_version_bump_failed', ['error' => $e->getMessage()]);
        }
    }
}
