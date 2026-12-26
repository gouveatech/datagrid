<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use DateTimeInterface;
use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Html\UrlPolicy;
use Stringable;

final class DefaultCellFormatter implements LocalizedCellFormatterInterface
{
    /** Formats with the legacy en-US labels, exactly as 0.1.0 did. @param array<string, mixed> $record */
    public function format(GridColumn $column, mixed $value, array $record): TrustedHtml
    {
        return $this->formatLocalized($column, $value, $record, new GridMessages());
    }

    /** @param array<string, mixed> $record */
    public function formatLocalized(GridColumn $column, mixed $value, array $record, GridMessages $messages): TrustedHtml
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
                return TrustedHtml::text(self::text($value, $messages));
            }
            $url = ($column->linkUrl)($record);
            if (!is_string($url) || !UrlPolicy::isAllowed($url)) {
                return TrustedHtml::text(self::text($value, $messages));
            }
            return Element::render('a', Attributes::of(['href' => $url, 'class' => 'gt-datagrid__link']), self::text($value, $messages));
        }
        if ($column->type === 'badge' || $column->type === 'status') {
            return Element::render('span', Attributes::of(['class' => 'gt-datagrid__badge']), self::text($value, $messages));
        }
        if ($column->type === 'boolean') {
            $boolean = $value === true || $value === 1 || $value === '1';
            return TrustedHtml::text(self::booleanLabel($boolean, $messages));
        }
        if ($value instanceof DateTimeInterface) {
            return TrustedHtml::text($value->format($column->type === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s'));
        }
        if ($column->type === 'percent' && (is_int($value) || is_float($value) || is_string($value)) && is_numeric($value)) {
            return TrustedHtml::text((string) $value . '%');
        }
        return TrustedHtml::text(self::text($value, $messages));
    }

    private static function booleanLabel(bool $value, GridMessages $messages): string
    {
        return $messages->text($value ? 'value.boolean_yes' : 'value.boolean_no');
    }

    private static function text(mixed $value, GridMessages $messages): string
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_bool($value)) {
            return self::booleanLabel($value, $messages);
        }
        if ($value instanceof Stringable) {
            return (string) $value;
        }
        return get_debug_type($value);
    }
}
