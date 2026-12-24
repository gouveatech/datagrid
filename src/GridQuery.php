<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

final class GridQuery
{
    public function __construct(public readonly GridDefinition $definition, public readonly GridState $state)
    {
        $definition->assertState($state);
    }
}
