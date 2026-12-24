<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidGridStateException;

/** Bounded in-memory source for fixtures and small datasets; use DataLayerDataSource for production collections. */
final class ArrayDataSource implements DataSourceInterface, RecordLookupInterface
{
    /** @var array<string, array<string, mixed>> */
    private array $records = [];

    /** @param iterable<mixed> $records */
    public function __construct(iterable $records, public readonly string $identityField = 'id', int $maxRecords = 10_000)
    {
        if (!GridDefinition::isField($identityField) || $maxRecords < 1 || $maxRecords > 50_000) {
            throw new \InvalidArgumentException('Array data source limits or identity field are invalid.');
        }
        $count = 0;
        foreach ($records as $record) {
            if (++$count > $maxRecords) {
                throw new InvalidGridStateException('Array data source exceeds its explicit record limit.');
            }
            if (!is_array($record)) {
                throw new \InvalidArgumentException('Array data source accepts only records represented as arrays.');
            }
            $row = [];
            foreach ($record as $field => $value) {
                if (!is_string($field)) {
                    throw new \InvalidArgumentException('Array data source record keys must be strings.');
                }
                $row[$field] = $value;
            }
            $id = $row[$identityField] ?? null;
            if (!is_string($id) && !is_int($id)) {
                throw new \InvalidArgumentException('Every array record must have a string or integer identity.');
            }
            $key = (string) $id;
            if ($key === '' || isset($this->records[$key])) {
                throw new \InvalidArgumentException('Array record ids must be non-empty and unique.');
            }
            $this->records[$key] = $row;
        }
    }

    public function fetch(GridQuery $query): GridResult
    {
        $records = $this->records;
        $definition = $query->definition;
        $state = $query->state;
        if ($state->search !== '' && $definition->searchFields !== []) {
            $records = array_values(array_filter($records, static function (array $record) use ($definition, $state): bool {
                foreach ($definition->searchFields as $field) {
                    if (isset($record[$field]) && is_scalar($record[$field]) && stripos((string) $record[$field], $state->search) !== false) {
                        return true;
                    }
                }
                return false;
            }));
        }
        foreach ($state->filters as $filterId => $value) {
            $filter = $definition->filter($filterId);
            if ($filter === null) {
                throw new InvalidGridStateException('Query references an unknown filter.');
            }
            $records = array_values(array_filter($records, fn (array $record): bool => $this->matches($record[$filter->field] ?? null, $filter, $value)));
        }
        $sort = $state->sort;
        if ($sort === []) {
            foreach ($definition->defaultSort as [$columnId, $direction]) {
                $sort[$columnId] = $direction;
            }
        }
        if ($sort !== []) {
            uasort($records, function (array $left, array $right) use ($sort, $definition): int {
                foreach ($sort as $columnId => $direction) {
                    $column = $definition->column($columnId);
                    if ($column === null || !$column->sortable) {
                        throw new InvalidGridStateException('Query sort is outside the column allowlist.');
                    }
                    $comparison = self::compare($left[$column->field] ?? null, $right[$column->field] ?? null);
                    if ($comparison !== 0) {
                        return $direction === 'DESC' ? -$comparison : $comparison;
                    }
                }
                return self::compare($left[$this->identityField] ?? '', $right[$this->identityField] ?? '');
            });
        }
        $total = count($records);
        $offset = ($state->page - 1) * $state->perPage;
        return new GridResult(array_values(array_slice($records, $offset, $state->perPage)), $total, $state->page, $state->perPage);
    }

    /** @param list<string> $ids @return list<array<string, mixed>> */
    public function findByIds(array $ids): array
    {
        if (count($ids) > 100) {
            throw new InvalidGridStateException('Record lookup id limit exceeded.');
        }
        $found = [];
        foreach ($ids as $id) {
            if (isset($this->records[$id])) {
                $found[] = $this->records[$id];
            }
        }
        return $found;
    }

    public function idOf(array $record): string
    {
        $id = $record[$this->identityField] ?? null;
        if (!is_string($id) && !is_int($id)) {
            throw new InvalidGridStateException('A record is missing its configured identity field.');
        }
        return (string) $id;
    }

    /** @param string|list<string>|array{0: string, 1: string} $value */
    private function matches(mixed $actual, GridFilter $filter, string|array $value): bool
    {
        if ($filter->kind === 'nullable') {
            return $value === 'not_null' ? $actual !== null : $actual === null;
        }
        if ($filter->kind === 'multi') {
            $text = self::scalarText($actual);
            return is_array($value) && $text !== null && in_array($text, $value, true);
        }
        if ($filter->kind === 'range' && is_array($value)) {
            $text = $filter->rangeType === 'date' && $actual instanceof \DateTimeInterface
                ? $actual->format('Y-m-d')
                : self::scalarText($actual);
            if ($text === null) {
                return false;
            }
            return ($value[0] === '' || $text >= $value[0]) && ($value[1] === '' || $text <= $value[1]);
        }
        if (is_array($value)) {
            return false;
        }
        if ($filter->kind === 'date' && $actual instanceof \DateTimeInterface) {
            return $actual->format('Y-m-d') === $value;
        }
        if ($filter->kind === 'text') {
            $text = self::scalarText($actual);
            return $text !== null && stripos($text, $value) !== false;
        }
        if ($filter->kind === 'boolean') {
            $normalized = match (true) {
                $actual === true, $actual === 1, $actual === 1.0, $actual === '1' => '1',
                $actual === false, $actual === 0, $actual === 0.0, $actual === '0' => '0',
                default => null,
            };
            return $normalized === $value;
        }
        if ($filter->kind === 'number') {
            $text = self::scalarText($actual);
            return $text !== null && is_numeric($text) && (float) $text === (float) $value;
        }
        return self::scalarText($actual) === $value;
    }

    private static function compare(mixed $left, mixed $right): int
    {
        if ($left === null || $right === null) {
            return $left === $right ? 0 : ($left === null ? -1 : 1);
        }
        if ((is_int($left) || is_float($left) || is_numeric($left)) && (is_int($right) || is_float($right) || is_numeric($right))) {
            return (float) $left <=> (float) $right;
        }
        return strcmp(self::scalarText($left) ?? '', self::scalarText($right) ?? '');
    }

    private static function scalarText(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s.uP');
        }
        if (is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
            return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        }
        if ($value instanceof \Stringable) {
            return (string) $value;
        }
        return null;
    }
}
