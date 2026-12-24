<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

interface GridExportAuthorizerInterface
{
    /**
     * Evaluated for every exported cell using the current principal and record.
     * @param array<string, mixed> $record
     */
    public function allows(GridColumn $column, array $record): bool;
}
