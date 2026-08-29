<?php

namespace App\Http\Controllers;

use App\Models\Save;
use App\Services\Storage\B2StorageProvider;
use App\Services\Storage\GoogleDriveProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * NPHome — "Pokémon Home" do NPShop, por-usuário, atrelado à conta.
 * MVP: importa um save LEGÍVEL (JKSV do Drive do user) → o engine sidecar
 * (server-side, isolado) extrai os mons → guarda cada um no B2 por-user + índice
 * em home_pokemon. Opera SÓ sobre saves legíveis, nunca o cloud save cifrado (OLSC).
 */
class HomeController extends Controller
{
    public function __construct(
        private GoogleDriveProvider $gdrive,
        private B2StorageProvider $b2,
    ) {
        $this->middleware('auth');
        // Acesso restrito enquanto o NPHome está sendo lapidado: só os uids da
        // allowlist (dono = 4809). 404 (não 403) p/ esconder que o recurso existe.
        // Lista vazia = liberado geral.
        $this->middleware(function ($request, $next) {
            $allowed = (array) config('services.nphome.allowed_uids', []);
            if (!empty($allowed) && !in_array((int) optional($request->user())->id, $allowed, true)) {
                abort(404);
            }
            return $next($request);
        });
    }

    private function engine(): string
    {
        return rtrim((string) (config('services.nphome.engine_url') ?: env('NPHOME_ENGINE_URL', 'http://127.0.0.1:8791')), '/');
    }

    // Títulos suportados pelo engine → nome + formato do PKM (pk8=SwSh, pk9=SV).
    // A crypto do save é a mesma (SwishCrypto); só muda a classe do mon.
    private const TITLES = [
        '0100ABF008968000' => ['name' => 'Pokémon Sword',   'format' => 'pk8'],
        '01008DB008C2C000' => ['name' => 'Pokémon Shield',  'format' => 'pk8'],
        '0100A3D008C5C000' => ['name' => 'Pokémon Scarlet', 'format' => 'pk9'],
        '01008F6008C5E000' => ['name' => 'Pokémon Violet',  'format' => 'pk9'],
        '010003F003A34000' => ['name' => "Pokémon Let's Go Pikachu", 'format' => 'pb7'],
        '0100187003A36000' => ['name' => "Pokémon Let's Go Eevee",   'format' => 'pb7'],
        '01001F5010DFA000' => ['name' => 'Pokémon Legends: Arceus',   'format' => 'pa8'],
        '0100000011D90000' => ['name' => 'Pokémon Brilliant Diamond', 'format' => 'pb8'],
        '010018E011D92000' => ['name' => 'Pokémon Shining Pearl',     'format' => 'pb8'],
        '0100F43008C44000' => ['name' => 'Pokémon Legends: Z-A',      'format' => 'pa9'],
    ];

    // Mascote (dexNum) por título — ícone do jogo nas telas (sprite PokéAPI).
    private const MASCOTS = [
        '0100ABF008968000' => 888,   // Sword = Zacian
        '01008DB008C2C000' => 889,   // Shield = Zamazenta
        '0100A3D008C5C000' => 1007,  // Scarlet = Koraidon
        '01008F6008C5E000' => 1008,  // Violet = Miraidon
        '010003F003A34000' => 25,    // Let's Go Pikachu
        '0100187003A36000' => 133,   // Let's Go Eevee
        '01001F5010DFA000' => 493,   // Legends Arceus = Arceus
        '0100000011D90000' => 483,   // Brilliant Diamond = Dialga
        '010018E011D92000' => 484,   // Shining Pearl = Palkia
        '0100F43008C44000' => 718,   // Legends Z-A = Zygarde
    ];

    /** Formato do PKM (pk8/pk9) para um titleid; default pk8. */
    private function formatFor(string $tid): string
    {
        return self::TITLES[strtoupper($tid)]['format'] ?? 'pk8';
    }

    // Maior national dex que cada jogo REPRESENTA (PersonalTable). Espécie acima disso
    // não existe no jogo → export cross-gen inválido. Let's Go é set especial (1-151 +
    // Meltan/Melmetal 808/809), não range.
    private const GAME_MAX_DEX = ['pk8' => 898, 'pk9' => 1025, 'pa8' => 905, 'pa9' => 1025, 'pb8' => 493];

    /**
     * Documento de legalidade (conceito softwareAppearIds do Pokémon HOME):
     * games[fmt] = national dex das espécies que existem no jogo; regional_formes
     * = { dex: { forme: sabor } } + regional_support = { sabor: [fmt...] } gateiam
     * formas regionais (Alola/Galar/Hisui/Paldea). Fonte: nphome_legality.json
     * (PokéAPI + estáticos + pokemon-species-data p/ formas). Bump a chave ao regerar.
     */
    private function legalityData(): array
    {
        return cache()->rememberForever('nphome:legality:v2', function () {
            $p = resource_path('data/nphome_legality.json');
            $j = is_file($p) ? json_decode((string) file_get_contents($p), true) : null;
            return is_array($j) ? $j : [];
        });
    }

    private function legalitySets(): array
    {
        return $this->legalityData()['games'] ?? [];
    }

    /** A espécie+forma pode existir legalmente no jogo alvo? (guard do export cross-gen) */
    private function speciesValidFor(string $fmt, int $dex, int $forme = 0): bool
    {
        if ($dex < 1) return false;
        $sets = $this->legalitySets();
        // 1) nível de espécie
        if (!empty($sets[$fmt])) {
            static $flip = [];
            if (!isset($flip[$fmt])) $flip[$fmt] = array_flip($sets[$fmt]);
            if (!isset($flip[$fmt][$dex])) return false;
        } else {
            // fallback heurístico se a tabela faltar
            $ok = $fmt === 'pb7' ? ($dex <= 151 || $dex === 808 || $dex === 809)
                                 : $dex <= (self::GAME_MAX_DEX[$fmt] ?? 1025);
            if (!$ok) return false;
        }
        // 2) nível de forma: forma regional só vale nos jogos que suportam aquele sabor
        if ($forme > 0) {
            $data = $this->legalityData();
            $flavor = $data['regional_formes'][$dex][$forme] ?? null;
            if ($flavor !== null && !in_array($fmt, $data['regional_support'][$flavor] ?? [], true)) {
                return false;
            }
        }
        return true;
    }

    /** GET /nphome — a superfície web (boxes + import). */
    public function index(Request $r)
    {
        $uid = (int) $r->user()->id;

        // stages (snapshots) do user — mais recente primeiro.
        $stages = DB::table('home_stages')->where('user_id', $uid)
            ->orderByDesc('taken_at')->orderByDesc('id')
            ->get(['id', 'title_id', 'format', 'taken_at', 'mon_count', 'created_at'])
            ->map(fn ($s) => (object) array_merge((array) $s, [
                'game' => self::TITLES[strtoupper($s->title_id)]['name'] ?? $s->title_id,
            ]));

        // imported: um registro por JOGO (título) com o snapshot mais recente.
        $imported = $stages->groupBy(fn ($s) => strtoupper($s->title_id))->map(function ($grp) {
            $latest = $grp->first();
            return (object) [
                'snapshots' => $grp->count(),
                'latest_stage_id' => $latest->id,
                'latest_at' => $latest->taken_at,
                'mon_count' => $latest->mon_count,
            ];
        });

        // títulos que o user TEM save legível (google) — habilita/graya no grid.
        $savesTitles = DB::table('saves')->where('user_id', $uid)
            ->where('storage_provider', 'google')->whereNotNull('gdrive_file_id')
            ->whereIn(DB::raw('UPPER(title_id)'), array_keys(self::TITLES))
            ->select(DB::raw('UPPER(title_id) as t'))->distinct()->pluck('t')->all();

        // catálogo COMPLETO de jogos suportados (grid). Sem save = grayed/disabled.
        $catalog = collect(self::TITLES)->map(function ($info, $tid) use ($imported, $savesTitles) {
            $t = strtoupper($tid);
            $imp = $imported->get($t);
            return (object) [
                'titleid' => $t,
                'name' => $info['name'],
                'format' => $info['format'],
                'mascot' => self::MASCOTS[$t] ?? null,
                'hasSave' => in_array($t, $savesTitles, true),
                'imported' => (bool) $imp,
                'snapshots' => $imp->snapshots ?? 0,
                'mon_count' => $imp->mon_count ?? 0,
                'latest_stage_id' => $imp->latest_stage_id ?? null,
                'latest_at' => $imp->latest_at ?? null,
            ];
        })->values();
        // NB: mantém a ordem canônica de self::TITLES (pares lado a lado: Sword/Shield,
        // Scarlet/Violet, LGP/LGE, BD/SP…) — sem re-ordenar por recência.

        // jogo selecionado (?game=) ou o importado MAIS RECENTE; box = snapshot recente.
        $selGame = strtoupper((string) $r->query('game', ''));
        $selectedGame = $catalog->firstWhere('titleid', $selGame);
        if (!$selectedGame || !$selectedGame->imported) {
            $recentTid = $imported->sortByDesc(fn ($x) => (string) $x->latest_at)->keys()->first();
            $selectedGame = $recentTid ? $catalog->firstWhere('titleid', $recentTid) : null;
        }
        $selected = ($selectedGame && $selectedGame->imported) ? $stages->firstWhere('id', $selectedGame->latest_stage_id) : null;

        $mons = collect();
        if ($selected) {
            $mons = DB::table('home_pokemon')->where('user_id', $uid)->where('stage_id', $selected->id)
                ->orderBy('box')->orderBy('slot')
                ->get(['id', 'stage_id', 'box', 'slot', 'format', 'origin_titleid', 'ec', 'pid', 'dex_num', 'forme_num', 'nickname', 'level', 'is_shiny']);
        }

        // POKÉDEX: dataset estático de nomes + pré-evolução (resources/data/nphome_pokedex.json).
        $dexData = \Illuminate\Support\Facades\Cache::rememberForever('nphome:dexdata', function () {
            $p = resource_path('data/nphome_pokedex.json');
            return is_file($p) ? (json_decode(file_get_contents($p), true) ?: []) : [];
        });
        $dexNames = $dexData['names'] ?? [];
        $preevo = $dexData['preevo'] ?? [];

        // representante por ESPÉCIE (prefere shiny, senão o mais recente) — pro modal/export.
        $repByDex = [];
        foreach (DB::table('home_pokemon as hp')->join('home_stages as s', 's.id', '=', 'hp.stage_id')
            ->where('hp.user_id', $uid)
            ->orderByDesc('hp.is_shiny')->orderByDesc('s.taken_at')->orderByDesc('hp.id')
            ->get(['hp.id', 'hp.dex_num', 'hp.format', 'hp.ec', 'hp.level', 'hp.is_shiny', 'hp.nickname']) as $m) {
            $d = (int) $m->dex_num;
            if ($d > 0 && !isset($repByDex[$d])) $repByDex[$d] = $m;
        }
        ksort($repByDex);

        // Pokédex REAL: union das espécies CAPTURADAS lidas do Zukan de cada save (inclui
        // evoluídos/liberados que já não estão na box). Fonte de verdade da completude.
        $caughtReal = [];
        foreach (DB::table('home_stages')->where('user_id', $uid)->whereNotNull('caught_json')->pluck('caught_json') as $cj) {
            foreach (json_decode($cj, true) ?: [] as $d) { if ($d > 0) $caughtReal[(int) $d] = true; }
        }

        // Só CONFIRMADO: storage (você tem o mon) + capturado REAL do Zukan. Sem estimativa
        // (pré-evolução inferida foi removida a pedido do dono — Pokédex de jogo sem Zukan lido
        // ainda mostra só o storage). $preevo do dataset fica sem uso (mantido só p/ nomes).

        // histórico de exports (saves gerados no Drive) — consultável na NPHome.
        $exports = DB::table('home_exports')->where('user_id', $uid)
            ->orderByDesc('id')->limit(20)
            ->get(['id', 'target_titleid', 'format', 'save_id', 'count', 'summary', 'status', 'created_at'])
            ->map(fn ($e) => (object) array_merge((array) $e, [
                'game' => self::TITLES[strtoupper($e->target_titleid)]['name'] ?? $e->target_titleid,
            ]));

        return view('nphome.index', [
            'catalog' => $catalog,
            'selectedGame' => $selectedGame,
            'selected' => $selected,
            'boxes' => $mons->groupBy('box'),
            'total' => $mons->count(),
            'repByDex' => $repByDex,
            'caughtReal' => $caughtReal,
            'dexNames' => $dexNames,
            'dexMax' => 1025,
            'nphLegality' => $this->legalityData(),
            'exports' => $exports,
        ]);
    }

    /**
     * POST /nphome/export { id | ids[], target_titleid, box, slot } — injeta 1..N mons
     * do Home em slots sequenciais do save do título alvo e SOBE como save NOVO no Drive
     * do user (convenção NPShop, listável/restaurável pelo console). Registra o histórico
     * consultável na NPHome. Não sobrescreve saves existentes: gera um backup datado.
     */
    public function export(Request $r)
    {
        $uid = (int) $r->user()->id;
        $data = $r->validate([
            'id' => ['nullable', 'integer'],
            'ids' => ['nullable', 'array', 'max:30'],
            'ids.*' => ['integer'],
            'target_titleid' => ['required', 'string', 'size:16'],
            'box' => ['nullable', 'integer', 'min:0', 'max:31'],
            'slot' => ['nullable', 'integer', 'min:0', 'max:29'],
            'auto' => ['nullable', 'boolean'],
        ]);
        $tid = strtoupper($data['target_titleid']);
        $fmt = $this->formatFor($tid);

        // Export (write) suportado: SwSh/SV/Legends Arceus/Z-A (SCBlock), Let's Go (gen7b)
        // e BDSP (gen8bs). Toda a lineup mainline agora exporta.
        if (!in_array($fmt, ['pk8', 'pk9', 'pa8', 'pa9', 'pb7', 'pb8'], true)) {
            return response()->json(['ok' => false, 'error' => 'Exportar para este jogo ainda não está disponível (em breve).'], 422);
        }

        // 1..30 mons (multi-seleção) ou 1 (id). Mantém a ordem escolhida.
        $ids = !empty($data['ids']) ? array_map('intval', $data['ids']) : (isset($data['id']) ? [(int) $data['id']] : []);
        $ids = array_values(array_unique(array_filter($ids)));
        if (empty($ids)) return response()->json(['ok' => false, 'error' => 'Nenhum Pokémon selecionado.'], 422);

        $rows = DB::table('home_pokemon')->where('user_id', $uid)->whereIn('id', $ids)->get()->keyBy('id');
        if ($rows->isEmpty()) return response()->json(['ok' => false, 'error' => 'Pokémon não encontrado(s) no seu Home.'], 404);
        // Cross-gen suportado: o engine converte o record (toPCBytes) p/ o formato do jogo alvo.
        // GUARD: a espécie precisa EXISTIR no jogo destino (ex.: nada >151 em Let's Go, exceto
        // Meltan/Melmetal). Sem isso, criaria save inválido.
        $invalid = [];
        foreach ($rows as $row) {
            if (!$this->speciesValidFor($fmt, (int) $row->dex_num, (int) ($row->forme_num ?? 0))) $invalid[] = (int) $row->dex_num;
        }
        if (!empty($invalid)) {
            $gameName = self::TITLES[$tid]['name'] ?? $tid;
            return response()->json(['ok' => false, 'error' => 'Espécie(s) que não existem em ' . $gameName
                . ' (dex ' . implode(', ', array_values(array_unique($invalid))) . '). Escolha um jogo destino compatível.'], 422);
        }

        // Base do export = o save REAL do usuário, NUNCA um export NPHome anterior — senão
        // encadearia (mons acumulam + qualquer mon inválido de export passado se propaga).
        // Entre os reais, o maior (evita stubs), depois o mais novo. Fallback: qualquer um.
        $baseQ = Save::where('user_id', $uid)->whereRaw('UPPER(title_id) = ?', [$tid])
            ->where('storage_provider', 'google')->whereNotNull('gdrive_file_id');
        $save = (clone $baseQ)
            ->whereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(parsed_stats, '$.nphome')), 'false') <> 'true'")
            ->orderByDesc('size_bytes')->orderByDesc('id')->first()
            ?? (clone $baseQ)->orderByDesc('size_bytes')->orderByDesc('id')->first();
        if (!$save) return response()->json(['ok' => false, 'error' => 'Nenhum save legível do título alvo.'], 404);

        $tmpZip = tempnam(sys_get_temp_dir(), 'nphx_');
        try {
            $stream = $this->gdrive->getFileStream($r->user(), $save->gdrive_file_id);
            if (!$stream) return response()->json(['ok' => false, 'error' => 'Falha ao baixar o save.'], 502);
            $fh = fopen($tmpZip, 'w'); stream_copy_to_stream($stream, $fh); fclose($fh);

            // container: JKSV-zip (SwSh/SV = 'main'; BDSP/outros = arquivo com outro nome) ou
            // save CRU (LGPE = não-zip). Guarda $saveName p/ repackar sob o MESMO nome.
            $zip = new \ZipArchive();
            $isZip = $zip->open($tmpZip) === true;
            $saveName = 'main';
            if ($isZip) {
                $main = $zip->getFromName('main');
                if ($main === false) {
                    // ex.: BDSP/Shining Pearl — o arquivo interno não se chama 'main'. Maior não-meta.
                    $best = null; $bestSize = -1;
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $st = $zip->statIndex($i); $nm = $st['name'] ?? '';
                        if (str_starts_with($nm, '.') || stripos($nm, 'backup') !== false || in_array(strtolower($nm), ['icon.jpg', 'poke_trade'], true)) continue;
                        if (($st['size'] ?? 0) > $bestSize) { $bestSize = $st['size']; $best = $nm; }
                    }
                    if ($best !== null) { $main = $zip->getFromName($best); $saveName = $best; }
                }
                $zip->close();
                if ($main === false) return response()->json(['ok' => false, 'error' => 'Arquivo de save não encontrado no ZIP.'], 422);
            } else {
                $main = file_get_contents($tmpZip);
                if ($main === false || $main === '') return response()->json(['ok' => false, 'error' => 'Save inválido.'], 422);
            }
            $origLen = strlen($main);

            // ---- AUTO-SLOT: nunca sobrescrever um Pokémon existente ---------------------
            // Lê o save alvo, coleta os slots OCUPADOS e, por padrão (auto), escolhe o 1º
            // BOX totalmente vazio (fallback: 1º slot livre) e SEMPRE pula ocupados ao
            // avançar. Modo manual (auto=false) usa box/slot como ponto de partida, mas
            // ainda pula ocupados. LGPE (pb7) appenda no pool (engine devolve a posição
            // real) → dispensa a varredura.
            $perBox   = $fmt === 'pb7' ? 25 : 30;
            $maxSlots = $fmt === 'pb7' ? 1000 : ($fmt === 'pb8' ? 1200 : 960);
            $numBoxes = intdiv($maxSlots, $perBox);
            $auto     = $r->boolean('auto', true);

            $occupied = [];
            if ($fmt !== 'pb7') {
                $rs = Http::timeout(60)->withBody($main, 'application/octet-stream')
                    ->post($this->engine() . '/read-save?format=' . $fmt);
                foreach (($rs->successful() ? ($rs->json('mons') ?? []) : []) as $m) {
                    $occupied[((int) ($m['box'] ?? 0)) * $perBox + ((int) ($m['slot'] ?? 0))] = true;
                }
            }

            if ($auto && $fmt !== 'pb7') {
                $cursor = null;                       // 1º box 100% vazio
                for ($b = 0; $b < $numBoxes; $b++) {
                    $free = true;
                    for ($s = 0; $s < $perBox; $s++) { if (isset($occupied[$b * $perBox + $s])) { $free = false; break; } }
                    if ($free) { $cursor = $b * $perBox; break; }
                }
                if ($cursor === null) {               // sem box vazio → 1º slot livre
                    $cursor = 0; while ($cursor < $maxSlots && isset($occupied[$cursor])) $cursor++;
                }
            } else {
                $cursor = ((int) ($data['box'] ?? 0)) * $perBox + ((int) ($data['slot'] ?? 0));
            }

            $injected = [];
            foreach ($ids as $mid) {
                $mon = $rows->get($mid);
                if (!$mon) continue;
                if ($fmt !== 'pb7') {
                    while ($cursor < $maxSlots && isset($occupied[$cursor])) $cursor++; // nunca sobrescreve
                    if ($cursor >= $maxSlots) break;                                    // save cheio
                }
                $box = intdiv($cursor, $perBox); $slot = $cursor % $perBox;
                $raw = $this->b2->readFile($mon->b2_key, 4096);
                if (!$raw) { if ($fmt !== 'pb7') { $occupied[$cursor] = true; $cursor++; } continue; }
                $resp = Http::timeout(60)->post($this->engine() . '/write-save', [
                    'saveB64' => base64_encode($main), 'monB64' => base64_encode($raw),
                    'box' => $box, 'slot' => $slot, 'format' => $fmt,
                    'srcFormat' => strtolower((string) $mon->format),
                ]);
                if (!$resp->successful() || !$resp->json('ok')) {
                    return response()->json(['ok' => false, 'error' => 'Engine falhou: ' . $resp->json('error', 'erro')], 422);
                }
                $main = base64_decode($resp->json('saveB64'), true);
                if ($main === false || strlen($main) !== $origLen) {
                    return response()->json(['ok' => false, 'error' => 'Save modificado inválido.'], 500);
                }
                // posição REAL (LGPE appenda no pool; SCBlock usa a pedida)
                $pBox = $resp->json('box'); $pSlot = $resp->json('slot');
                $realBox = is_null($pBox) ? $box : (int) $pBox; $realSlot = is_null($pSlot) ? $slot : (int) $pSlot;
                $injected[] = ['mon' => $mon, 'box' => $realBox, 'slot' => $realSlot];
                $occupied[$realBox * $perBox + $realSlot] = true;   // marca p/ o próximo mon
                if ($fmt !== 'pb7') $cursor++;
            }
            if (empty($injected)) return response()->json(['ok' => false, 'error' => 'Nada foi injetado.'], 500);

            // repack: JKSV-zip substitui 'main' (mantém .save_meta/icon); cru = bytes diretos.
            if ($isZip) {
                $outZip = tempnam(sys_get_temp_dir(), 'nphxout_');
                copy($tmpZip, $outZip);
                $z2 = new \ZipArchive();
                $z2->open($outZip);
                $z2->deleteName($saveName);
                $z2->addFromString($saveName, $main);
                $z2->close();
                $bytes = file_get_contents($outZip);
                @unlink($outZip);
            } else {
                $bytes = $main;
            }
            if ($bytes === false || $bytes === '') {
                return response()->json(['ok' => false, 'error' => 'Falha ao montar o save.'], 500);
            }

            return $this->publishExport($r, $tid, $save, $bytes, $injected);
        } finally {
            @unlink($tmpZip);
        }
    }

    /**
     * Sobe o save gerado no Drive do user (convenção NPShop), cria a linha em `saves`
     * (listável/restaurável pelo console) e registra o histórico consultável na NPHome.
     * `$injected` = lista de ['mon'=>row, 'box'=>int, 'slot'=>int] (multi-ready).
     */
    private function publishExport(Request $r, string $tid, Save $source, string $bytes, array $injected)
    {
        $uid = (int) $r->user()->id;
        $fmt = $this->formatFor($tid);
        $gameName = self::TITLES[$tid]['name'] ?? ($source->game_name ?: $tid);
        $size = strlen($bytes);
        $sha = hash('sha256', $bytes);

        // resumo humano p/ o histórico + rótulo do save
        $names = array_map(fn ($x) => ($x['mon']->nickname ?: ('#' . $x['mon']->dex_num)), $injected);
        $summary = count($injected) === 1
            ? '+' . $names[0] . ' → Box ' . ($injected[0]['box'] + 1) . '/Slot ' . ($injected[0]['slot'] + 1)
            : '+' . count($injected) . ' Pokémon (' . implode(', ', array_slice($names, 0, 3)) . (count($names) > 3 ? '…' : '') . ')';

        // rótulo curto de RASTREABILIDADE p/ a tela de restore do NRO (nome de espécie
        // > apelido); vira o campo `note` do backup, exibido na lista de restore.
        $dexNames = \Illuminate\Support\Facades\Cache::rememberForever('nphome:dexdata', function () {
            $p = resource_path('data/nphome_pokedex.json');
            return is_file($p) ? (json_decode(file_get_contents($p), true) ?: []) : [];
        })['names'] ?? [];
        $spNames = array_map(function ($x) use ($dexNames) {
            $d = (int) $x['mon']->dex_num;
            return $dexNames[$d] ?? $dexNames[(string) $d] ?? ($x['mon']->nickname ?: ('#' . $d));
        }, $injected);
        $note = 'NPHome: +' . (count($spNames) <= 3
            ? implode(' +', $spNames)
            : implode(' +', array_slice($spNames, 0, 2)) . ' +' . (count($spNames) - 2));

        // header do histórico primeiro (o id entra no rótulo do save)
        $exportId = DB::table('home_exports')->insertGetId([
            'user_id' => $uid, 'target_titleid' => $tid, 'format' => $fmt,
            'count' => count($injected), 'summary' => $summary, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // upload pro Drive do user (convenção NPShop: NPShop/Saves/users/{uid}/{TID}/{Ymd_His})
        $ts = now();
        $stamp = $ts->format('Ymd_His');
        $filename = 'NPHOME_' . $tid . '_' . $stamp . '.zip';
        $segments = ['NPShop', 'Saves', 'users', (string) $uid, $tid, $stamp];
        $drive = $this->gdrive->uploadBytesForUser($r->user(), $bytes, $filename, 'application/zip', $segments);
        if (!$drive || empty($drive['id'])) {
            DB::table('home_exports')->where('id', $exportId)->update(['status' => 'failed', 'updated_at' => now()]);
            return response()->json(['ok' => false, 'error' => 'Falha ao enviar o save pro seu Drive.'], 502);
        }
        $cloudPath = implode('/', array_merge($segments, [$filename]));

        // linha em `saves` — herda os campos técnicos (.save_meta) do save de origem
        $newSave = Save::create([
            'user_id' => $uid, 'device_id' => $source->device_id,
            'title_id' => $tid, 'slot_name' => $source->slot_name,
            'game_name' => $gameName . ' · NPHome #' . $exportId,
            'path' => sprintf('users/%d/%s/%s/%s', $uid, $tid, $stamp, $filename),
            'gdrive_file_id' => $drive['id'], 'gdrive_path' => $cloudPath, 'storage_provider' => 'google',
            'size_bytes' => $size, 'sha256' => $sha, 'content_type' => 'application/zip',
            'save_data_size' => $source->save_data_size, 'journal_size' => $source->journal_size,
            'save_data_type' => $source->save_data_type, 'save_data_rank' => $source->save_data_rank,
            'save_data_index' => $source->save_data_index, 'owner_id' => $source->owner_id,
            'save_space_id' => $source->save_space_id, 'save_revision' => $source->save_revision,
            'save_timestamp' => $source->save_timestamp,
            // marca NPHome (p/ blindar da retenção no futuro + telas)
            'parsed_stats' => ['nphome' => true, 'export_id' => $exportId, 'note' => $note],
        ]);

        // fecha o header + grava os items
        DB::table('home_exports')->where('id', $exportId)->update([
            'save_id' => $newSave->id, 'gdrive_file_id' => $drive['id'], 'status' => 'done', 'updated_at' => now(),
        ]);
        foreach ($injected as $x) {
            DB::table('home_export_items')->insert([
                'export_id' => $exportId, 'home_pokemon_id' => $x['mon']->id,
                'dex_num' => $x['mon']->dex_num, 'forme_num' => $x['mon']->forme_num ?? 0,
                'nickname' => $x['mon']->nickname, 'level' => $x['mon']->level,
                'is_shiny' => (bool) $x['mon']->is_shiny, 'box' => $x['box'], 'slot' => $x['slot'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return response()->json([
            'ok' => true, 'export_id' => $exportId, 'save_id' => $newSave->id,
            'game_name' => $newSave->game_name, 'summary' => $summary,
            'message' => 'Save enviado pro seu Drive! Abra a NPShop no console e restaure em ' . $gameName . '.',
        ]);
    }

    /** GET /nphome/box (JSON) — lista a coleção do usuário (agrupada por box). */
    public function box(Request $r): JsonResponse
    {
        $uid = (int) $r->user()->id;
        $mons = DB::table('home_pokemon')->where('user_id', $uid)
            ->orderBy('box')->orderBy('slot')
            ->get(['id', 'box', 'slot', 'format', 'origin_titleid', 'dex_num', 'forme_num', 'nickname', 'level', 'is_shiny', 'gender']);
        return response()->json([
            'ok' => true,
            'total' => $mons->count(),
            'boxes' => $mons->groupBy('box'),
        ]);
    }

    /**
     * Baixa o save JKSV do Drive e devolve os bytes do 'main' (ou o maior arquivo
     * não-meta). null em falha. Reaproveitado pelo import de stages.
     */
    private function fetchMainFromSave($user, Save $save): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nphm_');
        try {
            $stream = $this->gdrive->getFileStream($user, $save->gdrive_file_id);
            if (!$stream) return null;
            $fh = fopen($tmp, 'w'); stream_copy_to_stream($stream, $fh); fclose($fh);
            $zip = new \ZipArchive();
            if ($zip->open($tmp) !== true) {
                // não é ZIP — save cru (ex.: LGPE savedata.bin de 1MB)
                $raw = file_get_contents($tmp);
                return ($raw === false || $raw === '') ? null : $raw;
            }
            $main = $zip->getFromName('main');
            if ($main === false) {
                $best = null; $bestSize = -1;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $st = $zip->statIndex($i); $nm = $st['name'] ?? '';
                    if (str_starts_with($nm, '.') || stripos($nm, 'backup') !== false || in_array(strtolower($nm), ['icon.jpg', 'poke_trade'], true)) continue;
                    if (($st['size'] ?? 0) > $bestSize) { $bestSize = $st['size']; $best = $nm; }
                }
                if ($best) $main = $zip->getFromName($best);
            }
            $zip->close();
            return $main === false ? null : $main;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * POST /nphome/import-all { titleid } — importa TODOS os saves legíveis do título,
     * cada um como um STAGE datado (snapshot). O user fica com o histórico, não só o
     * último. O mesmo indivíduo é casado por EC nas telas (timeline).
     */
    public function importAll(Request $r): JsonResponse
    {
        $data = $r->validate(['titleid' => ['required', 'string', 'size:16']]);
        $res = $this->importTitle($r->user(), strtoupper($data['titleid']));
        if (isset($res['error'])) return response()->json(['ok' => false, 'error' => $res['error']], 404);
        return response()->json(array_merge(['ok' => true], $res));
    }

    /**
     * POST /nphome/sync — UM botão: varre TODOS os saves do user (dos títulos suportados)
     * e importa cada um como snapshot. 1ª vez pode demorar (baixa cada save 1x); depois é
     * rápido (dedupe por source_save_id).
     */
    public function syncAll(Request $r): JsonResponse
    {
        @set_time_limit(600);
        $uid = (int) $r->user()->id;

        // Cache de assinatura: se os saves suportados do user não mudaram desde a última
        // sync, retorna na hora (sem re-escanear/baixar). `force=1` ignora o cache.
        $agg = DB::table('saves')->where('user_id', $uid)
            ->where('storage_provider', 'google')->whereNotNull('gdrive_file_id')
            ->whereIn(DB::raw('UPPER(title_id)'), array_keys(self::TITLES))
            ->selectRaw("COUNT(*) c, COALESCE(MAX(updated_at), '') mu, COALESCE(MAX(id), '') mi")->first();
        $signature = md5(($agg->c ?? 0) . '|' . ($agg->mu ?? '') . '|' . ($agg->mi ?? ''));
        $cacheKey = "nphome:sync_sig:{$uid}";
        if (!$r->boolean('force') && \Illuminate\Support\Facades\Cache::get($cacheKey) === $signature) {
            return response()->json(['ok' => true, 'cached' => true, 'titles' => 0, 'games_new' => 0,
                'stages_new' => 0, 'mons' => 0, 'message' => 'Tudo já estava sincronizado (nada mudou).']);
        }

        $titles = DB::table('saves')->where('user_id', $uid)
            ->where('storage_provider', 'google')->whereNotNull('gdrive_file_id')
            ->whereIn(DB::raw('UPPER(title_id)'), array_keys(self::TITLES))
            ->select(DB::raw('UPPER(title_id) as t'))->distinct()->pluck('t')->all();
        if (empty($titles)) {
            return response()->json(['ok' => true, 'titles' => 0, 'games_new' => 0, 'stages_new' => 0, 'mons' => 0,
                'message' => 'Nenhum save de jogo suportado encontrado no seu Drive.']);
        }
        $stagesNew = 0; $mons = 0; $gamesNew = 0;
        foreach ($titles as $tid) {
            $res = $this->importTitle($r->user(), $tid);
            $stagesNew += $res['stages_new'] ?? 0;
            $mons += $res['mons'] ?? 0;
            if (($res['stages_new'] ?? 0) > 0) $gamesNew++;
        }
        // guarda a assinatura: próxima sync sem mudanças bate no cache.
        \Illuminate\Support\Facades\Cache::put($cacheKey, $signature, now()->addDays(30));
        return response()->json([
            'ok' => true, 'titles' => count($titles), 'games_new' => $gamesNew,
            'stages_new' => $stagesNew, 'mons' => $mons,
            'message' => $stagesNew > 0 ? "{$stagesNew} snapshot(s) · {$mons} Pokémon" : 'Tudo já estava sincronizado.',
        ]);
    }

    /**
     * Importa todos os saves google de UM título como snapshots. Núcleo reutilizado
     * por importAll (1 jogo) e syncAll (todos). Devolve contadores (ou ['error'=>...]).
     */
    private function importTitle(\App\Models\User $user, string $tid): array
    {
        $uid = (int) $user->id;
        $fmt = $this->formatFor($tid);

        $saves = Save::where('user_id', $uid)->whereRaw('UPPER(title_id) = ?', [$tid])
            ->where('storage_provider', 'google')->whereNotNull('gdrive_file_id')
            ->orderBy('save_timestamp')->orderBy('created_at')->get();
        if ($saves->isEmpty()) {
            return ['error' => 'Nenhum save legível (JKSV/Drive) deste título.'];
        }

        $cap = 25; // teto por request (síncrono); fila fica p/ depois
        $stagesNew = 0; $stagesSkipped = 0; $totalMons = 0; $processed = 0; $errors = 0;
        $seen = [];
        foreach ($saves as $save) {
            if (DB::table('home_stages')->where('user_id', $uid)->where('source_save_id', $save->id)->exists()) {
                $stagesSkipped++; continue;
            }
            if ($processed >= $cap) break;
            $processed++;

            try {
                $main = $this->fetchMainFromSave($user, $save);
                if (!$main) { $errors++; continue; }
                $resp = Http::timeout(90)->withBody($main, 'application/octet-stream')
                    ->post($this->engine() . '/read-save?format=' . $fmt);
                if (!$resp->successful() || !$resp->json('ok')) { $errors++; continue; }
                $mons = $resp->json('mons') ?? [];
                // save sem mons legíveis (arquivo pequeno/corrompido/errado) — não cria snapshot vazio
                if (empty($mons)) { continue; }
                $caught = $resp->json('caught') ?? []; // Pokédex REAL (Zukan): espécies capturadas

                $stageId = DB::table('home_stages')->insertGetId([
                    'user_id' => $uid, 'source_save_id' => $save->id, 'title_id' => $tid, 'format' => $fmt,
                    'taken_at' => $save->save_timestamp ?: $save->created_at,
                    'source_sha256' => $save->sha256, 'mon_count' => count($mons),
                    'caught_json' => json_encode(array_values(array_unique(array_map('intval', $caught)))),
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                foreach ($mons as $m) {
                    $raw = base64_decode($m['raw_b64'] ?? '', true);
                    if ($raw === false || $raw === '') continue;
                    $sha = hash('sha256', $raw);
                    $key = "home/{$uid}/mon/{$sha}." . strtolower($m['format'] ?? $fmt);
                    // dedupe do BLOB no B2 (bytes idênticos entre stages = 1 objeto)
                    if (!isset($seen[$sha]) && !DB::table('home_pokemon')->where('user_id', $uid)->where('sha256', $sha)->exists()) {
                        if (!$this->b2->uploadString($raw, $key)) continue;
                    }
                    $seen[$sha] = true;
                    DB::table('home_pokemon')->insert([
                        'user_id' => $uid, 'stage_id' => $stageId,
                        'box' => (int) ($m['box'] ?? 0), 'slot' => (int) ($m['slot'] ?? 0),
                        'format' => $m['format'] ?? strtoupper($fmt), 'origin_titleid' => $tid,
                        'ec' => isset($m['ec']) ? sprintf('%08x', (int) $m['ec']) : null,
                        'pid' => isset($m['pid']) ? sprintf('%08x', (int) $m['pid']) : null,
                        'dex_num' => (int) ($m['dexNum'] ?? 0), 'forme_num' => (int) ($m['formeNum'] ?? 0),
                        'nickname' => $m['nickname'] ?? null, 'level' => $m['level'] ?? null,
                        'is_shiny' => (bool) ($m['shiny'] ?? false), 'gender' => $m['gender'] ?? null,
                        'b2_key' => $key, 'sha256' => $sha,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $totalMons++;
                }
                $stagesNew++;
            } catch (\Throwable $e) {
                $errors++;
            }
        }

        return [
            'title' => $tid, 'saves_found' => $saves->count(),
            'stages_new' => $stagesNew, 'stages_skipped' => $stagesSkipped,
            'mons' => $totalMons, 'errors' => $errors,
        ];
    }

    /**
     * GET /nphome/timeline?ec=HEX — linha do tempo de UM indivíduo (mesmo EC) através
     * dos stages: level/dex/box/slot por data. Base do "ver a fase de cada Pokémon".
     */
    public function timeline(Request $r): JsonResponse
    {
        $uid = (int) $r->user()->id;
        $ec = strtolower(trim((string) $r->query('ec', '')));
        if (!preg_match('/^[0-9a-f]{1,8}$/', $ec)) {
            return response()->json(['ok' => false, 'error' => 'EC inválido.'], 422);
        }
        $rows = DB::table('home_pokemon as hp')
            ->join('home_stages as s', 's.id', '=', 'hp.stage_id')
            ->where('hp.user_id', $uid)->where('hp.ec', $ec)
            ->orderBy('s.taken_at')->orderBy('s.id')
            ->get([
                'hp.id', 'hp.dex_num', 'hp.forme_num', 'hp.nickname', 'hp.level', 'hp.is_shiny',
                'hp.box', 'hp.slot', 'hp.stage_id', 's.taken_at', 's.title_id',
            ]);
        return response()->json(['ok' => true, 'ec' => $ec, 'points' => $rows]);
    }
}
