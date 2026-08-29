<?php

namespace App\Nintendo\Dto;

final class TitleMeta
{
    public ?string $metaType;       // 'application' | 'patch' | 'addoncontent' | null
    public ?string $titleId;        // TID do próprio pacote
    public ?string $applicationId;  // TID da base
    public ?int    $version;        // TitleVersion (int) ou null

    public function __construct(
        ?string $metaType = null,
        ?string $titleId = null,
        ?string $applicationId = null,
        ?int $version = null
    ) {
        $this->metaType      = $metaType;
        $this->titleId       = $titleId;
        $this->applicationId = $applicationId;
        $this->version       = $version;
    }

    /** Factory para aceitar array como você está usando hoje */
    public static function fromArray(array $a): self
    {
        return new self(
            $a['metaType']      ?? null,
            $a['titleId']       ?? null,
            $a['applicationId'] ?? null,
            isset($a['version']) ? (int)$a['version'] : null,
        );
    }
}
