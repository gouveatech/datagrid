<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

final class GridResult
{
    /** @param list<array<string, mixed>> $items */
    public function __construct(
        public readonly array $items,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
    ) {
        if ($total < 0 || $page < 1 || $perPage < 1 || count($items) > $perPage) {
            throw new \InvalidArgumentException('Grid result totals and page size are inconsistent.');
        }
    }

    public function totalPages(): int
    {
        return intdiv($this->total, $this->perPage) + ($this->total % $this->perPage === 0 ? 0 : 1);
    }

    public function hasPreviousPage(): bool
    {
        return $this->page > 1;
    }

    public function hasNextPage(): bool
    {
        return $this->page < $this->totalPages();
    }
}
