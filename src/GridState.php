<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidGridStateException;

final class GridState
{
    /** @param array<string, 'ASC'|'DESC'> $sort
     *  @param array<string, string|list<string>|array{0: string, 1: string}> $filters
     *  @param list<string>|null $visibleColumns
     */
    public function __construct(
        public readonly int $page = 1,
        public readonly int $perPage = 25,
        public readonly string $search = '',
        public readonly array $sort = [],
        public readonly array $filters = [],
        public readonly ?array $visibleColumns = null,
    ) {
        if ($page < 1 || $page > 1_000_000 || $perPage < 1 || $perPage > 500
            || strlen($search) > 200 || !GridDefinition::isSafeText($search)
            || count($sort) > 3 || count($filters) > 50
            || ($visibleColumns !== null && ($visibleColumns === [] || count($visibleColumns) > 100))
        ) {
            throw new InvalidGridStateException('Grid state exceeds its supported bounds.');
        }
        foreach ($sort as $id => $direction) {
            if (!self::isValidSortEntry($id, $direction)) {
                throw new InvalidGridStateException('Grid state has an invalid sort key.');
            }
        }
        foreach ($filters as $id => $value) {
            if (!self::isValidFilterEntry($id, $value)) {
                throw new InvalidGridStateException('Grid state has an invalid filter value.');
            }
        }
        if ($visibleColumns !== null) {
            $seen = [];
            foreach ($visibleColumns as $id) {
                if (!self::isValidColumnId($id) || isset($seen[$id])) {
                    throw new InvalidGridStateException('Grid state has invalid visible column identifiers.');
                }
                $seen[$id] = true;
            }
        }
    }

    private static function isValidSortEntry(mixed $id, mixed $direction): bool
    {
        return is_string($id) && GridDefinition::isIdentifier($id) && ($direction === 'ASC' || $direction === 'DESC');
    }

    private static function isValidFilterEntry(mixed $id, mixed $value): bool
    {
        if (!is_string($id) || !GridDefinition::isIdentifier($id)) {
            return false;
        }
        if (is_string($value)) {
            return strlen($value) <= 200 && GridDefinition::isSafeText($value);
        }
        if (!is_array($value) || count($value) > 100) {
            return false;
        }
        foreach ($value as $entry) {
            if (!is_string($entry) || strlen($entry) > 200 || !GridDefinition::isSafeText($entry)) {
                return false;
            }
        }
        return true;
    }

    private static function isValidColumnId(mixed $id): bool
    {
        return is_string($id) && GridDefinition::isIdentifier($id);
    }

    /** @return array{page: int, perPage: int, search: string, sort: array<string, 'ASC'|'DESC'>, filters: array<string, mixed>, visibleColumns: list<string>|null} */
    public function toArray(): array
    {
        return [
            'page' => $this->page,
            'perPage' => $this->perPage,
            'search' => $this->search,
            'sort' => $this->sort,
            'filters' => $this->filters,
            'visibleColumns' => $this->visibleColumns,
        ];
    }

    /** @return array<string, string> */
    public function toQueryParameters(GridDefinition $definition): array
    {
        $prefix = 'gtg_' . $definition->id . '_';
        $parameters = [
            $prefix . 'page' => (string) $this->page,
            $prefix . 'per_page' => (string) $this->perPage,
        ];
        if ($this->search !== '') {
            $parameters[$prefix . 'q'] = $this->search;
        }
        if ($this->sort !== []) {
            $parts = [];
            foreach ($this->sort as $id => $direction) {
                $parts[] = $id . ':' . strtolower($direction);
            }
            $parameters[$prefix . 'sort'] = implode(',', $parts);
        }
        foreach ($this->filters as $id => $value) {
            $filter = $definition->filter($id);
            if ($filter === null) {
                continue;
            }
            if ($filter->kind === 'multi' && is_array($value)) {
                foreach ($value as $option) {
                    $parameters[$prefix . 'f_' . $id . '_' . $option] = '1';
                }
            } elseif ($filter->kind === 'range' && is_array($value)) {
                $parameters[$prefix . 'f_' . $id . '_from'] = (string) ($value[0] ?? '');
                $parameters[$prefix . 'f_' . $id . '_to'] = (string) ($value[1] ?? '');
            } elseif (is_string($value)) {
                $parameters[$prefix . 'f_' . $id] = $value;
            }
        }
        if ($this->visibleColumns !== null) {
            $parameters[$prefix . 'visible_set'] = '1';
            foreach ($this->visibleColumns as $id) {
                $parameters[$prefix . 'v_' . $id] = '1';
            }
        }
        return $parameters;
    }

    public function withPage(int $page): self
    {
        return new self($page, $this->perPage, $this->search, $this->sort, $this->filters, $this->visibleColumns);
    }

    /** @param array<string, 'ASC'|'DESC'> $sort */
    public function withSort(array $sort): self
    {
        return new self(1, $this->perPage, $this->search, $sort, $this->filters, $this->visibleColumns);
    }
}
