<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use Closure;
use GouveaTech\DataGrid\Exception\InvalidDefinitionException;

final class GridBuilder
{
    /** @var list<GridColumn> */
    private array $columns = [];
    /** @var list<GridFilter> */
    private array $filters = [];
    /** @var list<GridAction> */
    private array $actions = [];
    /** @var list<string> */
    private array $searchFields = [];
    /** @var list<array{0: string, 1: 'ASC'|'DESC'}> */
    private array $defaultSort = [];
    /** @var list<int> */
    private array $pageSizes = [10, 25, 50, 100];
    private int $defaultPageSize = 25;
    private string $locale = GridMessages::DEFAULT_LOCALE;

    public function __construct(private readonly string $id, private readonly string $title)
    {
        if (!GridDefinition::isGridId($id)) {
            throw new InvalidDefinitionException('Grid ids must start with a lowercase letter and use only lowercase letters, digits and hyphens.');
        }
    }

    /** @param Closure(mixed, array<string, mixed>): (string|\GouveaTech\Ui\Html\TrustedHtml)|null $formatter
     *  @param Closure(array<string, mixed>): (string|null)|null $linkUrl
     *  @param Closure(array<string, mixed>): bool|null $visibleWhen
     */
    public function column(
        string $id,
        string $label,
        string $field,
        string $type = 'text',
        string $alignment = 'start',
        string $width = 'auto',
        bool $visible = true,
        bool $sortable = false,
        bool $exportable = true,
        bool $sensitive = false,
        int $responsivePriority = 2,
        string $emptyValue = '—',
        ?Closure $formatter = null,
        ?Closure $linkUrl = null,
        ?Closure $visibleWhen = null,
    ): self {
        $this->columns[] = new GridColumn($id, $label, $field, $type, $alignment, $width, $visible, $sortable, $exportable, $sensitive, $responsivePriority, $emptyValue, $formatter, $linkUrl, $visibleWhen);
        return $this;
    }

    /** @param array<int|string, string> $options */
    public function filter(string $id, string $label, string $field, string $kind = 'text', array $options = [], string $rangeType = 'number'): self
    {
        $this->filters[] = new GridFilter($id, $label, $field, $kind, $options, $rangeType);
        return $this;
    }

    /** @param Closure(array<int|string, mixed>): mixed $handler
     *  @param Closure(array<string, mixed>): bool|null $visibleWhen
     */
    public function action(string $id, string $label, string $endpoint, Closure $handler, bool $bulk = false, bool $destructive = false, ?string $confirmationLabel = null, ?Closure $visibleWhen = null): self
    {
        $this->actions[] = new GridAction($id, $label, $endpoint, $handler, $bulk, $destructive, $confirmationLabel, $visibleWhen);
        return $this;
    }

    /** Select the immutable language used for this grid's internal UI labels. */
    public function locale(string $locale): self
    {
        if (!GridMessages::isSupportedLocale($locale)) {
            throw new InvalidDefinitionException('Grid locale is not supported; expected en-US or pt-BR.');
        }
        $this->locale = $locale;
        return $this;
    }

    public function searchable(string ...$fields): self
    {
        $this->searchFields = array_values(array_unique($fields));
        return $this;
    }

    /** @param list<array{0: string, 1: 'ASC'|'DESC'}> $sort */
    public function defaultSort(array $sort): self
    {
        $this->defaultSort = $sort;
        return $this;
    }

    /** @param list<int> $sizes */
    public function pageSizes(array $sizes, int $default = 25): self
    {
        $this->pageSizes = $sizes;
        $this->defaultPageSize = $default;
        return $this;
    }

    public function build(): GridDefinition
    {
        return new GridDefinition(
            $this->id,
            $this->title,
            $this->columns,
            $this->filters,
            $this->actions,
            $this->searchFields,
            $this->defaultSort,
            $this->pageSizes,
            $this->defaultPageSize,
            locale: $this->locale,
        );
    }
}
