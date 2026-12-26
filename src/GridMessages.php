<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidDefinitionException;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\I18n\Exception\MissingTranslationException;
use GouveaTech\I18n\Translation\TranslatorInterface;
use LogicException;

/** @internal Small built-in labels for the grid UI; application content remains consumer-owned. */
final class GridMessages
{
    public const DEFAULT_LOCALE = 'en-US';

    private const DOMAIN = 'datagrid';
    private const MAX_TRANSLATED_MESSAGE_BYTES = 65536;

    /** @var array<string, array<string, string>> */
    private const CATALOGS = [
        'en-US' => [
            'search.aria' => 'Search {title}',
            'search.label' => 'Search',
            'page_size.label' => 'Rows per page',
            'column.always_shown' => 'Always shown: {label}',
            'column.show' => 'Show {label}',
            'filters.apply' => 'Apply',
            'filters.clear' => 'Clear grid filters',
            'filter.any' => 'Any',
            'filter.no' => 'No',
            'filter.yes' => 'Yes',
            'filter.is_empty' => 'Is empty',
            'filter.has_value' => 'Has value',
            'filter.from' => 'From',
            'filter.to' => 'To',
            'value.boolean_yes' => 'Yes',
            'value.boolean_no' => 'No',
            'selection.column' => 'Select',
            'actions.column' => 'Actions',
            // Keep the 0.1.0 English summary byte-for-byte compatible, including its historical plural form for one row.
            'summary.one' => '{count} records; page {page} of {pages}.',
            'summary.other' => '{count} records; page {page} of {pages}.',
            'sort.by' => 'Sort by {label}',
            'selection.record' => 'Select record {id}',
            'results.empty' => 'No records match this view.',
            'bulk.action' => 'Bulk action',
            'bulk.apply' => 'Apply to selected rows',
            'action.confirm_default' => 'Confirm this action',
            'pagination.previous_aria' => 'Previous page',
            'pagination.previous' => 'Previous',
            'pagination.page' => 'Page {page}',
            'pagination.next_aria' => 'Next page',
            'pagination.next' => 'Next',
            'pagination.navigation' => 'Grid pages',
        ],
        'pt-BR' => [
            'search.aria' => 'Buscar {title}',
            'search.label' => 'Buscar',
            'page_size.label' => 'Linhas por página',
            'column.always_shown' => 'Sempre visível: {label}',
            'column.show' => 'Exibir {label}',
            'filters.apply' => 'Aplicar',
            'filters.clear' => 'Limpar filtros da grade',
            'filter.any' => 'Qualquer',
            'filter.no' => 'Não',
            'filter.yes' => 'Sim',
            'filter.is_empty' => 'Está vazio',
            'filter.has_value' => 'Possui valor',
            'filter.from' => 'De',
            'filter.to' => 'Até',
            'value.boolean_yes' => 'Sim',
            'value.boolean_no' => 'Não',
            'selection.column' => 'Selecionar',
            'actions.column' => 'Ações',
            'summary.one' => '{count} registro; página {page} de {pages}.',
            'summary.other' => '{count} registros; página {page} de {pages}.',
            'sort.by' => 'Ordenar por {label}',
            'selection.record' => 'Selecionar registro {id}',
            'results.empty' => 'Nenhum registro corresponde a esta visualização.',
            'bulk.action' => 'Ação em lote',
            'bulk.apply' => 'Aplicar aos registros selecionados',
            'action.confirm_default' => 'Confirmar esta ação',
            'pagination.previous_aria' => 'Página anterior',
            'pagination.previous' => 'Anterior',
            'pagination.page' => 'Página {page}',
            'pagination.next_aria' => 'Próxima página',
            'pagination.next' => 'Próxima',
            'pagination.navigation' => 'Páginas da grade',
        ],
    ];

    public function __construct(
        private readonly string $locale,
        private readonly ?TranslatorInterface $translator = null,
    ) {
        if (!self::isSupportedLocale($locale)) {
            throw new InvalidDefinitionException('Grid locale is not supported; expected en-US or pt-BR.');
        }
    }

    public static function isSupportedLocale(string $locale): bool
    {
        return isset(self::CATALOGS[$locale]);
    }

    /** @param array<string, int|string> $parameters */
    public function text(string $key, array $parameters = []): string
    {
        $template = self::CATALOGS[$this->locale][$key] ?? self::CATALOGS[self::DEFAULT_LOCALE][$key] ?? null;
        if (!is_string($template)) {
            throw new LogicException('A built-in DataGrid translation key is not defined.');
        }

        if ($this->translator !== null) {
            try {
                $translated = $this->translator->translate($key, $parameters, self::DOMAIN, $this->locale);
            } catch (MissingTranslationException) {
                $translated = $key;
            }

            if ($translated !== $key) {
                if (strlen($translated) > self::MAX_TRANSLATED_MESSAGE_BYTES || preg_match('//u', $translated) !== 1) {
                    throw new InvalidGridStateException('Grid translations must be valid UTF-8 and no longer than 65536 bytes.');
                }
                return $translated;
            }
        }

        $replacements = [];
        foreach ($parameters as $name => $value) {
            $replacements['{' . $name . '}'] = (string) $value;
        }

        return strtr($template, $replacements);
    }
}
