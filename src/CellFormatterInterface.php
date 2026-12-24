<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\Ui\Html\TrustedHtml;

interface CellFormatterInterface
{
    /**
     * Plain values are escaped by the renderer; only TrustedHtml is inserted as markup.
     * @param array<string, mixed> $record
     */
    public function format(GridColumn $column, mixed $value, array $record): TrustedHtml;
}
