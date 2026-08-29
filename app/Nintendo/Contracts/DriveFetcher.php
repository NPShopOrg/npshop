<?php
namespace App\Nintendo\Contracts;

interface DriveFetcher
{
    public function headBytes(string $fileId, int $length = 0x4000): string;
    public function range(string $fileId, int $start, int $length): string;
    public function download(string $fileId): ?string; // salva em tmp e retorna caminho
    public function filename(string $fileId): ?string;
}
