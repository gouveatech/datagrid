<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\Ui\Html\TrustedHtml;

/**
 * A cell formatter that also receives the grid's interface messages, so a decorator can delegate to
 * DefaultCellFormatter and keep its localized boolean labels. HtmlGridRenderer prefers this method when present.
 */
interface LocalizedCellFormatterInterface extends CellFormatterInterface
{
    /**
     * Plain values are escaped by the renderer; only TrustedHtml is inserted as markup.
     * @param array<string, mixed> $record
     */
    public function formatLocalized(GridColumn $column, mixed $value, array $record, GridMessages $messages): TrustedHtml;
}
