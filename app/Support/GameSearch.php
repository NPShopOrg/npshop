<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/**
 * Normalização + tokenização de busca de jogos, COMPARTILHADA entre a busca do app
 * (GameController::applyAaaSearch) e a do site/pipeline (PipelineController::games).
 *
 * Existe porque as duas divergiram: o app quebra o termo em tokens (cada token
 * casa em AND), enquanto o pipeline fazia `title LIKE '%frase inteira%'`. Resultado:
 * "Digimon Time Stranger" achava no app e nao no pipeline, porque o titulo real e
 * "Digimon Story Time Stranger" — a frase inteira nao e substring, mas cada token e.
 * Centralizar aqui garante que os dois nunca mais tokenizem diferente.
 */
class GameSearch
{
    /** Expr SQL p/ normalizar coluna (case + accent insensitive). MySQL 8.0+. */
    public static function sqlNorm(string $colSql): string
    {
        return "LOWER(CONVERT($colSql USING utf8mb4)) COLLATE utf8mb4_0900_ai_ci";
    }

    /** Normaliza o termo: lower, sem acento, pontuação -> espaço, espaços colapsados. */
    public static function normalize(string $q): string
    {
        $q = trim($q);
        if ($q === '') return '';

        $q = mb_strtolower($q, 'UTF-8');

        if (class_exists(\Transliterator::class)) {
            $tr = \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC');
            if ($tr) {
                $q = $tr->transliterate($q);
            }
        } else {
            $q = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $q) ?: $q;
            $q = mb_strtolower($q, 'UTF-8');
        }

        $q = preg_replace('/[_\-]+/u', ' ', $q) ?? $q;
        $q = preg_replace('/[^\pL\pN\s]+/u', ' ', $q) ?? $q;
        $q = preg_replace('/\s+/u', ' ', $q) ?? $q;

        return trim($q);
    }

    /**
     * Tokeniza o termo JÁ normalizado. Mesmas regras dos dois lados:
     * - token vale se tem ≥2 chars, ou ≥4 chars hex (parece titleid);
     * - no máximo 5 tokens;
     * - se sobra nada mas o termo tem ≥2 chars, usa o termo inteiro como 1 token.
     *
     * @return string[]
     */
    public static function tokens(string $normalized): array
    {
        if ($normalized === '') return [];

        $raw = array_values(array_filter(explode(' ', $normalized), fn ($t) => $t !== ''));
        $tokens = [];
        foreach ($raw as $token) {
            $len = mb_strlen($token, 'UTF-8');
            $isLikelyTitleId = $len >= 4 && ctype_xdigit($token);
            if ($len >= 2 || $isLikelyTitleId) {
                $tokens[] = $token;
            }
        }
        $tokens = array_slice($tokens, 0, 5);

        if (!$tokens && mb_strlen($normalized, 'UTF-8') >= 2) {
            $tokens = [$normalized];
        }

        return $tokens;
    }

    /**
     * WHERE por tokens (AND) pra uma query RAW — cada token precisa casar em
     * title OU titleid (OU filename). Devolve ['sql', [params]] SEM a keyword WHERE;
     * ['', []] quando não há termo ou é curto demais (evita full scan).
     *
     * @param string $alias alias da tabela `games` na query (ex.: 'g')
     * @return array{0:string,1:array<int,string>}
     */
    public static function rawTokenWhere(string $searchRaw, string $alias): array
    {
        $tokens = self::tokens(self::normalize($searchRaw));
        if (!$tokens) {
            return ['', []];
        }

        $titleN = self::sqlNorm("{$alias}.title");
        $tidN   = self::sqlNorm("{$alias}.titleid");
        $hasFilename = Schema::hasColumn('games', 'filename');
        $fileN  = $hasFilename ? self::sqlNorm("{$alias}.filename") : null;

        $clauses = [];
        $params = [];
        foreach ($tokens as $t) {
            $like = '%' . str_replace('%', '\\%', $t) . '%';
            $or = "{$titleN} LIKE ? OR {$tidN} LIKE ?";
            $params[] = $like;
            $params[] = $like;
            if ($fileN !== null) {
                $or .= " OR {$fileN} LIKE ?";
                $params[] = $like;
            }
            $clauses[] = "({$or})";
        }

        return ['(' . implode(' AND ', $clauses) . ')', $params];
    }

    /**
     * Aplica a busca por tokens (AND) a um Eloquent/Query Builder — cada token casa
     * em title OU titleid (OU filename OU as colunas extras passadas). Mesmíssima
     * tokenização de rawTokenWhere/applyAaaSearch. Para as telas web do catálogo
     * (GameShareController) que faziam `title LIKE '%frase inteira%'` e perdiam
     * "Digimon Time Stranger" (falta "Story" no meio).
     *
     * @param \Illuminate\Contracts\Database\Query\Builder $query
     * @param string[] $extraColumns colunas SQL adicionais a casar por token (ex.: 'game_shares.description')
     */
    public static function applyToBuilder($query, string $searchRaw, array $extraColumns = []): void
    {
        $tokens = self::tokens(self::normalize($searchRaw));
        if (!$tokens) {
            return;
        }

        $cols = ['games.title', 'games.titleid'];
        if (Schema::hasColumn('games', 'filename')) {
            $cols[] = 'games.filename';
        }
        foreach ($extraColumns as $c) {
            $cols[] = $c;
        }
        $normCols = array_map(fn ($c) => self::sqlNorm($c), $cols);

        foreach ($tokens as $t) {
            $like = '%' . str_replace('%', '\\%', $t) . '%';
            $query->where(function ($sub) use ($normCols, $like) {
                foreach ($normCols as $i => $nc) {
                    $i === 0
                        ? $sub->whereRaw("{$nc} LIKE ?", [$like])
                        : $sub->orWhereRaw("{$nc} LIKE ?", [$like]);
                }
            });
        }
    }
}
