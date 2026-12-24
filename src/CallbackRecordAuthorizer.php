<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use Closure;

final class CallbackRecordAuthorizer implements RecordAuthorizerInterface
{
    /** @param Closure(GridAction, array<string, mixed>): bool $decision */
    public function __construct(private readonly Closure $decision)
    {
    }

    /** @param array<string, mixed> $record */
    public function allows(GridAction $action, array $record): bool
    {
        return ($this->decision)($action, $record) === true;
    }
}
