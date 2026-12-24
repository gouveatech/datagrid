<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidDefinitionException;

final class GridOption
{
    public function __construct(public readonly string $value, public readonly string $label)
    {
        if (preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/D', $value) !== 1 || strlen($label) > 200) {
            throw new InvalidDefinitionException('Grid option values must be short identifiers and labels at most 200 bytes.');
        }
    }
}
