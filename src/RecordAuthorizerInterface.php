<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

interface RecordAuthorizerInterface
{
    /**
     * Must evaluate the current principal, tenant and record for this request.
     * @param array<string, mixed> $record
     */
    public function allows(GridAction $action, array $record): bool;
}
