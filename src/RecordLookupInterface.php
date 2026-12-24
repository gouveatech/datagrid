<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

interface RecordLookupInterface
{
    /**
     * Re-fetch records from the currently scoped source; callers must not resolve ids globally.
     * @param list<string> $ids
     * @return list<array<string, mixed>>
     */
    public function findByIds(array $ids): array;

    /** @param array<mixed> $record */
    public function idOf(array $record): string;
}
