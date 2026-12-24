<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\GridExportDeniedException;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\Ui\Html\TrustedHtml;
use Stringable;

/** Streams bounded CSV chunks. Authorization is mandatory and evaluated per visible cell. */
final class GridCsvExporter
{
    public function __construct(private readonly int $maxRows = 10_000, private readonly int $pageSize = 200)
    {
        if ($maxRows < 1 || $maxRows > 100_000 || $pageSize < 1 || $pageSize > 500) {
            throw new \InvalidArgumentException('CSV row and page limits are invalid.');
        }
    }

    /** @return iterable<string> Each yield is one complete CRLF-terminated CSV row. */
    public function stream(GridQuery $query, DataSourceInterface $source, GridExportAuthorizerInterface $authorizer): iterable
    {
        $columns = array_values(array_filter(
            $query->definition->visibleColumns($query->state->visibleColumns),
            static fn (GridColumn $column): bool => $column->exportable && !$column->sensitive && $column->type !== 'actions',
        ));
        if ($columns === []) {
            throw new InvalidGridStateException('No visible, non-sensitive columns are available for CSV export.');
        }
        yield self::csvRow(array_map(static fn (GridColumn $column): string => self::safeFormulaCell($column->label), $columns));
        $state = new GridState(1, $this->pageSize, $query->state->search, $query->state->sort, $query->state->filters, $query->state->visibleColumns);
        $written = 0;
        while ($written < $this->maxRows) {
            $page = $source->fetch(new GridQuery($query->definition, $state));
            if ($page->items === []) {
                break;
            }
            foreach ($page->items as $record) {
                $row = [];
                foreach ($columns as $column) {
                    if (!$column->isVisibleFor($record)) {
                        $row[] = '';
                        continue;
                    }
                    if (!$authorizer->allows($column, $record)) {
                        throw new GridExportDeniedException('Current authorization denied a CSV cell.');
                    }
                    $row[] = self::safeFormulaCell(self::plainValue($column, $record));
                }
                yield self::csvRow($row);
                if (++$written >= $this->maxRows) {
                    break;
                }
            }
            if ($state->page >= $page->totalPages() || $page->totalPages() === 0) {
                break;
            }
            $state = $state->withPage($state->page + 1);
        }
    }

    /** @param array<string, mixed> $record */
    private static function plainValue(GridColumn $column, array $record): string
    {
        $value = $column->value($record);
        if ($column->formatter !== null) {
            $formatted = ($column->formatter)($value, $record);
            if ($formatted instanceof TrustedHtml) {
                $formatted = html_entity_decode(strip_tags($formatted->toString()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            return $formatted;
        }
        if ($value === null) {
            return '';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format($column->type === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s');
        }
        if (is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
            return is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value;
        }
        return $value instanceof Stringable ? (string) $value : '';
    }

    private static function safeFormulaCell(string $value): string
    {
        if (preg_match('//u', $value) !== 1) {
            return '[invalid UTF-8]';
        }
        // A plain decimal such as "-12.50" cannot run as a formula; keeping it intact preserves numeric data.
        if (preg_match('/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?\z/D', $value) === 1) {
            return $value;
        }
        // Formula triggers (also full-width forms), optionally behind blanks or invisible characters, and cells
        // that begin with tab or carriage return, which spreadsheets may strip before evaluating the rest.
        if (preg_match('/\A(?:[\x00-\x20\x7f]|\x{FEFF}|\x{200B}|\x{200C}|\x{200D}|\x{2060}|\p{Z})*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $value) === 1
            || preg_match('/\A[\t\r]/', $value) === 1
        ) {
            return "'" . $value;
        }
        return $value;
    }

    /** @param list<string> $fields */
    private static function csvRow(array $fields): string
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new \RuntimeException('Unable to allocate a temporary CSV row stream.');
        }
        try {
            if (fputcsv($stream, $fields, ',', '"', '', "\r\n") === false) {
                throw new \RuntimeException('Unable to encode a CSV row.');
            }
            rewind($stream);
            $row = stream_get_contents($stream);
            if (!is_string($row)) {
                throw new \RuntimeException('Unable to read an encoded CSV row.');
            }
            return $row;
        } finally {
            fclose($stream);
        }
    }
}
