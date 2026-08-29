<?php
namespace App\Nintendo\Dto;

class RomInfo
{
    public ?string $title;
    public ?string $publisher;
    public ?string $titleId;
    public ?string $humanVersion;
    public ?int    $version;
    public ?int    $mediaType;  // 128 base, 129 update, 130 dlc
    public ?string $fileType;   // NSP|XCI
    public ?string $sdk;
    public ?string $titleKey;
    public ?string $gameIcon;   // base64

    public function __construct(array $d = [])
    {
        foreach ($d as $k => $v) $this->$k = $v;
    }

    public function toArray(): array { return get_object_vars($this); }
}
