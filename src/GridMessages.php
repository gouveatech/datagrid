<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidDefinitionException;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\I18n\Catalog\Catalog;
use GouveaTech\I18n\Catalog\CatalogLoaderInterface;
use LogicException;

/**
 * The built-in labels of one grid's interface, in that grid's locale; application content remains consumer-owned.
 *
 * An optional I18n catalog loader may override a message for the exact same locale. The lookup never follows another
 * locale's catalog, so an application's English fallback cannot replace the built-in Brazilian Portuguese labels.
 */
final class GridMessages
{
    public const DEFAULT_LOCALE = 'en-US';
    public const DOMAIN = 'datagrid';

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

    private bool $catalogLoaded = false;
    private ?Catalog $catalog = null;

    public function __construct(
        public readonly string $locale = self::DEFAULT_LOCALE,
        private readonly ?CatalogLoaderInterface $catalogs = null,
    ) {
        if (!self::isSupportedLocale($locale)) {
            throw new InvalidDefinitionException('Grid locale is not supported; expected en-US or pt-BR.');
        }
    }

    public static function isSupportedLocale(string $locale): bool
    {
        return isset(self::CATALOGS[$locale]);
    }

    /** @return list<string> The message keys an application catalog may override in the `datagrid` domain. */
    public static function keys(): array
    {
        return array_keys(self::CATALOGS[self::DEFAULT_LOCALE]);
    }

    /** @param array<string, int|string> $parameters */
    public function text(string $key, array $parameters = []): string
    {
        $template = self::CATALOGS[$this->locale][$key] ?? null;
        if (!is_string($template)) {
            throw new LogicException('A built-in DataGrid translation key is not defined.');
        }
        $override = $this->override($key);
        if ($override !== null) {
            $template = $override;
        }

        $replacements = [];
        foreach ($parameters as $name => $value) {
            $replacements['{' . $name . '}'] = (string) $value;
        }

        // One pass: a value that itself contains "{label}" is never substituted again.
        return strtr($template, $replacements);
    }

    /** A missing catalog or key is a legitimate absence; any loader or catalog error is surfaced unchanged. */
    private function override(string $key): ?string
    {
        if ($this->catalogs === null) {
            return null;
        }
        if (!$this->catalogLoaded) {
            $this->catalog = $this->catalogs->load($this->locale, self::DOMAIN);
            $this->catalogLoaded = true;
        }
        $value = $this->catalog?->find($key);
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidGridStateException('Grid catalog entries must be plain messages, not plural maps.');
        }
        if (strlen($value) > self::MAX_TRANSLATED_MESSAGE_BYTES || preg_match('//u', $value) !== 1) {
            throw new InvalidGridStateException('Grid translations must be valid UTF-8 and no longer than 65536 bytes.');
        }
        // A blank label would leave a control or an accessible name without text.
        if (preg_match('/[^\s\p{Z}\p{Cc}\p{Cf}]/u', $value) !== 1) {
            throw new InvalidGridStateException('Grid translations cannot be blank.');
        }

        return $value;
    }
}
