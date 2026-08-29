<?php
// app/Services/TinfoilEncryptor.php

namespace App\Services;

use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Crypt\RSA;

class TinfoilEncryptor
{
    /**
     * Constrói o .tfl a partir de um JSON (e VM opcional) já em memória.
     * Retorna os bytes do arquivo .tfl.
     */
    public function buildTflFromString(
        string $jsonUtf8,
        string $publicKeyPath,
        ?string $vmPath = null,
        bool $useZlib = false
    ): string {
        if (!is_file($publicKeyPath)) {
            throw new \RuntimeException("Public key not found: {$publicKeyPath}");
        }

        // 1) Monta payload: VM (opcional) + JSON
        $payload = '';
        if ($vmPath && is_file($vmPath)) {
            $vm = file_get_contents($vmPath);
            // Prefixo VM (0x1337B00B) + tamanho (u32 LE) + blob
            $payload .= "\x13\x37\xB0\x0B" . pack('V', strlen($vm)) . $vm;
        }
        $payload .= $jsonUtf8;

        // 2) Compressão (zlib opcional)
        //   flags base: 0x0E = zlib ; 0x00 = sem compressão
        $flags = 0x00;
        if ($useZlib) {
            $payload = gzcompress($payload, 9); // zlib (não gzip)
            $flags = 0x0E;
        }

        // 3) Gera chave de sessão AES-128
        $aesKey = random_bytes(16);

        // 4) Wrap RSA-OAEP-2048 com SHA-256 (hash e MGF1)
        $pub = PublicKeyLoader::load(file_get_contents($publicKeyPath));
        $rsa = $pub
            ->withPadding(RSA::ENCRYPTION_OAEP)
            ->withHash('sha256')
            ->withMGFHash('sha256');

        $wrapped = $rsa->encrypt($aesKey);
        if (strlen($wrapped) !== 256) {
            throw new \RuntimeException('Public key must be RSA-2048 (wrapped len='.strlen($wrapped).')');
        }

        // 5) AES-128-ECB com ZERO-PADDING (sempre pelo menos 16 bytes)
        $sz = strlen($payload);               // tamanho lógico do payload (pós-compressão, sem padding)
        $padLen = 16 - ($sz % 16);
        if ($padLen === 0) { $padLen = 16; }
        $payloadPadded = $payload . str_repeat("\x00", $padLen);

        $ciphertext = openssl_encrypt(
            $payloadPadded,
            'aes-128-ecb',
            $aesKey,
            OPENSSL_ZERO_PADDING | OPENSSL_RAW_DATA
        );
        if ($ciphertext === false) {
            throw new \RuntimeException('openssl_encrypt failed');
        }

        // 6) Marca “conteúdo criptografado” (nibble alto = 0xF0)
        $flags = ($flags | 0xF0) & 0xFF;

        // 7) Monta .tfl: "TINFOIL" + 1b flags + 256b wrapped + 8b LE(size) + ciphertext
        $out  = 'TINFOIL';
        $out .= pack('C', $flags);
        $out .= $wrapped;

        // 8 bytes little-endian do tamanho lógico (pós-compressão, pré-padding)
        $low  =  $sz & 0xFFFFFFFF;
        $high = ($sz >> 32) & 0xFFFFFFFF;
        $out .= pack('V', $low) . pack('V', $high); // LE64

        $out .= $ciphertext;

        return $out;
    }

    /**
     * Versão que lê/grava em caminho de arquivo (mantida se você quiser usar em cron).
     */
    public function buildTfl(
        string $inputJsonPath,
        string $publicKeyPath,
        string $outputTflPath,
        ?string $vmPath = null,
        bool $useZlib = false
    ): void {
        $json = file_get_contents($inputJsonPath);
        $bytes = $this->buildTflFromString($json, $publicKeyPath, $vmPath, $useZlib);
        if (false === file_put_contents($outputTflPath, $bytes)) {
            throw new \RuntimeException("Failed writing: {$outputTflPath}");
        }
    }
}
