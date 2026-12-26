<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use Closure;
use DateTimeInterface;
use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Html\UrlPolicy;
use Stringable;

final class DefaultCellFormatter implements CellFormatterInterface
{
    /** @param array<string, mixed> $record */
    public function format(GridColumn $column, mixed $value, array $record): TrustedHtml
    {
        return $this->formatWithBooleanLabel($column, $value, $record, static fn (bool $boolean): string => $boolean ? 'Yes' : 'No');
    }

    /** @param array<string, mixed> $record
     *  @param Closure(bool): string $booleanLabel
     *  @internal Used by HtmlGridRenderer to apply the definition's locale without changing CellFormatterInterface.
     */
    public function formatWithBooleanLabel(GridColumn $column, mixed $value, array $record, Closure $booleanLabel): TrustedHtml
    {
        if ($column->formatter !== null) {
            $formatted = ($column->formatter)($value, $record);
            return $formatted instanceof TrustedHtml ? $formatted : TrustedHtml::text((string) $formatted);
        }
        if ($value === null || $value === '') {
            return TrustedHtml::text($column->emptyValue);
        }
        if ($column->type === 'link') {
            if ($column->linkUrl === null) {
                return TrustedHtml::text(self::text($value, $booleanLabel));
            }
            $url = ($column->linkUrl)($record);
            if (!is_string($url) || !UrlPolicy::isAllowed($url)) {
                return TrustedHtml::text(self::text($value, $booleanLabel));
            }
            return Element::render('a', Attributes::of(['href' => $url, 'class' => 'gt-datagrid__link']), self::text($value, $booleanLabel));
        }
        if ($column->type === 'badge' || $column->type === 'status') {
            return Element::render('span', Attributes::of(['class' => 'gt-datagrid__badge']), self::text($value, $booleanLabel));
        }
        if ($column->type === 'boolean') {
            $boolean = $value === true || $value === 1 || $value === '1';
            return TrustedHtml::text($booleanLabel($boolean));
        }
        if ($value instanceof DateTimeInterface) {
            return TrustedHtml::text($value->format($column->type === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s'));
        }
        if ($column->type === 'percent' && (is_int($value) || is_float($value) || is_string($value)) && is_numeric($value)) {
            return TrustedHtml::text((string) $value . '%');
        }
        return TrustedHtml::text(self::text($value, $booleanLabel));
    }

    /** @param Closure(bool): string $booleanLabel */
    private static function text(mixed $value, Closure $booleanLabel): string
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_bool($value)) {
            return $booleanLabel($value);
        }
        if ($value instanceof Stringable) {
            return (string) $value;
        }
        return get_debug_type($value);
    }
}
