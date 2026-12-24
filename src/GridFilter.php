<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidGridStateException;

final class GridFilter
{
    public const KINDS = ['text', 'number', 'date', 'boolean', 'select', 'multi', 'range', 'nullable'];

    /** @var array<int|string, string> PHP stores numeric option values such as "10" as integer keys. */
    public readonly array $options;

    /** @param array<int|string, string> $options value => label */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $field,
        public readonly string $kind = 'text',
        array $options = [],
        public readonly string $rangeType = 'number',
    ) {
        if (!GridDefinition::isIdentifier($id) || !GridDefinition::isField($field)
            || !in_array($kind, self::KINDS, true) || strlen($label) > 200
        ) {
            throw new \GouveaTech\DataGrid\Exception\InvalidDefinitionException('Grid filter definition is invalid.');
        }
        if (($kind === 'select' || $kind === 'multi') && $options === []) {
            throw new \GouveaTech\DataGrid\Exception\InvalidDefinitionException('Select filters need an explicit option allowlist.');
        }
        if ($kind === 'range' && !in_array($rangeType, ['number', 'date'], true)) {
            throw new \GouveaTech\DataGrid\Exception\InvalidDefinitionException('Range filters must use number or date values.');
        }
        if (count($options) > 100) {
            throw new \GouveaTech\DataGrid\Exception\InvalidDefinitionException('A filter can define at most 100 options.');
        }
        foreach ($options as $value => $optionLabel) {
            if (preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/D', (string) $value) !== 1
                || strlen($optionLabel) > 200
            ) {
                throw new \GouveaTech\DataGrid\Exception\InvalidDefinitionException('Filter options must use short identifiers and labels at most 200 bytes.');
            }
        }
        $this->options = $options;
    }

    /** @return string|list<string>|array{0: string, 1: string}|null */
    public function normalize(mixed $value): string|array|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_array($value)) {
            if ($this->kind === 'range') {
                $from = $value['from'] ?? $value[0] ?? '';
                $to = $value['to'] ?? $value[1] ?? '';
                if ((!is_string($from) && !is_int($from) && !is_float($from)) || (!is_string($to) && !is_int($to) && !is_float($to))) {
                    throw new InvalidGridStateException('Range filter values must be scalar.');
                }
                $from = trim((string) $from);
                $to = trim((string) $to);
                if ($from === '' && $to === '') {
                    return null;
                }
                if ($from !== '') {
                    $this->assertRangeValue($from);
                }
                if ($to !== '') {
                    $this->assertRangeValue($to);
                }
                if ($from !== '' && $to !== '' && $from > $to) {
                    throw new InvalidGridStateException('Range filter start must not exceed its end.');
                }
                return [$from, $to];
            }
            if ($this->kind !== 'multi' || count($value) > 100) {
                throw new InvalidGridStateException('Filter value has an unexpected shape.');
            }
            $normalized = [];
            foreach ($value as $entry) {
                if (!is_string($entry) || !array_key_exists($entry, $this->options)) {
                    throw new InvalidGridStateException('Filter contains an option outside its allowlist.');
                }
                if (!in_array($entry, $normalized, true)) {
                    $normalized[] = $entry;
                }
            }
            return $normalized === [] ? null : $normalized;
        }
        if (!is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value)) {
            throw new InvalidGridStateException('Filter values must be scalar.');
        }
        $normalized = trim((string) $value);
        if ($normalized === '') {
            return null;
        }
        if ($this->kind === 'select') {
            if (!array_key_exists($normalized, $this->options)) {
                throw new InvalidGridStateException('Filter option is outside its allowlist.');
            }
            return $normalized;
        }
        if ($this->kind === 'boolean' && !in_array($normalized, ['0', '1'], true)) {
            throw new InvalidGridStateException('Boolean filters accept only 0 or 1.');
        }
        if ($this->kind === 'nullable' && !in_array($normalized, ['null', 'not_null'], true)) {
            throw new InvalidGridStateException('Nullable filters accept null or not_null.');
        }
        $this->assertScalarFilterValue($normalized);
        return $normalized;
    }

    private function assertScalarFilterValue(string $value): void
    {
        if (strlen($value) > 200 || !GridDefinition::isSafeText($value)) {
            throw new InvalidGridStateException('Filter values must be valid UTF-8 without control characters and at most 200 bytes.');
        }
        if ($this->kind === 'number' && preg_match('/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]{1,8})?\z/D', $value) !== 1) {
            throw new InvalidGridStateException('Numeric filters require a finite decimal value.');
        }
        if ($this->kind === 'date') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
                throw new InvalidGridStateException('Date filters require a valid YYYY-MM-DD value.');
            }
        }
    }

    private function assertRangeValue(string $value): void
    {
        if (strlen($value) > 200 || !GridDefinition::isSafeText($value)) {
            throw new InvalidGridStateException('Range values must be valid UTF-8 without control characters and at most 200 bytes.');
        }
        if ($this->rangeType === 'number' && preg_match('/\\A-?(?:0|[1-9][0-9]*)(?:\\.[0-9]{1,8})?\\z/D', $value) !== 1) {
            throw new InvalidGridStateException('Numeric range filters require finite decimal values.');
        }
        if ($this->rangeType === 'date') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
                throw new InvalidGridStateException('Date ranges require valid YYYY-MM-DD values.');
            }
        }
    }
}
