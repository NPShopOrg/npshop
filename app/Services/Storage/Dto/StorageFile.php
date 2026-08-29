<?php

namespace App\Services\Storage\Dto;

class StorageFile
{
    public function __construct(
        public string $id,
        public string $name,
        public int $size,
        public string $mimeType,
        public ?string $parentId = null
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            $data['id'],
            $data['name'],
            (int)($data['size'] ?? 0),
            $data['mimeType'] ?? 'application/octet-stream',
            $data['parent_id'] ?? null
        );
    }
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'size' => $this->size,
            'mimeType' => $this->mimeType,
            'parent_id' => $this->parentId,
        ];
    }
}
