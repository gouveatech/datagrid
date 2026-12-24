<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use Closure;
use GouveaTech\DataGrid\Exception\InvalidDefinitionException;

final class GridColumn
{
    public const TYPES = ['text', 'number', 'currency', 'percent', 'date', 'datetime', 'boolean', 'status', 'badge', 'link', 'custom', 'actions'];

    /** @param Closure(mixed, array<string, mixed>): (string|\GouveaTech\Ui\Html\TrustedHtml)|null $formatter
     *  @param Closure(array<string, mixed>): (string|null)|null $linkUrl
     *  @param Closure(array<string, mixed>): bool|null $visibleWhen
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $field,
        public readonly string $type = 'text',
        public readonly string $alignment = 'start',
        public readonly string $width = 'auto',
        public readonly bool $visible = true,
        public readonly bool $sortable = false,
        public readonly bool $exportable = true,
        public readonly bool $sensitive = false,
        public readonly int $responsivePriority = 2,
        public readonly string $emptyValue = '—',
        public readonly ?Closure $formatter = null,
        public readonly ?Closure $linkUrl = null,
        public readonly ?Closure $visibleWhen = null,
    ) {
        if (!GridDefinition::isIdentifier($id) || !GridDefinition::isField($field)) {
            throw new InvalidDefinitionException('Column ids and fields must be simple, allowlisted identifiers.');
        }
        if (strlen($label) > 200 || !in_array($type, self::TYPES, true)) {
            throw new InvalidDefinitionException('Column label or type is invalid.');
        }
        if (!in_array($alignment, ['start', 'center', 'end'], true)
            || !in_array($width, ['auto', 'narrow', 'normal', 'wide'], true)
            || $responsivePriority < 1 || $responsivePriority > 3
        ) {
            throw new InvalidDefinitionException('Column layout options are invalid.');
        }
        if ($type === 'link' && $linkUrl === null) {
            throw new InvalidDefinitionException('Link columns require an application URL callback.');
        }
        if ($type === 'actions' || $type === 'custom') {
            if ($exportable) {
                throw new InvalidDefinitionException('Action and custom HTML columns cannot be exported by default.');
            }
        }
    }

    /** @param array<string, mixed> $record */
    public function value(array $record): mixed
    {
        return $record[$this->field] ?? null;
    }

    /** @param array<string, mixed> $record */
    public function isVisibleFor(array $record): bool
    {
        return $this->visible && ($this->visibleWhen === null || ($this->visibleWhen)($record));
    }
}
