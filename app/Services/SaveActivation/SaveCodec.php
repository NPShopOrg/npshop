<?php

namespace App\Services\SaveActivation;

use RuntimeException;

/**
 * Codec data-driven para saves de jogos (ver config/save-activation.php).
 *
 * Pipeline de decode (arquivo do save -> array PHP):
 *   bytes -> [encoding: base64] -> [cipher: aes-*-ecb] -> [container: zip]
 *         -> [text: json] -> array
 * Encode é o inverso, preservando o nome da entrada do zip (meta).
 *
 * NÃO decifra "conteúdo protegido" da Nintendo — é o formato de save de um
 * jogo específico, com chave pública documentada pela comunidade.
 */
class SaveCodec
{
    /**
     * @return array{data: mixed, meta: array}  meta carrega ex. entry_name do zip
     */
    public function decode(string $bytes, array $codec): array
    {
        $meta = [];

        // 1) encoding (transporte no disco)
        $enc = $codec['encoding'] ?? 'raw';
        if ($enc === 'base64') {
            $decoded = base64_decode(trim($bytes), true);
            if ($decoded === false) {
                throw new RuntimeException('save_codec: base64 inválido no arquivo');
            }
            $bytes = $decoded;
        } elseif ($enc !== 'raw') {
            throw new RuntimeException("save_codec: encoding desconhecido '{$enc}'");
        }

        // 2) cipher
        $bytes = $this->decipher($bytes, $codec);

        // 3) container
        $container = $codec['container'] ?? 'none';
        if ($container === 'zip') {
            [$bytes, $entryName] = $this->unzipSingle($bytes);
            $meta['entry_name'] = $entryName;
        } elseif ($container !== 'none') {
            throw new RuntimeException("save_codec: container desconhecido '{$container}'");
        }

        // 4) text -> array
        $text = $codec['text'] ?? 'json';
        if ($text === 'json') {
            $data = json_decode($bytes, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new RuntimeException('save_codec: JSON inválido após decode: ' . json_last_error_msg());
            }
        } else {
            throw new RuntimeException("save_codec: text desconhecido '{$text}'");
        }

        return ['data' => $data, 'meta' => $meta];
    }

    /**
     * Encode inverso. $meta vem do decode (ex. entry_name do zip original).
     */
    public function encode(mixed $data, array $codec, array $meta = []): string
    {
        // 1) array -> text
        $text = $codec['text'] ?? 'json';
        if ($text === 'json') {
            $bytes = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($bytes === false) {
                throw new RuntimeException('save_codec: falha ao serializar JSON');
            }
        } else {
            throw new RuntimeException("save_codec: text desconhecido '{$text}'");
        }

        // 2) container
        $container = $codec['container'] ?? 'none';
        if ($container === 'zip') {
            $entryName = $meta['entry_name'] ?? ($codec['zip_entry'] ?? 'profile');
            $bytes = $this->zipSingle($entryName, $bytes);
        } elseif ($container !== 'none') {
            throw new RuntimeException("save_codec: container desconhecido '{$container}'");
        }

        // 3) cipher (encrypt)
        $bytes = $this->encipher($bytes, $codec);

        // 4) encoding
        $enc = $codec['encoding'] ?? 'raw';
        if ($enc === 'base64') {
            $bytes = base64_encode($bytes);
        } elseif ($enc !== 'raw') {
            throw new RuntimeException("save_codec: encoding desconhecido '{$enc}'");
        }

        return $bytes;
    }

    // ---- cipher ----------------------------------------------------------

    private function cipherSpec(array $codec): ?array
    {
        $cipher = $codec['cipher'] ?? 'none';
        if ($cipher === 'none') {
            return null;
        }
        $map = [
            'aes-256-ecb' => 32,
            'aes-128-ecb' => 16,
        ];
        if (!isset($map[$cipher])) {
            throw new RuntimeException("save_codec: cipher desconhecido '{$cipher}'");
        }
        $key = hex2bin((string) ($codec['key_hex'] ?? ''));
        if ($key === false || strlen($key) !== $map[$cipher]) {
            throw new RuntimeException("save_codec: key_hex inválida para {$cipher}");
        }
        return ['name' => $cipher, 'key' => $key];
    }

    private function decipher(string $bytes, array $codec): string
    {
        $spec = $this->cipherSpec($codec);
        if ($spec === null) {
            return $bytes;
        }
        // ECB, NoPadding: comprimento deve ser múltiplo de 16.
        if (strlen($bytes) % 16 !== 0) {
            throw new RuntimeException('save_codec: ciphertext não é múltiplo de 16');
        }
        $out = openssl_decrypt(
            $bytes,
            $spec['name'],
            $spec['key'],
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING
        );
        if ($out === false) {
            throw new RuntimeException('save_codec: openssl_decrypt falhou');
        }
        return $out;
    }

    private function encipher(string $bytes, array $codec): string
    {
        $spec = $this->cipherSpec($codec);
        if ($spec === null) {
            return $bytes;
        }
        // NoPadding: preenche até múltiplo de 16 com \0 (padding que o jogo
        // ignora — o zip/json real fica antes; unzip para no EOCD).
        $pad = (16 - (strlen($bytes) % 16)) % 16;
        if ($pad > 0) {
            $bytes .= str_repeat("\0", $pad);
        }
        $out = openssl_encrypt(
            $bytes,
            $spec['name'],
            $spec['key'],
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING
        );
        if ($out === false) {
            throw new RuntimeException('save_codec: openssl_encrypt falhou');
        }
        return $out;
    }

    // ---- container zip ---------------------------------------------------

    /**
     * Extrai o único (primeiro) arquivo de um zip em memória.
     * Tolera padding após o EOCD (bytes de alinhamento AES).
     *
     * @return array{0: string, 1: string}  [conteúdo, nome_da_entrada]
     */
    private function unzipSingle(string $bytes): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('save_codec: ext-zip ausente no PHP');
        }
        $bytes = $this->truncateAtEocd($bytes);

        $tmp = tempnam(sys_get_temp_dir(), 'saveact_');
        if ($tmp === false) {
            throw new RuntimeException('save_codec: tempnam falhou');
        }
        try {
            file_put_contents($tmp, $bytes);
            $zip = new \ZipArchive();
            if ($zip->open($tmp) !== true) {
                throw new RuntimeException('save_codec: zip inválido após decifrar');
            }
            if ($zip->numFiles < 1) {
                $zip->close();
                throw new RuntimeException('save_codec: zip vazio');
            }
            $name = $zip->getNameIndex(0);
            $content = $zip->getFromIndex(0);
            $zip->close();
            if ($content === false) {
                throw new RuntimeException('save_codec: falha ao ler entrada do zip');
            }
            return [$content, (string) $name];
        } finally {
            @unlink($tmp);
        }
    }

    private function zipSingle(string $entryName, string $content): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('save_codec: ext-zip ausente no PHP');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'saveact_');
        if ($tmp === false) {
            throw new RuntimeException('save_codec: tempnam falhou');
        }
        try {
            $zip = new \ZipArchive();
            if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('save_codec: não criou o zip');
            }
            $zip->addFromString($entryName !== '' ? $entryName : 'profile', $content);
            $zip->close();
            $out = file_get_contents($tmp);
            if ($out === false) {
                throw new RuntimeException('save_codec: falha ao ler zip gerado');
            }
            return $out;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Trunca no fim real do zip (End Of Central Directory), descartando
     * padding de alinhamento AES que vem depois.
     */
    private function truncateAtEocd(string $bytes): string
    {
        $sig = "PK\x05\x06";
        $pos = strrpos($bytes, $sig);
        if ($pos === false) {
            // Sem EOCD encontrado; devolve como está (ZipArchive vai reclamar).
            return $bytes;
        }
        // EOCD: 22 bytes fixos; os 2 últimos = comment length (LE) em +20.
        if ($pos + 22 > strlen($bytes)) {
            return $bytes;
        }
        $commentLen = ord($bytes[$pos + 20]) | (ord($bytes[$pos + 21]) << 8);
        $end = $pos + 22 + $commentLen;
        return substr($bytes, 0, $end);
    }
}
