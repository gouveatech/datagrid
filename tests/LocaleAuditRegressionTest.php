<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Tests;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Fiber;
use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\CallbackGridExportAuthorizer;
use GouveaTech\DataGrid\CallbackRecordAuthorizer;
use GouveaTech\DataGrid\CellFormatterInterface;
use GouveaTech\DataGrid\CsrfVerifierInterface;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\DefaultCellFormatter;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridColumn;
use GouveaTech\DataGrid\GridCsvExporter;
use GouveaTech\DataGrid\GridDefinition;
use GouveaTech\DataGrid\GridMessages;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\DataGrid\HtmlGridRenderer;
use GouveaTech\DataGrid\LocalizedCellFormatterInterface;
use GouveaTech\I18n\Catalog\ArrayCatalogLoader;
use GouveaTech\I18n\Catalog\Catalog;
use GouveaTech\I18n\Catalog\CatalogLoaderInterface;
use GouveaTech\I18n\Exception\InvalidCatalogException;
use GouveaTech\Ui\Html\TrustedHtml;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Regressions for the defects found by the independent P2 audit of the DataGrid localization (GT-FRAMEWORK-085). */
final class LocaleAuditRegressionTest extends TestCase
{
    /** D1: an application's en-US catalog, reached through an I18n fallback chain, replaced built-in pt-BR labels. */
    public function testApplicationCatalogForAnotherLocaleNeverReplacesBuiltInBrazilianLabels(): void
    {
        $catalogs = new ArrayCatalogLoader([
            'en-US' => ['datagrid' => ['search' => ['label' => 'Find'], 'filters' => ['apply' => 'Go'], 'pagination' => ['next' => 'Forward']]],
            'pt-BR' => ['datagrid' => ['search' => ['label' => 'Pesquisar']]],
            'pt' => ['datagrid' => ['filters' => ['apply' => 'Aplicar (pt)']]],
        ]);
        $renderer = new HtmlGridRenderer(catalogs: $catalogs);
        $portuguese = $this->render($this->fullDefinition('pt-BR'), $renderer);
        $english = $this->render($this->fullDefinition('en-US'), $renderer);

        self::assertStringContainsString('>Pesquisar</label>', $portuguese, 'An exact-locale override applies.');
        self::assertStringContainsString('>Aplicar</button>', $portuguese, 'A parent-language catalog is not consulted.');
        self::assertStringContainsString('>Próxima</a>', $portuguese);
        foreach (['Find', 'Go', 'Forward', 'Aplicar (pt)'] as $foreign) {
            self::assertStringNotContainsString('>' . $foreign . '<', $portuguese);
        }
        self::assertStringContainsString('>Find</label>', $english);
        self::assertStringContainsString('>Go</button>', $english);
        self::assertStringContainsString('>Forward</a>', $english);
        self::assertStringNotContainsString('Pesquisar', $english);
    }

    /** D2: a blank override left a control or an accessible name without text. */
    public function testBlankCatalogMessagesAreRejectedInsteadOfRenderingEmptyLabels(): void
    {
        foreach (['', '   ', "\u{200B}", "\u{00A0}\t"] as $blank) {
            $renderer = new HtmlGridRenderer(catalogs: new ArrayCatalogLoader(['pt-BR' => ['datagrid' => ['search' => ['aria' => $blank]]]]));
            try {
                $this->render($this->fullDefinition('pt-BR'), $renderer);
                self::fail('A blank grid translation must be rejected: ' . bin2hex($blank));
            } catch (InvalidGridStateException $exception) {
                self::assertSame('Grid translations cannot be blank.', $exception->getMessage());
            }
        }
    }

    /** D3: a decorator delegating to DefaultCellFormatter could not obtain localized boolean labels. */
    public function testLocalizedFormatterDecoratorKeepsBrazilianBooleansWhilePlainFormatterIsUnchanged(): void
    {
        $decorator = new class implements LocalizedCellFormatterInterface {
            private DefaultCellFormatter $inner;

            public function __construct()
            {
                $this->inner = new DefaultCellFormatter();
            }

            public function format(GridColumn $column, mixed $value, array $record): TrustedHtml
            {
                return $this->inner->format($column, $value, $record);
            }

            public function formatLocalized(GridColumn $column, mixed $value, array $record, GridMessages $messages): TrustedHtml
            {
                return $column->id === 'amount' ? TrustedHtml::text('R$ ' . (is_int($value) ? (string) $value : '?')) : $this->inner->formatLocalized($column, $value, $record, $messages);
            }
        };
        $definition = (new GridBuilder('flags', 'Flags'))->locale('pt-BR')
            ->column('enabled', 'Habilitado', 'enabled', type: 'boolean')
            ->column('amount', 'Valor', 'amount')
            ->build();
        $source = new ArrayDataSource([['id' => 1, 'enabled' => true, 'amount' => 5], ['id' => 2, 'enabled' => false, 'amount' => 7]]);
        $html = (string) (new DataGrid($definition, $source, new HtmlGridRenderer($decorator)))->render();

        self::assertStringContainsString('>Sim</td>', $html);
        self::assertStringContainsString('>Não</td>', $html);
        self::assertStringContainsString('>R$ 5</td>', $html);
        self::assertStringNotContainsString('>Yes</td>', $html);

        // The legacy entry point of DefaultCellFormatter keeps the 0.1.0 English output byte for byte.
        $column = new GridColumn('enabled', 'Enabled', 'enabled', type: 'boolean');
        self::assertSame('Yes', (string) (new DefaultCellFormatter())->format($column, true, []));
        self::assertSame('No', (string) (new DefaultCellFormatter())->format($column, false, []));
        self::assertSame('Sim', (string) (new DefaultCellFormatter())->formatLocalized($column, true, [], new GridMessages('pt-BR')));

        $plain = new class implements CellFormatterInterface {
            public function format(GridColumn $column, mixed $value, array $record): TrustedHtml
            {
                return TrustedHtml::text($value === true ? 'on' : 'off');
            }
        };
        $plainHtml = (string) (new DataGrid($definition, $source, new HtmlGridRenderer($plain)))->render();
        self::assertStringContainsString('>on</td>', $plainHtml);
        self::assertStringNotContainsString('>Sim</td>', $plainHtml);
    }

    public function testEveryInternalMessageIsTranslatedAndBothCatalogsHaveTheSameKeys(): void
    {
        $english = [];
        foreach (GridMessages::keys() as $key) {
            $en = (new GridMessages('en-US'))->text($key);
            $pt = (new GridMessages('pt-BR'))->text($key);
            self::assertNotSame($en, $pt, 'Untranslated pt-BR message: ' . $key);
            $english[$key] = $en;
        }
        self::assertCount(32, $english);

        $html = $this->render($this->fullDefinition('pt-BR'), new HtmlGridRenderer(), page: '2');
        $texts = $this->visibleTexts($html);
        foreach ($english as $key => $message) {
            $pattern = '/\A' . preg_replace('/\\\{[a-z]+\\\}/', '.+', preg_quote($message, '/')) . '\z/su';
            foreach ($texts as $text) {
                self::assertDoesNotMatchRegularExpression($pattern, $text, 'English built-in "' . $key . '" leaked into pt-BR: ' . $text);
            }
        }
        foreach (['Buscar', 'Linhas por página', 'Sempre visível: Nome', 'Exibir Ativo', 'Aplicar', 'Limpar filtros da grade', 'Qualquer', 'Sim', 'Não', 'Está vazio', 'Possui valor', 'De', 'Até', 'Selecionar', 'Ações', 'Ordenar por Nome', 'Selecionar registro 26', 'Ação em lote', 'Aplicar aos registros selecionados', 'Confirmar esta ação', 'Página anterior', 'Anterior', 'Página 2', 'Próxima página', 'Próxima', 'Páginas da grade', '60 registros; página 2 de 3.'] as $expected) {
            self::assertContains($expected, $texts, 'Missing pt-BR text: ' . $expected);
        }
        $empty = $this->render($this->fullDefinition('pt-BR'), new HtmlGridRenderer(), rows: []);
        self::assertContains('Nenhum registro corresponde a esta visualização.', $this->visibleTexts($empty));
        self::assertContains('0 registros; página 1 de 1.', $this->visibleTexts($empty));
    }

    public function testLocaleChangesOnlyTextNeverNamesValuesUrlsOrIdentifiers(): void
    {
        $query = ['gtg_audit_page' => '2', 'gtg_audit_sort' => 'name:desc', 'gtg_audit_f_ok' => '1', 'gtg_audit_q' => '1', 'locale' => 'en-US', 'gtg_audit_locale' => 'en-US'];
        $pt = $this->render($this->fullDefinition('pt-BR'), new HtmlGridRenderer(), query: $query);
        $en = $this->render($this->fullDefinition('en-US'), new HtmlGridRenderer(), query: $query);

        self::assertStringContainsString('Linhas por página', $pt, 'Request parameters cannot switch the definition locale.');
        self::assertSame($this->structure($en), $this->structure($pt));
    }

    public function testSameRendererKeepsLocalesApartAcrossOrderRequestsAndFibers(): void
    {
        $renderer = new HtmlGridRenderer(catalogs: new ArrayCatalogLoader(['pt-BR' => ['datagrid' => ['filters' => ['apply' => 'Filtrar']]]]));
        $pt = fn (): string => $this->render($this->fullDefinition('pt-BR'), $renderer);
        $en = fn (): string => $this->render($this->fullDefinition('en-US'), $renderer);
        $first = [$pt(), $en()];
        $reverse = [$en(), $pt()];
        self::assertSame($first[0], $reverse[1]);
        self::assertSame($first[1], $reverse[0]);
        self::assertStringContainsString('>Filtrar</button>', $first[0]);
        self::assertStringContainsString('>Apply</button>', $first[1]);

        $fibers = [];
        foreach (['pt-BR', 'en-US', 'pt-BR', 'en-US'] as $locale) {
            $fibers[] = [$locale, new Fiber(function () use ($locale, $renderer): string {
                $before = $this->render($this->fullDefinition($locale), $renderer);
                Fiber::suspend();
                return $before . $this->render($this->fullDefinition($locale), $renderer);
            })];
        }
        foreach ($fibers as [, $fiber]) {
            $fiber->start();
        }
        foreach ($fibers as [, $fiber]) {
            $fiber->resume();
        }
        foreach ($fibers as [$locale, $fiber]) {
            $output = $fiber->getReturn();
            self::assertIsString($output);
            self::assertSame(($locale === 'pt-BR' ? $first[0] : $first[1]) . ($locale === 'pt-BR' ? $first[0] : $first[1]), $output);
        }
    }

    public function testHostileCatalogValuesPlaceholdersAndConsumerTextStayEscapedText(): void
    {
        $renderer = new HtmlGridRenderer(catalogs: new ArrayCatalogLoader(['pt-BR' => ['datagrid' => [
            'search' => ['aria' => '"><svg onload=alert(1)> {title} {label} {unknown}'],
            'column' => ['show' => "<b>{label}</b>' onfocus='x"],
            'selection' => ['record' => 'Selecionar {id}" autofocus="'],
        ]]]));
        $definition = (new GridBuilder('audit', 'T {label} "><img src=x onerror=1>'))->locale('pt-BR')
            ->column('name', 'Nome', 'name', sortable: true)
            ->column('ok', '{title}<i>', 'ok', type: 'boolean')
            ->action('pause', 'Pausar', '/actions', static fn (array $ids): string => 'ok', bulk: true)
            ->build();
        $html = (string) (new DataGrid($definition, new ArrayDataSource([['id' => '"><x>', 'name' => '<script>n</script>', 'ok' => true]]), $renderer))->render([], ['csrfToken' => 'token']);

        self::assertStringNotContainsString('<svg', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertStringNotContainsString('<i>', $html);
        self::assertStringNotContainsString('<x>', $html);
        self::assertStringNotContainsString("' onfocus='", $html);
        self::assertStringNotContainsString('" autofocus="', $html);
        // Interpolation is a single pass: a title containing "{label}" is not expanded a second time.
        self::assertStringContainsString('aria-label="&quot;&gt;&lt;svg onload=alert(1)&gt; T {label} &quot;&gt;&lt;img src=x onerror=1&gt; {label} {unknown}"', $html);
        $dom = $this->dom($html);
        $label = $this->first(new DOMXPath($dom), '//input[@type="search"]');
        self::assertInstanceOf(DOMElement::class, $label);
        self::assertSame('"><svg onload=alert(1)> T {label} "><img src=x onerror=1> {label} {unknown}', $label->getAttribute('aria-label'));
    }

    public function testLoaderAndCatalogFailuresSurfaceInsteadOfFallingBack(): void
    {
        $failing = new class implements CatalogLoaderInterface {
            public function load(string $locale, string $domain): ?Catalog
            {
                throw new RuntimeException('catalog storage is unavailable');
            }
        };
        try {
            $this->render($this->fullDefinition('pt-BR'), new HtmlGridRenderer(catalogs: $failing));
            self::fail('A failing catalog provider must not be hidden by the built-in fallback.');
        } catch (RuntimeException $exception) {
            self::assertSame('catalog storage is unavailable', $exception->getMessage());
        }

        try {
            $this->render($this->fullDefinition('pt-BR'), new HtmlGridRenderer(catalogs: new ArrayCatalogLoader(['pt-BR' => ['datagrid' => ['search' => ['label' => ['one' => 'x', 'other' => 'y']]]]])));
            self::fail('A plural map is not a plain grid message.');
        } catch (InvalidGridStateException $exception) {
            self::assertSame('Grid catalog entries must be plain messages, not plural maps.', $exception->getMessage());
        }

        $this->expectException(InvalidCatalogException::class);
        $this->render($this->fullDefinition('pt-BR'), new HtmlGridRenderer(catalogs: new ArrayCatalogLoader(['pt-BR' => ['datagrid' => ['search' => ['label' => ['deep' => 'x']]]]])));
    }

    public function testCatalogIsLoadedOncePerRenderAndAbsenceIsLegitimate(): void
    {
        $loader = new class implements CatalogLoaderInterface {
            /** @var list<string> */
            public array $calls = [];

            public function load(string $locale, string $domain): ?Catalog
            {
                $this->calls[] = $locale . '/' . $domain;
                return null;
            }
        };
        $renderer = new HtmlGridRenderer(catalogs: $loader);
        self::assertSame($this->render($this->fullDefinition('pt-BR'), new HtmlGridRenderer()), $this->render($this->fullDefinition('pt-BR'), $renderer));
        $this->render($this->fullDefinition('en-US'), $renderer);
        self::assertSame(['pt-BR/datagrid', 'en-US/datagrid'], $loader->calls);
    }

    public function testActionsCsrfAuthorizationAndCsvAreLocaleIndependent(): void
    {
        $results = [];
        foreach (['en-US', 'pt-BR'] as $locale) {
            $definition = $this->fullDefinition($locale);
            $source = new ArrayDataSource($this->rows());
            $grid = new DataGrid($definition, $source);
            $html = (string) $grid->render([], ['csrfToken' => 'token']);
            $xpath = new DOMXPath($this->dom($html));
            $form = $this->first($xpath, '//form[contains(@class,"gt-datagrid__row-action")]');
            $fields = $xpath->query('.//input|.//button', $form);
            self::assertNotFalse($fields);
            $post = [];
            foreach ($fields as $field) {
                self::assertInstanceOf(DOMElement::class, $field);
                if ($field->getAttribute('name') !== '') {
                    $post[$field->getAttribute('name')] = $field->getAttribute('value');
                }
            }
            $csrf = new class implements CsrfVerifierInterface {
                public function verify(mixed $candidate): bool
                {
                    return $candidate === 'token';
                }
            };
            $allow = new CallbackRecordAuthorizer(static fn (): bool => true);
            $deny = new CallbackRecordAuthorizer(static fn (): bool => false);
            $outcome = [];
            foreach ([['csrf' => 'token', 'confirmed' => true, 'auth' => $allow], ['csrf' => 'token', 'confirmed' => false, 'auth' => $allow], ['csrf' => 'forged', 'confirmed' => true, 'auth' => $allow], ['csrf' => 'token', 'confirmed' => true, 'auth' => $deny]] as $case) {
                $attempt = $post;
                $attempt['csrf_token'] = $case['csrf'];
                if (!$case['confirmed']) {
                    unset($attempt[array_values(array_filter(array_keys($attempt), static fn (string $name): bool => str_ends_with($name, '_confirmed')))[0]]);
                }
                try {
                    $outcome[] = $grid->handleAction($attempt, 'POST', $csrf, $case['auth'])->value;
                } catch (\Throwable $exception) {
                    $outcome[] = $exception::class . ': ' . $exception->getMessage();
                }
            }
            $csv = '';
            $query = new GridQuery($definition, $definition->stateFromQuery([]));
            foreach ((new GridCsvExporter())->stream($query, $source, new CallbackGridExportAuthorizer(static fn (): bool => true)) as $chunk) {
                $csv .= $chunk;
            }
            $results[$locale] = ['post' => $post, 'outcome' => $outcome, 'csv' => $csv];
        }
        self::assertSame('deleted 1', $results['pt-BR']['outcome'][0]);
        self::assertSame($results['en-US'], $results['pt-BR']);
        self::assertStringContainsString(',Yes', $results['pt-BR']['csv'], 'CSV stays data-oriented and unchanged.');
    }

    #[RunInSeparateProcess]
    public function testBuiltInLocalesRenderWithoutLoadingAnyI18nClass(): void
    {
        $html = $this->render($this->fullDefinition('pt-BR'), new HtmlGridRenderer());
        self::assertStringContainsString('Linhas por página', $html);
        $loaded = array_filter(
            array_merge(get_declared_classes(), get_declared_interfaces()),
            static fn (string $name): bool => str_starts_with($name, 'GouveaTech\\I18n\\'),
        );
        self::assertSame([], array_values($loaded));
    }

    private function fullDefinition(string $locale): GridDefinition
    {
        return (new GridBuilder('audit', 'Pedidos'))->locale($locale)
            ->column('name', 'Nome', 'name', sortable: true)
            ->column('ok', 'Ativo', 'ok', type: 'boolean')
            ->column('note', 'Nota', 'note')
            ->filter('ok', 'Ativo', 'ok', 'boolean')
            ->filter('note', 'Nota', 'note', 'nullable')
            ->filter('state', 'Situação', 'state', 'select', ['open' => 'Aberto'])
            ->filter('n', 'Número', 'n', 'range')
            ->action('del', 'Excluir', '/actions', static fn (array $record): string => 'deleted ' . (is_int($record['id']) ? (string) $record['id'] : '?'), destructive: true)
            ->action('purge', 'Remover', '/actions', static fn (array $records): string => 'purged ' . count($records), bulk: true, destructive: true)
            ->searchable('name')
            ->pageSizes([25], 25)
            ->build();
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return array_map(static fn (int $i): array => ['id' => $i, 'name' => 'Nome ' . $i, 'ok' => $i % 2 === 0, 'note' => $i % 3 === 0 ? null : 'n' . $i, 'state' => 'open', 'n' => $i], range(1, 60));
    }

    /**
     * @param array<string, string>|null $query
     * @param list<array<string, mixed>>|null $rows
     */
    private function render(GridDefinition $definition, HtmlGridRenderer $renderer, ?array $query = null, ?array $rows = null, string $page = '1'): string
    {
        $query ??= ['gtg_' . $definition->id . '_page' => $page];
        return (string) (new DataGrid($definition, new ArrayDataSource($rows ?? $this->rows()), $renderer))->render($query, ['csrfToken' => 'token']);
    }

    private function first(DOMXPath $xpath, string $expression): DOMElement
    {
        $nodes = $xpath->query($expression);
        self::assertNotFalse($nodes);
        $node = $nodes->item(0);
        self::assertInstanceOf(DOMElement::class, $node);
        return $node;
    }

    private function dom(string $html): DOMDocument
    {
        $dom = new DOMDocument();
        self::assertTrue($dom->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING));
        return $dom;
    }

    /** @return list<string> Text nodes plus every accessible name and responsive cell label. */
    private function visibleTexts(string $html): array
    {
        $texts = [];
        $xpath = new DOMXPath($this->dom($html));
        foreach ($xpath->query('//text()') ?: [] as $node) {
            $text = trim((string) $node->nodeValue);
            if ($text !== '') {
                $texts[] = $text;
            }
        }
        foreach ($xpath->query('//@aria-label|//@data-label|//@title|//@placeholder') ?: [] as $attribute) {
            $texts[] = trim((string) $attribute->nodeValue);
        }
        return $texts;
    }

    /** @return list<string> Every element with its non-text attributes, in document order. */
    private function structure(string $html): array
    {
        $structure = [];
        foreach ((new DOMXPath($this->dom($html)))->query('//*') ?: [] as $element) {
            self::assertInstanceOf(DOMElement::class, $element);
            $attributes = [];
            foreach ($element->attributes ?? [] as $attribute) {
                if (!in_array($attribute->nodeName, ['aria-label', 'data-label'], true)) {
                    $attributes[] = $attribute->nodeName . '=' . $attribute->nodeValue;
                }
            }
            $structure[] = $element->nodeName . ' ' . implode(' ', $attributes);
        }
        return $structure;
    }
}
