<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\Ui\Html\TrustedHtml;

interface GridRendererInterface
{
    /** @param array<string, mixed> $options */
    public function render(GridQuery $query, GridResult $result, array $options = []): TrustedHtml;
}
