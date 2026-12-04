<?php
declare(strict_types=1);

namespace App\Dto;

final class Workplace
{
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly string $name
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self((int)$row['id'], (int)$row['user_id'], (string)$row['name']);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'user_id' => $this->userId, 'name' => $this->name];
    }
}
