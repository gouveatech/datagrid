<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use Closure;
use GouveaTech\DataGrid\Exception\InvalidDefinitionException;
use GouveaTech\Ui\Html\UrlPolicy;

final class GridAction
{
    public readonly string $confirmationLabel;
    public readonly bool $usesDefaultConfirmationLabel;

    /** @param Closure(array<int|string, mixed>): mixed $handler
     *  @param Closure(array<string, mixed>): bool|null $visibleWhen
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $endpoint,
        public readonly Closure $handler,
        public readonly bool $bulk = false,
        public readonly bool $destructive = false,
        ?string $confirmationLabel = null,
        public readonly ?Closure $visibleWhen = null,
    ) {
        $this->usesDefaultConfirmationLabel = $confirmationLabel === null;
        $this->confirmationLabel = $confirmationLabel ?? 'Confirm this action';
        if (!GridDefinition::isIdentifier($id) || strlen($label) > 200 || strlen($this->confirmationLabel) > 200) {
            throw new InvalidDefinitionException('Grid action definition is invalid.');
        }
        if (preg_match('/\A(?:[A-Za-z][A-Za-z0-9+.-]*:|\/\/)/', $endpoint) === 1 || str_contains($endpoint, '#')) {
            throw new InvalidDefinitionException('Action endpoints must be same-origin relative URLs without fragments.');
        }
        try {
            UrlPolicy::assertAllowed($endpoint);
        } catch (\Throwable $exception) {
            throw new InvalidDefinitionException('Grid action endpoint is not a safe URL.', previous: $exception);
        }
    }

    /** @param array<string, mixed> $record */
    public function isVisibleFor(array $record): bool
    {
        return $this->visibleWhen === null || ($this->visibleWhen)($record);
    }
}
