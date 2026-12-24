<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

final class ActionResult
{
    /** @param list<string> $recordIds */
    public function __construct(public readonly string $actionId, public readonly array $recordIds, public readonly mixed $value)
    {
    }
}
