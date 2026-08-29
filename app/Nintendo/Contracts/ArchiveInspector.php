<?php
namespace App\Nintendo\Contracts;

use App\Nintendo\Dto\TitleMeta;
use App\Nintendo\Dto\RomInfo;

interface ArchiveInspector
{
    public static function supports(string $path): bool; // extensão/assinatura
    public function open(string $path, ?array $keys = null): void;
    public function readTitleMeta(): ?TitleMeta;
    public function readRomInfo(): ?RomInfo;
}
