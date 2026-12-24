<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use Closure;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\DataLayer\QueryBuilder;

/** Uses a tenant- and authorization-scoped QueryBuilder factory; every browser field maps through GridDefinition. */
final class DataLayerDataSource implements DataSourceInterface, RecordLookupInterface
{
    /** @param Closure(): mixed $queryFactory */
    public function __construct(private readonly Closure $queryFactory, public readonly string $identityField)
    {
        if (!GridDefinition::isField($identityField)) {
            throw new \InvalidArgumentException('DataLayer identity field is invalid.');
        }
    }

    public function fetch(GridQuery $query): GridResult
    {
        $builder = ($this->queryFactory)();
        if (!$builder instanceof QueryBuilder) {
            throw new \LogicException('DataLayer query factory must return QueryBuilder.');
        }
        $definition = $query->definition;
        $state = $query->state;

        if ($state->search !== '' && $definition->searchFields !== []) {
            $builder->whereGroup(static function (\GouveaTech\DataLayer\Conditions $conditions) use ($definition, $state): void {
                foreach ($definition->searchFields as $index => $field) {
                    $conditions->{$index === 0 ? 'where' : 'orWhere'}($field, 'LIKE', '%' . $state->search . '%');
                }
            });
        }
        foreach ($state->filters as $filterId => $value) {
            $filter = $definition->filter($filterId);
            if ($filter === null) {
                throw new InvalidGridStateException('Query references an unknown filter.');
            }
            $this->applyFilter($builder, $filter, $value);
        }

        $sort = $state->sort;
        if ($sort === []) {
            foreach ($definition->defaultSort as [$columnId, $direction]) {
                $sort[$columnId] = $direction;
            }
        }
        $orderedFields = [];
        foreach ($sort as $columnId => $direction) {
            $column = $definition->column($columnId);
            if ($column === null || !$column->sortable) {
                throw new InvalidGridStateException('Query sort is outside the column allowlist.');
            }
            $builder->orderBy($column->field, $direction);
            $orderedFields[] = $column->field;
        }
        if (!in_array($this->identityField, $orderedFields, true)) {
            $builder->orderBy($this->identityField, 'ASC');
        }

        $page = $builder->paginate($state->page, $state->perPage);
        return new GridResult($page->items, $page->total, $page->page, $page->perPage);
    }

    /** @param list<string> $ids @return list<array<string, mixed>> */
    public function findByIds(array $ids): array
    {
        if ($ids === [] || count($ids) > 100) {
            throw new InvalidGridStateException('Record lookup id limit exceeded.');
        }
        $builder = ($this->queryFactory)();
        if (!$builder instanceof QueryBuilder) {
            throw new \LogicException('DataLayer query factory must return QueryBuilder.');
        }
        return $builder->whereIn($this->identityField, $ids)->get();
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
    private function applyFilter(QueryBuilder $builder, GridFilter $filter, string|array $value): void
    {
        $field = $filter->field;
        if ($filter->kind === 'nullable') {
            $builder->whereNull($field, $value === 'not_null');
            return;
        }
        if ($filter->kind === 'multi') {
            if (is_array($value)) {
                $builder->whereIn($field, $value);
            }
            return;
        }
        if ($filter->kind === 'range' && is_array($value)) {
            if ($value[0] !== '') {
                $builder->where($field, '>=', $value[0]);
            }
            if ($value[1] !== '') {
                $builder->where($field, '<=', $value[1]);
            }
            return;
        }
        if (is_array($value)) {
            throw new InvalidGridStateException('Scalar filter has an unexpected value shape.');
        }
        if ($filter->kind === 'text') {
            $builder->where($field, 'LIKE', '%' . $value . '%');
        } else {
            $builder->where($field, '=', $filter->kind === 'boolean' ? (int) $value : $value);
        }
    }
}
