# DataGrid internationalization

> This documents the unreleased change (P1 GT-FRAMEWORK-084, audited and corrected in P2 GT-FRAMEWORK-085) prepared for a later compatible patch release. Packagist 0.1.0 remains the current public version until the separate release and public-consumer missions complete.

## Select a locale per grid

`GridBuilder::locale(string $locale): self` accepts exactly `en-US` and `pt-BR`. The default is `en-US`, which preserves the 0.1.0 interface. `build()` stores the choice in the final, optional `GridDefinition::$locale` constructor parameter. A direct `GridDefinition` consumer can also use the named `locale` argument. Unsupported values throw `InvalidDefinitionException` while the definition is configured.

```php
$definition = (new GridBuilder('clientes', 'Clientes'))
    ->locale('pt-BR')
    ->column('nome', 'Nome', 'name')
    ->build();

echo (new DataGrid($definition, $source))->render($_GET, ['baseUrl' => '/clientes']);
```

Locale belongs to each immutable definition. Two grids can render different languages in the same request, including through one shared `HtmlGridRenderer`. There is no mutable global setting, request singleton or tenant-wide side effect.

## What DataGrid translates

Built-in catalogs cover search labels and accessible names, page-size controls, column visibility prompts, Apply and Clear controls, generic filter choices and range endpoints, default boolean-cell labels, selection and action headings, singular/plural result summaries, sort and record-selection accessible names, empty results, bulk-action controls, the default destructive-action confirmation, and pagination text and accessible names.

Text supplied by the application remains unchanged: grid titles; column, filter and filter-option labels; action labels; the configured `GridColumn::$emptyValue`; other cell values; output from a custom `CellFormatterInterface`; and explicitly supplied action confirmation labels. Query parameter names, submitted values, action IDs, element IDs, CSS classes, `aria-sort` values and pagination behavior do not depend on the locale. CSV export remains data-oriented and keeps its existing output format.

When an action's confirmation label is omitted, DataGrid localizes the legacy default `Confirm this action`. Passing a string keeps that application text unchanged, including when it is the old English phrase. HTML and attribute escaping still occurs through `gouveatech/ui` after translation and interpolation.

## Optional I18n integration

`gouveatech/i18n:^0.1.0` is suggested and used as a development dependency for contract tests. It is not in `require` and is not needed to render either built-in locale. To supply application-managed overrides, pass an I18n catalog loader as the renderer's second constructor argument:

```php
use GouveaTech\I18n\Catalog\FileCatalogLoader;

$renderer = new HtmlGridRenderer(catalogs: new FileCatalogLoader(__DIR__ . '/translations'));
$grid = new DataGrid($definition, $source, $renderer);
```

For each render the renderer loads one catalog, `load($definition->locale, 'datagrid')`, and looks up each message key in it. Catalog entries use the I18n nested catalog structure, for example:

```php
[
    'search' => ['label' => 'Pesquisar'],
    'pagination' => ['next' => 'Avançar'],
]
```

`GridMessages::keys()` lists the 32 overridable keys. Placeholders such as `{title}`, `{label}`, `{id}`, `{count}`, `{page}` and `{pages}` are substituted by DataGrid in a single pass, so a value that itself contains `{label}` is never expanded again.

Only the grid's exact locale is read. DataGrid deliberately does not accept an I18n `TranslatorInterface`: a translator follows its fallback chain (by default to `en-US`), so an application's English catalog would replace the built-in Brazilian Portuguese labels of a `pt-BR` grid. A parent language (`pt`) or another locale is therefore never consulted. A missing catalog (`null`) or a missing key is a legitimate absence and uses the built-in message for the same locale. Everything else surfaces to the application instead of being hidden by the fallback: an exception thrown by the loader, an `InvalidCatalogException` for a key that resolves to a nested map, and an `InvalidGridStateException` for a plural map, a blank message (empty, whitespace or invisible characters only), invalid UTF-8 or a message over 65,536 bytes. DataGrid does not use ICU or plural APIs, so `ext-intl` is not needed.

## Custom cell formatters

Output from a custom `CellFormatterInterface` remains application content. A formatter that decorates `DefaultCellFormatter` (for example to format money and delegate everything else) can implement `LocalizedCellFormatterInterface`. The renderer then calls `formatLocalized($column, $value, $record, $messages)` with the grid's `GridMessages`, and the decorator passes it to `DefaultCellFormatter::formatLocalized()` to keep `Sim`/`Não` in a `pt-BR` grid. `DefaultCellFormatter::format()` keeps the 0.1.0 English labels.

## Admin integration status

Admin 0.1.0's `AdminGridFactory` reconstructs a `GridDefinition` from the original fields and does not pass the new locale property. Therefore, the DataGrid API can render `pt-BR` now, but Admin's published adapter must be updated in its own authorized change before the existing Admin screens can claim Portuguese DataGrid controls. This DataGrid change does not modify Admin or claim that integration is already fixed.

The P2 audit proved, in a disposable consumer of Admin 0.1.0 with this DataGrid candidate, that a `pt-BR` resource grid still renders `Rows per page`, `Search Itens`, `Actions` and `Confirm this action`, while every Admin flow keeps working. Admin also passes its own default `ResourceActionDefinition::$confirmationLabel` (`Confirm this action`) as an explicit string, which DataGrid must treat as application text. The minimal Admin change is to require `gouveatech/datagrid:^0.1.1`, pass `locale: $baseGrid->locale` when it rebuilds the definition, and pass `null` instead of its default confirmation label (for example by making that property nullable). With those two lines the same consumer rendered `Linhas por página`, `Buscar Itens`, `Ações`, `Confirmar esta ação` and `registros; página`. Admin's change should carry regression tests for a `pt-BR` and an `en-US` resource grid on the same panel, the localized default confirmation next to an explicit custom one, the unchanged English output of an Admin 0.1.0 resource that sets no locale, and the existing authorization, tenant and replay flows.

## Compatibility and release status

The locale constructor argument is appended after existing `GridDefinition` parameters, the builder method is additive, and `HtmlGridRenderer` retains its existing first formatter parameter while adding an optional second catalog loader. `LocalizedCellFormatterInterface` is a new, opt-in interface; `CellFormatterInterface` is unchanged. Existing builders and renderers default to the same English UI. Existing string confirmation labels remain accepted and retain their text.

This documentation describes the unreleased working tree only. It does not declare a 0.1.1 tag, GitHub Release or Packagist publication.
