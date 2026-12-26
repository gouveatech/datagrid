# DataGrid internationalization

> This documents the unreleased P1 change prepared for a later compatible patch release. Packagist 0.1.0 remains the current public version until the separate P2, release and public-consumer missions complete.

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

`gouveatech/i18n:^0.1.0` is suggested and used as a development dependency for contract tests. It is not in `require` and is not needed to render either built-in locale. To supply application-managed translations, pass an I18n translator as the renderer's second constructor argument:

```php
$renderer = new HtmlGridRenderer(translator: $translator);
$grid = new DataGrid($definition, $source, $renderer);
```

The renderer calls `TranslatorInterface::translate()` with the message key, interpolation parameters, domain `datagrid`, and the explicit definition locale. Catalog entries use the I18n nested catalog structure, for example:

```php
[
    'search' => ['label' => 'Pesquisar'],
    'pagination' => ['next' => 'Avançar'],
]
```

If the I18n translator returns a missing key or throws `MissingTranslationException`, DataGrid uses the corresponding built-in message. Other translator errors are allowed to surface to the application. Translation output must be valid UTF-8 and is bounded to 65,536 bytes per message. DataGrid uses `translate()`, not I18n plural/ICU APIs, for the supported English and Brazilian Portuguese strings; basic rendering does not require `ext-intl`.

## Admin integration status

Admin 0.1.0's `AdminGridFactory` reconstructs a `GridDefinition` from the original fields and does not pass the new locale property. Therefore, the DataGrid API can render `pt-BR` now, but Admin's published adapter must be updated in its own authorized change before the existing Admin screens can claim Portuguese DataGrid controls. This mission does not change Admin or claim that integration is already fixed.

## Compatibility and release status

The locale constructor argument is appended after existing `GridDefinition` parameters, the builder method is additive, and `HtmlGridRenderer` retains its existing first formatter parameter while adding an optional second translator. Existing builders and renderers default to the same English UI. Existing string confirmation labels remain accepted and retain their text.

This documentation describes the unreleased P1 working tree only. It does not declare a 0.1.1 tag, GitHub Release or Packagist publication.
