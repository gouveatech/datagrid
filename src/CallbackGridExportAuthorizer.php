<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use Closure;

final class CallbackGridExportAuthorizer implements GridExportAuthorizerInterface
{
    /** @param Closure(GridColumn, array<string, mixed>): bool $decision */
    public function __construct(private readonly Closure $decision)
    {
    }

    /** @param array<string, mixed> $record */
    public function allows(GridColumn $column, array $record): bool
    {
        return ($this->decision)($column, $record) === true;
    }
}
