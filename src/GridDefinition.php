<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidDefinitionException;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;

final class GridDefinition
{
    /** @var array<string, GridColumn> */
    private array $columnsById;
    /** @var array<string, GridFilter> */
    private array $filtersById;
    /** @var array<string, GridAction> */
    private array $actionsById;

    /** @param list<GridColumn> $columns
     *  @param list<GridFilter> $filters
     *  @param list<GridAction> $actions
     *  @param list<string> $searchFields
     *  @param list<array{0: string, 1: 'ASC'|'DESC'}> $defaultSort
     *  @param list<int> $pageSizes
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly array $columns,
        public readonly array $filters = [],
        public readonly array $actions = [],
        public readonly array $searchFields = [],
        public readonly array $defaultSort = [],
        public readonly array $pageSizes = [10, 25, 50, 100],
        public readonly int $defaultPageSize = 25,
        public readonly int $maxPage = 1_000_000,
        public readonly int $maxSearchLength = 200,
        public readonly string $locale = GridMessages::DEFAULT_LOCALE,
    ) {
        if (!self::isGridId($id) || strlen($title) > 200 || $columns === [] || count($columns) > 100) {
            throw new InvalidDefinitionException('Grid id, title or columns are invalid.');
        }
        $this->columnsById = [];
        foreach ($columns as $column) {
            if (isset($this->columnsById[$column->id])) {
                throw new InvalidDefinitionException('Duplicate grid column id: ' . $column->id . '.');
            }
            $this->columnsById[$column->id] = $column;
        }
        if (array_filter($columns, static fn (GridColumn $column): bool => $column->visible) === []) {
            throw new InvalidDefinitionException('A grid must have at least one visible column.');
        }
        $this->filtersById = [];
        foreach ($filters as $filter) {
            if (isset($this->filtersById[$filter->id])) {
                throw new InvalidDefinitionException('Duplicate grid filter id: ' . $filter->id . '.');
            }
            $this->filtersById[$filter->id] = $filter;
        }
        $this->actionsById = [];
        foreach ($actions as $action) {
            if (isset($this->actionsById[$action->id])) {
                throw new InvalidDefinitionException('Duplicate grid action id: ' . $action->id . '.');
            }
            $this->actionsById[$action->id] = $action;
        }
        $bulkEndpoints = [];
        foreach ($actions as $action) {
            if ($action->bulk) {
                $bulkEndpoints[$action->endpoint] = true;
            }
        }
        if (count($bulkEndpoints) > 1) {
            throw new InvalidDefinitionException('Bulk actions in one grid must share a single endpoint.');
        }
        if ($bulkEndpoints !== [] && $pageSizes !== [] && max($pageSizes) > ActionDispatcher::MAX_SELECTION) {
            throw new InvalidDefinitionException('Grids with bulk actions cannot offer pages larger than the action selection limit.');
        }
        $this->assertUniqueParameterNames($filters);
        if (count($filters) > 50 || count($actions) > 50 || count($searchFields) > 20) {
            throw new InvalidDefinitionException('Grid filter, action or search field limit exceeded.');
        }
        foreach ($searchFields as $field) {
            if (!self::isField($field)) {
                throw new InvalidDefinitionException('Search fields must be simple allowlisted database identifiers.');
            }
        }
        if (count($defaultSort) > 3) {
            throw new InvalidDefinitionException('A grid can define at most three default sort keys.');
        }
        $defaultSortIds = [];
        foreach ($defaultSort as [$columnId, $direction]) {
            if (!isset($this->columnsById[$columnId]) || !$this->columnsById[$columnId]->sortable
                || !self::isSortDirection($direction) || isset($defaultSortIds[$columnId])
            ) {
                throw new InvalidDefinitionException('Default sorting must reference sortable columns.');
            }
            $defaultSortIds[$columnId] = true;
        }
        if ($pageSizes === [] || count($pageSizes) > 10 || !in_array($defaultPageSize, $pageSizes, true)) {
            throw new InvalidDefinitionException('Grid page sizes must include the default and contain at most ten options.');
        }
        foreach ($pageSizes as $size) {
            if ($size < 1 || $size > 500) {
                throw new InvalidDefinitionException('Grid page sizes must be between 1 and 500.');
            }
        }
        if ($maxPage < 1 || $maxPage > 1_000_000 || $maxSearchLength < 1 || $maxSearchLength > 200) {
            throw new InvalidDefinitionException('Grid state bounds are invalid.');
        }
        if (!GridMessages::isSupportedLocale($locale)) {
            throw new InvalidDefinitionException('Grid locale is not supported; expected en-US or pt-BR.');
        }
    }

    public static function isIdentifier(string $value): bool
    {
        return preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D', $value) === 1;
    }

    /**
     * Grid ids exclude "_" so that the "gtg_<grid>_" parameter prefix of one grid can never be a prefix of
     * another grid's parameters on the same page.
     */
    public static function isGridId(string $value): bool
    {
        return preg_match('/\A[a-z][a-z0-9-]{0,63}\z/D', $value) === 1;
    }

    /** Valid UTF-8 without C0 control characters or DEL, which several databases reject or mis-handle. */
    public static function isSafeText(string $value): bool
    {
        return preg_match('//u', $value) === 1 && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1;
    }

    public function parameterPrefix(): string
    {
        return 'gtg_' . $this->id . '_';
    }

    /** @param list<GridFilter> $filters */
    private function assertUniqueParameterNames(array $filters): void
    {
        $names = [];
        foreach ($filters as $filter) {
            $suffixes = match ($filter->kind) {
                'multi' => array_map(static fn (int|string $option): string => '_' . $option, array_keys($filter->options)),
                'range' => ['_from', '_to'],
                default => [''],
            };
            foreach ($suffixes as $suffix) {
                $name = 'f_' . $filter->id . $suffix;
                if (isset($names[$name])) {
                    throw new InvalidDefinitionException('Grid filters ' . $names[$name] . ' and ' . $filter->id . ' would share the query parameter ' . $name . '.');
                }
                $names[$name] = $filter->id;
            }
        }
    }

    public static function isField(string $value): bool
    {
        return preg_match('/\A[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*\z/D', $value) === 1;
    }

    public function column(string $id): ?GridColumn
    {
        return $this->columnsById[$id] ?? null;
    }

    public function filter(string $id): ?GridFilter
    {
        return $this->filtersById[$id] ?? null;
    }

    public function action(string $id): ?GridAction
    {
        return $this->actionsById[$id] ?? null;
    }

    /**
     * @param list<string>|null $requested
     * @return list<GridColumn>
     */
    public function visibleColumns(?array $requested = null): array
    {
        if ($requested === null) {
            return array_values(array_filter($this->columns, static fn (GridColumn $column): bool => $column->visible));
        }
        $ids = array_fill_keys($requested, true);
        $firstVisibleId = null;
        foreach ($this->columns as $column) {
            if ($column->visible) {
                $firstVisibleId = $column->id;
                break;
            }
        }
        return array_values(array_filter($this->columns, static fn (GridColumn $column): bool => $column->visible && ($column->id === $firstVisibleId || isset($ids[$column->id]))));
    }

    public function assertState(GridState $state): void
    {
        if ($state->page > $this->maxPage
            || strlen($state->search) > $this->maxSearchLength
        ) {
            throw new InvalidGridStateException('Grid state is outside the definition bounds.');
        }
        foreach ($state->sort as $columnId => $direction) {
            $column = $this->column($columnId);
            if ($column === null || !$column->sortable || !self::isSortDirection($direction)) {
                throw new InvalidGridStateException('Grid state sorting is outside the definition allowlist.');
            }
        }
        foreach ($state->filters as $filterId => $value) {
            $filter = $this->filter($filterId);
            if ($filter === null || $filter->normalize($value) !== $value) {
                throw new InvalidGridStateException('Grid state filters are outside the definition allowlist.');
            }
        }
        if ($state->visibleColumns !== null) {
            $available = [];
            foreach ($this->columns as $column) {
                if ($column->visible) {
                    $available[$column->id] = true;
                }
            }
            $firstVisibleId = array_key_first($available);
            foreach ($state->visibleColumns as $columnId) {
                if (!isset($available[$columnId])) {
                    throw new InvalidGridStateException('Grid state visibility references an unavailable column.');
                }
            }
            if ($firstVisibleId !== null && !in_array($firstVisibleId, $state->visibleColumns, true)) {
                throw new InvalidGridStateException('Grid state must retain the primary visible column.');
            }
        }
    }

    private static function isSortDirection(mixed $direction): bool
    {
        return $direction === 'ASC' || $direction === 'DESC';
    }

    /** @param array<mixed> $parameters */
    public function stateFromQuery(array $parameters): GridState
    {
        $prefix = 'gtg_' . $this->id . '_';
        $page = $this->readInteger($parameters, $prefix . 'page', 1, $this->maxPage);
        $perPage = $this->readInteger($parameters, $prefix . 'per_page', $this->defaultPageSize, 500);
        if (!in_array($perPage, $this->pageSizes, true)) {
            throw new InvalidGridStateException('Page size is not enabled for this grid.');
        }
        $search = $this->readString($parameters, $prefix . 'q', '');
        if (strlen($search) > $this->maxSearchLength || !self::isSafeText($search)) {
            throw new InvalidGridStateException('Search text is invalid or too long.');
        }

        $sort = [];
        $sortInput = $this->readString($parameters, $prefix . 'sort', '');
        if ($sortInput !== '') {
            $parts = explode(',', $sortInput);
            if (count($parts) > 3) {
                throw new InvalidGridStateException('At most three sort keys are accepted.');
            }
            foreach ($parts as $part) {
                if (preg_match('/\A([a-z][a-z0-9_-]{0,63}):(asc|desc)\z/D', $part, $match) !== 1) {
                    throw new InvalidGridStateException('Sort state has an invalid shape.');
                }
                $column = $this->column($match[1]);
                if ($column === null || !$column->sortable || isset($sort[$column->id])) {
                    throw new InvalidGridStateException('Sort state references an unavailable column.');
                }
                $sort[$column->id] = $match[2] === 'asc' ? 'ASC' : 'DESC';
            }
        }

        $filters = [];
        foreach ($this->filters as $filter) {
            if ($filter->kind === 'multi') {
                $selected = [];
                foreach ($filter->options as $option => $_label) {
                    $key = $prefix . 'f_' . $filter->id . '_' . $option;
                    if (array_key_exists($key, $parameters) && $this->readString($parameters, $key, '') === '1') {
                        $selected[] = (string) $option;
                    }
                }
                $normalized = $filter->normalize($selected);
            } elseif ($filter->kind === 'range') {
                $normalized = $filter->normalize([
                    'from' => $this->readString($parameters, $prefix . 'f_' . $filter->id . '_from', ''),
                    'to' => $this->readString($parameters, $prefix . 'f_' . $filter->id . '_to', ''),
                ]);
            } else {
                $normalized = $filter->normalize($this->readString($parameters, $prefix . 'f_' . $filter->id, ''));
            }
            if ($normalized !== null) {
                $filters[$filter->id] = $normalized;
            }
        }

        $visible = null;
        if ($this->readString($parameters, $prefix . 'visible_set', '') === '1') {
            $visible = [];
            $firstVisibleId = null;
            foreach ($this->columns as $column) {
                if ($column->visible && $firstVisibleId === null) {
                    $firstVisibleId = $column->id;
                    $visible[] = $column->id;
                }
                $key = $prefix . 'v_' . $column->id;
                if ($column->visible && $column->id !== $firstVisibleId && array_key_exists($key, $parameters) && $this->readString($parameters, $key, '') === '1') {
                    $visible[] = $column->id;
                }
            }
        }
        $state = new GridState($page, $perPage, $search, $sort, $filters, $visible);
        $this->assertState($state);
        return $state;
    }

    /** @param array<mixed> $parameters */
    private function readString(array $parameters, string $key, string $default): string
    {
        if (!array_key_exists($key, $parameters)) {
            return $default;
        }
        $value = $parameters[$key];
        if (!is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value)) {
            throw new InvalidGridStateException('Grid state parameters must be scalar.');
        }
        $value = (string) $value;
        if (strlen($value) > 2048) {
            throw new InvalidGridStateException('Grid state parameter is too long.');
        }
        return $value;
    }

    /** @param array<mixed> $parameters */
    private function readInteger(array $parameters, string $key, int $default, int $max): int
    {
        $value = $this->readString($parameters, $key, (string) $default);
        if (preg_match('/\A[1-9][0-9]{0,6}\z/D', $value) !== 1 || (int) $value > $max) {
            throw new InvalidGridStateException('Page state is outside the supported range.');
        }
        return (int) $value;
    }
}
