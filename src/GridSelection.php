<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidGridStateException;

final class GridSelection
{
    /** @var list<string> */
    public readonly array $ids;

    /** @param list<string> $ids */
    public function __construct(array $ids)
    {
        if (count($ids) > 500) {
            throw new InvalidGridStateException('Grid selection exceeds the maximum page size.');
        }
        $unique = [];
        foreach ($ids as $id) {
            if ($id === '' || strlen($id) > 128 || preg_match('//u', $id) !== 1) {
                throw new InvalidGridStateException('Selected record ids must be valid short strings.');
            }
            if (!in_array($id, $unique, true)) {
                $unique[] = $id;
            }
        }
        $this->ids = $unique;
    }

    public static function fromResult(GridResult $result, RecordLookupInterface $source): self
    {
        $ids = [];
        foreach ($result->items as $record) {
            $ids[] = $source->idOf($record);
        }
        return new self($ids);
    }

    public function contains(string $id): bool
    {
        return in_array($id, $this->ids, true);
    }
}
