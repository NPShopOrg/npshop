<?php

namespace App\Services\SaveActivation;

use RuntimeException;

/**
 * Aplica operações de patch num array de save decodificado.
 *
 * Ops (aplicadas na ordem):
 *   set    path value  -> sobrescreve/cria o caminho
 *   merge  path value  -> deep-merge (objeto) preservando o resto do save
 *   inc    path value  -> soma numérica (cria com value se ausente)
 *   ensure path value  -> garante que o array em path contém value (append)
 *   delete path        -> remove a chave
 *
 * path: dot-path ("a.b.c"). "$" ou "" = raiz.
 */
class SavePatcher
{
    /**
     * @param  array<int, array>  $ops
     */
    public function apply(mixed $data, array $ops): mixed
    {
        if (!is_array($data)) {
            $data = [];
        }
        foreach ($ops as $i => $op) {
            $type = (string) ($op['op'] ?? '');
            $path = (string) ($op['path'] ?? '$');
            $value = $op['value'] ?? null;

            $data = match ($type) {
                'set'    => $this->setPath($data, $path, $value),
                'merge'  => $this->mergePath($data, $path, $value),
                'inc'    => $this->incPath($data, $path, $value),
                'ensure' => $this->ensurePath($data, $path, $value),
                'delete' => $this->deletePath($data, $path),
                default  => throw new RuntimeException("save_patch: op desconhecida '{$type}' (idx {$i})"),
            };
        }
        return $data;
    }

    /** @return string[] */
    private function segments(string $path): array
    {
        $path = trim($path);
        if ($path === '' || $path === '$') {
            return [];
        }
        // permite prefixo "$." opcional
        if (str_starts_with($path, '$.')) {
            $path = substr($path, 2);
        }
        return array_values(array_filter(explode('.', $path), fn ($s) => $s !== ''));
    }

    private function setPath(array $data, string $path, mixed $value): array
    {
        $segs = $this->segments($path);
        if (empty($segs)) {
            // set na raiz só faz sentido se value for objeto
            return is_array($value) ? $value : $data;
        }
        $ref = &$data;
        foreach ($segs as $k => $seg) {
            if ($k === count($segs) - 1) {
                $ref[$seg] = $value;
                break;
            }
            if (!isset($ref[$seg]) || !is_array($ref[$seg])) {
                $ref[$seg] = [];
            }
            $ref = &$ref[$seg];
        }
        unset($ref);
        return $data;
    }

    private function mergePath(array $data, string $path, mixed $value): array
    {
        if (!is_array($value)) {
            throw new RuntimeException('save_patch: merge exige value objeto');
        }
        $segs = $this->segments($path);
        if (empty($segs)) {
            return $this->deepMerge($data, $value);
        }
        $current = $this->getPath($data, $segs);
        $merged = $this->deepMerge(is_array($current) ? $current : [], $value);
        return $this->setPath($data, $path, $merged);
    }

    private function incPath(array $data, string $path, mixed $value): array
    {
        $segs = $this->segments($path);
        if (empty($segs)) {
            throw new RuntimeException('save_patch: inc precisa de path');
        }
        $current = $this->getPath($data, $segs);
        $base = is_numeric($current) ? $current + 0 : 0;
        $delta = is_numeric($value) ? $value + 0 : 0;
        return $this->setPath($data, $path, $base + $delta);
    }

    private function ensurePath(array $data, string $path, mixed $value): array
    {
        $segs = $this->segments($path);
        if (empty($segs)) {
            throw new RuntimeException('save_patch: ensure precisa de path');
        }
        $current = $this->getPath($data, $segs);
        $list = is_array($current) ? array_values($current) : [];
        if (!in_array($value, $list, true)) {
            $list[] = $value;
        }
        return $this->setPath($data, $path, $list);
    }

    private function deletePath(array $data, string $path): array
    {
        $segs = $this->segments($path);
        if (empty($segs)) {
            return [];
        }
        $ref = &$data;
        foreach ($segs as $k => $seg) {
            if ($k === count($segs) - 1) {
                unset($ref[$seg]);
                break;
            }
            if (!isset($ref[$seg]) || !is_array($ref[$seg])) {
                break;
            }
            $ref = &$ref[$seg];
        }
        unset($ref);
        return $data;
    }

    private function getPath(array $data, array $segs): mixed
    {
        $ref = $data;
        foreach ($segs as $seg) {
            if (!is_array($ref) || !array_key_exists($seg, $ref)) {
                return null;
            }
            $ref = $ref[$seg];
        }
        return $ref;
    }

    /**
     * Deep-merge: objetos (arrays associativos) mesclam recursivamente;
     * qualquer outro tipo (escalar, lista) do lado direito sobrescreve.
     */
    private function deepMerge(array $base, array $over): array
    {
        foreach ($over as $k => $v) {
            if (
                array_key_exists($k, $base)
                && is_array($base[$k]) && is_array($v)
                && $this->isAssoc($base[$k]) && $this->isAssoc($v)
            ) {
                $base[$k] = $this->deepMerge($base[$k], $v);
            } else {
                $base[$k] = $v;
            }
        }
        return $base;
    }

    private function isAssoc(array $a): bool
    {
        if ($a === []) {
            return false;
        }
        return array_keys($a) !== range(0, count($a) - 1);
    }
}
