<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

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
        if ($column->formatter !== null) {
            $formatted = ($column->formatter)($value, $record);
            return $formatted instanceof TrustedHtml ? $formatted : TrustedHtml::text((string) $formatted);
        }
        if ($value === null || $value === '') {
            return TrustedHtml::text($column->emptyValue);
        }
        if ($column->type === 'link') {
            if ($column->linkUrl === null) {
                return TrustedHtml::text(self::text($value));
            }
            $url = ($column->linkUrl)($record);
            if (!is_string($url) || !UrlPolicy::isAllowed($url)) {
                return TrustedHtml::text(self::text($value));
            }
            return Element::render('a', Attributes::of(['href' => $url, 'class' => 'gt-datagrid__link']), self::text($value));
        }
        if ($column->type === 'badge' || $column->type === 'status') {
            return Element::render('span', Attributes::of(['class' => 'gt-datagrid__badge']), self::text($value));
        }
        if ($column->type === 'boolean') {
            $boolean = $value === true || $value === 1 || $value === '1';
            return TrustedHtml::text($boolean ? 'Yes' : 'No');
        }
        if ($value instanceof DateTimeInterface) {
            return TrustedHtml::text($value->format($column->type === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s'));
        }
        if ($column->type === 'percent' && (is_int($value) || is_float($value) || is_string($value)) && is_numeric($value)) {
            return TrustedHtml::text((string) $value . '%');
        }
        return TrustedHtml::text(self::text($value));
    }

    private static function text(mixed $value): string
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if ($value instanceof Stringable) {
            return (string) $value;
        }
        return get_debug_type($value);
    }
}
