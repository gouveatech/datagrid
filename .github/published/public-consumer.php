<?php

declare(strict_types=1);

// Functional proof of gouveatech/datagrid 0.1.1 as installed from Packagist. It lives outside the release tag and runs
// in a disposable consumer that requires only the published package (and, in the second pass, gouveatech/i18n).
// Every record, tenant and token is synthetic.

require getcwd() . '/vendor/autoload.php';

use Composer\InstalledVersions;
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
use GouveaTech\Ui\Html\TrustedHtml;

$expectedReference = getenv('RELEASE_SHA') ?: 'a0c00ea7a14210ca157b71f8dff27c4309f7a483';
$withI18n = interface_exists('GouveaTech\\I18n\\Catalog\\CatalogLoaderInterface');
$checks = [];
$check = static function (string $name, bool $passed) use (&$checks): void {
    $checks[$name] = $passed;
};

$check('installed version 0.1.1', InstalledVersions::getPrettyVersion('gouveatech/datagrid') === 'v0.1.1' || InstalledVersions::getPrettyVersion('gouveatech/datagrid') === '0.1.1');
$check('installed reference is the tag commit', InstalledVersions::getReference('gouveatech/datagrid') === $expectedReference);
$loadedFrom = str_replace('\\', '/', (string) (new ReflectionClass(GridBuilder::class))->getFileName());
$check('DataGrid loaded from vendor', str_contains($loadedFrom, '/vendor/gouveatech/datagrid/src/'));
$check('i18n presence matches the pass', $withI18n === (getenv('EXPECT_I18N') === '1'));

$tenants = [
    'alpha' => array_map(static fn (int $i): array => ['id' => 'a' . $i, 'tenant' => 'alpha', 'name' => 'Alpha Cliente ' . $i, 'active' => $i % 2 === 0, 'state' => $i % 3 === 0 ? 'paused' : 'open', 'amount' => $i * 10, 'note' => $i % 4 === 0 ? null : 'nota ' . $i], range(1, 30)),
    'beta' => [['id' => 'b1', 'tenant' => 'beta', 'name' => 'Beta Secreto', 'active' => true, 'state' => 'open', 'amount' => 1, 'note' => 'segredo']],
];
$definition = static function (string $locale, string $id = 'clientes'): GridDefinition {
    return (new GridBuilder($id, 'Clientes'))->locale($locale)
        ->column('name', 'Nome', 'name', sortable: true)
        ->column('active', 'Ativo', 'active', type: 'boolean')
        ->column('amount', 'Valor', 'amount', sortable: true)
        ->column('note', 'Nota', 'note')
        ->filter('state', 'Situação', 'state', 'select', ['open' => 'Aberto', 'paused' => 'Pausado'])
        ->filter('active', 'Ativo', 'active', 'boolean')
        ->filter('note', 'Nota', 'note', 'nullable')
        ->filter('amount', 'Valor', 'amount', 'range')
        ->action('archive', 'Arquivar', '/actions', static fn (array $record): string => 'archived ' . (string) $record['id'], destructive: true)
        ->action('pause', 'Pausar', '/actions', static fn (array $records): string => 'paused ' . count($records), bulk: true, destructive: true)
        ->searchable('name')
        ->pageSizes([10], 10)
        ->build();
};
$render = static function (GridDefinition $definition, array $rows, array $query = [], ?HtmlGridRenderer $renderer = null): string {
    return (string) (new DataGrid($definition, new ArrayDataSource($rows), $renderer ?? new HtmlGridRenderer()))->render($query, ['csrfToken' => 'synthetic-token', 'baseUrl' => '/clientes']);
};
$dom = static function (string $html): DOMXPath {
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($document);
};
$texts = static function (string $html) use ($dom): array {
    $xpath = $dom($html);
    $out = [];
    foreach ($xpath->query('//text()|//@aria-label|//@data-label') ?: [] as $node) {
        $text = trim((string) $node->nodeValue);
        if ($text !== '') {
            $out[] = $text;
        }
    }
    return $out;
};
$englishBuiltIns = [];
foreach (GridMessages::keys() as $key) {
    $englishBuiltIns[$key] = '/\A' . preg_replace('/\\\\\{[a-z]+\\\\\}/', '.+', preg_quote((new GridMessages('en-US'))->text($key), '/')) . '\z/su';
}
$hasEnglishBuiltIn = static function (array $texts) use ($englishBuiltIns): array {
    $found = [];
    foreach ($texts as $text) {
        foreach ($englishBuiltIns as $key => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                $found[] = $key . ': ' . $text;
            }
        }
    }
    return $found;
};

// Interface in both locales: controls, pagination, actions, confirmations, accessible names, empty states.
$pt = $render($definition('pt-BR'), $tenants['alpha'], ['gtg_clientes_page' => '2']);
$en = $render($definition('en-US'), $tenants['alpha'], ['gtg_clientes_page' => '2']);
$ptTexts = $texts($pt);
$enTexts = $texts($en);
$check('pt-BR has no English built-in text', $hasEnglishBuiltIn($ptTexts) === []);
foreach (['Buscar', 'Buscar Clientes', 'Linhas por página', 'Aplicar', 'Limpar filtros da grade', 'Qualquer', 'Sim', 'Não', 'Está vazio', 'Possui valor', 'De', 'Até', 'Selecionar', 'Ações', 'Ordenar por Nome', 'Selecionar registro a11', 'Ação em lote', 'Aplicar aos registros selecionados', 'Confirmar esta ação', 'Página anterior', 'Anterior', 'Página 2', 'Próxima página', 'Próxima', 'Páginas da grade', '30 registros; página 2 de 3.'] as $expected) {
    $check('pt-BR text: ' . $expected, in_array($expected, $ptTexts, true));
}
foreach (['Search', 'Search Clientes', 'Rows per page', 'Apply', 'Clear grid filters', 'Any', 'Yes', 'No', 'Select', 'Actions', 'Sort by Nome', 'Bulk action', 'Apply to selected rows', 'Confirm this action', 'Previous page', 'Next page', 'Grid pages', '30 records; page 2 of 3.'] as $expected) {
    $check('en-US text: ' . $expected, in_array($expected, $enTexts, true));
}
$check('en-US has no pt-BR text', array_intersect($enTexts, ['Buscar', 'Linhas por página', 'Ações', 'Próxima']) === []);
$ptEmpty = $texts($render($definition('pt-BR'), []));
$check('pt-BR empty state', in_array('Nenhum registro corresponde a esta visualização.', $ptEmpty, true) && in_array('0 registros; página 1 de 1.', $ptEmpty, true));
$check('en-US empty state', in_array('No records match this view.', $texts($render($definition('en-US'), [])), true));
$check('pt-BR singular summary', in_array('1 registro; página 1 de 1.', $texts($render($definition('pt-BR'), $tenants['beta'])), true));

// Search, filters, sorting and pagination give the same records whatever the locale.
$names = static function (string $html) use ($dom): array {
    $out = [];
    foreach ($dom($html)->query('//tbody/tr/td[@data-label="Nome"]') ?: [] as $cell) {
        $out[] = trim((string) $cell->textContent);
    }
    return $out;
};
$queries = [
    'search' => ['gtg_clientes_q' => 'Cliente 2'],
    'select filter' => ['gtg_clientes_f_state' => 'paused'],
    'boolean filter' => ['gtg_clientes_f_active' => '1'],
    'nullable filter' => ['gtg_clientes_f_note' => 'null'],
    'range filter' => ['gtg_clientes_f_amount_from' => '100', 'gtg_clientes_f_amount_to' => '150'],
    'sort desc' => ['gtg_clientes_sort' => 'amount:desc'],
    'page 3' => ['gtg_clientes_page' => '3'],
];
foreach ($queries as $name => $query) {
    $ptNames = $names($render($definition('pt-BR'), $tenants['alpha'], $query));
    $enNames = $names($render($definition('en-US'), $tenants['alpha'], $query));
    $check('same records in both locales: ' . $name, $ptNames !== [] && $ptNames === $enNames);
}
$check('search narrows', $names($render($definition('pt-BR'), $tenants['alpha'], ['gtg_clientes_q' => 'Cliente 2'])) === ['Alpha Cliente 2', 'Alpha Cliente 20', 'Alpha Cliente 21', 'Alpha Cliente 22', 'Alpha Cliente 23', 'Alpha Cliente 24', 'Alpha Cliente 25', 'Alpha Cliente 26', 'Alpha Cliente 27', 'Alpha Cliente 28']);
$check('sort desc first row', ($names($render($definition('pt-BR'), $tenants['alpha'], ['gtg_clientes_sort' => 'amount:desc']))[0] ?? '') === 'Alpha Cliente 30');
$check('tenant alpha grid never shows beta', !str_contains($pt, 'Beta Secreto') && !str_contains($pt, 'segredo'));

// Structure (names, values, URLs, ids, CSRF) does not depend on the locale.
$structure = static function (string $html) use ($dom): array {
    $out = [];
    foreach ($dom($html)->query('//*') ?: [] as $element) {
        $attributes = [];
        foreach ($element->attributes ?? [] as $attribute) {
            if (!in_array($attribute->nodeName, ['aria-label', 'data-label'], true)) {
                $attributes[] = $attribute->nodeName . '=' . $attribute->nodeValue;
            }
        }
        $out[] = $element->nodeName . ' ' . implode(' ', $attributes);
    }
    return $out;
};
$check('locale changes only text', $structure($pt) === $structure($en));
$check('request parameter cannot switch locale', str_contains($render($definition('pt-BR'), $tenants['alpha'], ['locale' => 'en-US', 'gtg_clientes_locale' => 'en-US']), 'Linhas por página'));

// Row and bulk actions: confirmation, CSRF and authorization are enforced on the server in both locales.
$csrf = new class implements CsrfVerifierInterface {
    public function verify(mixed $candidate): bool
    {
        return $candidate === 'synthetic-token';
    }
};
$formFields = static function (string $html, string $formExpression) use ($dom): array {
    $xpath = $dom($html);
    $form = $xpath->query($formExpression)->item(0);
    if (!$form instanceof DOMElement) {
        return [];
    }
    $nodes = iterator_to_array($xpath->query('.//input|.//select', $form) ?: []);
    if ($form->getAttribute('id') !== '') {
        // Hidden record ids live in the table cells and join the form through the form attribute.
        foreach ($xpath->query('//input[@type="hidden"][@form="' . $form->getAttribute('id') . '"]') ?: [] as $outside) {
            $nodes[] = $outside;
        }
    }
    $fields = [];
    foreach ($nodes as $field) {
        if ($field instanceof DOMElement && $field->getAttribute('name') !== '') {
            $fields[$field->getAttribute('name')] = $field->nodeName === 'select'
                ? (string) ($xpath->query('.//option[@value!=""]', $field)->item(0)?->attributes?->getNamedItem('value')?->nodeValue ?? '')
                : $field->getAttribute('value');
        }
    }
    return $fields;
};
$outcomes = [];
foreach (['pt-BR', 'en-US'] as $locale) {
    $grid = new DataGrid($definition($locale), new ArrayDataSource($tenants['alpha']));
    $html = (string) $grid->render([], ['csrfToken' => 'synthetic-token']);
    $row = $formFields($html, '//form[contains(@class,"gt-datagrid__row-action")]');
    $bulk = $formFields($html, '//form[@id="gtg-bulk-clientes"]');
    $bulk['gtg_clientes_select_0'] = '1';
    $bulk['gtg_clientes_select_1'] = '1';
    $allow = new CallbackRecordAuthorizer(static fn (): bool => true);
    $deny = new CallbackRecordAuthorizer(static fn (): bool => false);
    $attempt = static function (array $post, CallbackRecordAuthorizer $authorizer) use ($grid, $csrf): string {
        try {
            $value = $grid->handleAction($post, 'POST', $csrf, $authorizer)->value;
            return is_string($value) ? $value : 'done';
        } catch (Throwable $exception) {
            return 'refused';
        }
    };
    $unconfirmed = array_filter($row, static fn (string $name): bool => !str_ends_with($name, '_confirmed'), ARRAY_FILTER_USE_KEY);
    $outcomes[$locale] = [
        'row' => $attempt($row, $allow),
        'row unconfirmed' => $attempt($unconfirmed, $allow),
        'row forged csrf' => $attempt(['csrf_token' => 'forged'] + $row, $allow),
        'row denied' => $attempt($row, $deny),
        'bulk' => $attempt($bulk, $allow),
        'bulk unconfirmed' => $attempt(array_filter($bulk, static fn (string $name): bool => !str_ends_with($name, '_confirmed'), ARRAY_FILTER_USE_KEY), $allow),
        'bulk denied' => $attempt($bulk, $deny),
        'GET refused' => (static function () use ($grid, $csrf, $row, $allow): string {
            try {
                $grid->handleAction($row, 'GET', $csrf, $allow);
                return 'done';
            } catch (Throwable) {
                return 'refused';
            }
        })(),
    ];
}
$check('row action runs', $outcomes['pt-BR']['row'] === 'archived a1');
$check('bulk action runs', $outcomes['pt-BR']['bulk'] === 'paused 2');
foreach (['row unconfirmed', 'row forged csrf', 'row denied', 'bulk unconfirmed', 'bulk denied', 'GET refused'] as $case) {
    $check('refused: ' . $case, $outcomes['pt-BR'][$case] === 'refused');
}
$check('actions identical in both locales', $outcomes['pt-BR'] === $outcomes['en-US']);

// CSV export is data, not interface: identical in both locales; per-cell authorization still applies.
$csv = static function (string $locale, bool $allowed) use ($definition, $tenants): string {
    $grid = $definition($locale);
    $out = '';
    try {
        foreach ((new GridCsvExporter())->stream(new GridQuery($grid, $grid->stateFromQuery([])), new ArrayDataSource($tenants['alpha']), new CallbackGridExportAuthorizer(static fn (): bool => $allowed)) as $chunk) {
            $out .= $chunk;
        }
    } catch (Throwable) {
        return 'denied';
    }
    return $out;
};
$ptCsv = $csv('pt-BR', true);
$check('CSV identical in both locales', $ptCsv !== '' && $ptCsv === $csv('en-US', true) && str_contains($ptCsv, ',Yes,'));
$check('CSV authorization enforced', $csv('pt-BR', false) === 'denied');

// Custom formatters: a plain formatter owns its text; a localized decorator keeps Sim/Não.
$plain = new class implements CellFormatterInterface {
    public function format(GridColumn $column, mixed $value, array $record): TrustedHtml
    {
        return TrustedHtml::text($column->id === 'active' ? ($value === true ? 'ligado' : 'desligado') : (is_scalar($value) ? (string) $value : ''));
    }
};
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
        return $column->id === 'amount' && is_int($value) ? TrustedHtml::text('R$ ' . number_format($value, 2, ',', '.')) : $this->inner->formatLocalized($column, $value, $record, $messages);
    }
};
$plainHtml = $render($definition('pt-BR'), $tenants['alpha'], [], new HtmlGridRenderer($plain));
$decoratedHtml = $render($definition('pt-BR'), $tenants['alpha'], [], new HtmlGridRenderer($decorator));
$check('plain custom formatter keeps its own text', str_contains($plainHtml, '>ligado</td>') && !str_contains($plainHtml, '>Sim</td>'));
$check('localized decorator keeps Sim/Não', str_contains($decoratedHtml, '>Sim</td>') && str_contains($decoratedHtml, '>Não</td>') && str_contains($decoratedHtml, '>R$ 10,00</td>') && !str_contains($decoratedHtml, '>Yes</td>'));
$check('DefaultCellFormatter::format keeps 0.1.0 English', (string) (new DefaultCellFormatter())->format(new GridColumn('f', 'F', 'f', type: 'boolean'), true, []) === 'Yes');

// Escaping: hostile consumer text, record data and ids stay text.
$hostile = (new GridBuilder('hostil', 'T "><img src=x onerror=1> {label}'))->locale('pt-BR')
    ->column('name', '<b>Nome</b>', 'name', sortable: true)
    ->action('pause', 'Pausar', '/actions', static fn (array $records): string => 'ok', bulk: true)
    ->build();
$hostileHtml = $render($hostile, [['id' => '"><x>', 'name' => '<script>alert(1)</script>']]);
$check('no XSS from consumer text, data or ids', !str_contains($hostileHtml, '<img') && !str_contains($hostileHtml, '<script>') && !str_contains($hostileHtml, '<b>') && !str_contains($hostileHtml, '<x>'));
$check('interpolation is a single pass', str_contains($hostileHtml, 'aria-label="Buscar T &quot;&gt;&lt;img src=x onerror=1&gt; {label}"'));

// Isolation: one renderer, interleaved locales, reverse order and Fibers.
$shared = new HtmlGridRenderer();
$a = $render($definition('pt-BR'), $tenants['alpha'], [], $shared);
$b = $render($definition('en-US', 'outra'), $tenants['alpha'], [], $shared);
$c = $render($definition('pt-BR'), $tenants['alpha'], [], $shared);
$check('shared renderer keeps locales apart', $a === $c && str_contains($b, 'Rows per page') && !str_contains($b, 'Linhas por página'));
$fibers = [];
foreach (['pt-BR', 'en-US', 'pt-BR', 'en-US'] as $locale) {
    $fibers[] = [$locale, new Fiber(static function () use ($locale, $render, $definition, $tenants, $shared): string {
        $first = $render($definition($locale), $tenants['alpha'], [], $shared);
        Fiber::suspend();
        return $first . $render($definition($locale), $tenants['alpha'], [], $shared);
    })];
}
foreach ($fibers as [, $fiber]) {
    $fiber->start();
}
foreach ($fibers as [, $fiber]) {
    $fiber->resume();
}
$fiberOk = true;
foreach ($fibers as [$locale, $fiber]) {
    $output = (string) $fiber->getReturn();
    $fiberOk = $fiberOk && ($locale === 'pt-BR' ? !str_contains($output, 'Rows per page') : !str_contains($output, 'Linhas por página'));
}
$check('Fibers keep locales apart', $fiberOk);

if ($withI18n) {
    // Optional catalogs: exact-locale overrides only; the application's en-US catalog never reaches a pt-BR grid.
    $loader = new GouveaTech\I18n\Catalog\ArrayCatalogLoader([
        'en-US' => ['datagrid' => ['search' => ['label' => 'Find'], 'filters' => ['apply' => 'Go'], 'pagination' => ['next' => 'Forward']]],
        'pt-BR' => ['datagrid' => ['search' => ['label' => 'Pesquisar']]],
    ]);
    $catalogRenderer = new HtmlGridRenderer(catalogs: $loader);
    $ptCatalog = $render($definition('pt-BR'), $tenants['alpha'], [], $catalogRenderer);
    $enCatalog = $render($definition('en-US'), $tenants['alpha'], [], $catalogRenderer);
    $check('i18n: pt-BR override applied', str_contains($ptCatalog, '>Pesquisar</label>'));
    $check('i18n: pt-BR does not inherit en-US catalog', !str_contains($ptCatalog, '>Find<') && !str_contains($ptCatalog, '>Go<') && !str_contains($ptCatalog, '>Forward<') && str_contains($ptCatalog, '>Aplicar</button>'));
    $check('i18n: en-US override applied', str_contains($enCatalog, '>Find</label>') && str_contains($enCatalog, '>Go</button>'));
    $translator = new GouveaTech\I18n\Translation\Translator($loader, new GouveaTech\I18n\Locale\LocaleContext());
    $check('i18n: a translator would have followed the en-US fallback', $translator->translate('search.label', [], 'datagrid', 'pt-BR') === 'Pesquisar' && $translator->translate('filters.apply', [], 'datagrid', 'pt-BR') === 'Go');
    $blankRejected = true;
    foreach (['', '   ', "\u{200B}"] as $blank) {
        try {
            $render($definition('pt-BR'), $tenants['alpha'], [], new HtmlGridRenderer(catalogs: new GouveaTech\I18n\Catalog\ArrayCatalogLoader(['pt-BR' => ['datagrid' => ['search' => ['aria' => $blank]]]])));
            $blankRejected = false;
        } catch (InvalidGridStateException) {
        }
    }
    $check('i18n: blank translations rejected', $blankRejected);
    $failing = new class implements GouveaTech\I18n\Catalog\CatalogLoaderInterface {
        public function load(string $locale, string $domain): ?GouveaTech\I18n\Catalog\Catalog
        {
            throw new RuntimeException('synthetic catalog outage');
        }
    };
    try {
        $render($definition('pt-BR'), $tenants['alpha'], [], new HtmlGridRenderer(catalogs: $failing));
        $check('i18n: loader failure surfaces', false);
    } catch (RuntimeException $exception) {
        $check('i18n: loader failure surfaces', $exception->getMessage() === 'synthetic catalog outage');
    }
    $hostileCatalog = new HtmlGridRenderer(catalogs: new GouveaTech\I18n\Catalog\ArrayCatalogLoader(['pt-BR' => ['datagrid' => ['filters' => ['apply' => '<svg onload=alert(1)>']]]]));
    $check('i18n: hostile override escaped', !str_contains($render($definition('pt-BR'), $tenants['alpha'], [], $hostileCatalog), '<svg'));
} else {
    $loaded = array_filter(array_merge(get_declared_classes(), get_declared_interfaces()), static fn (string $name): bool => str_starts_with($name, 'GouveaTech\\I18n\\'));
    $check('without i18n: no I18n class exists or was needed', $loaded === [] && !interface_exists('GouveaTech\\I18n\\Catalog\\CatalogLoaderInterface'));
}

echo json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
$failed = array_keys(array_filter($checks, static fn (bool $passed): bool => !$passed));
if ($failed !== []) {
    fwrite(STDERR, 'Failed: ' . implode(', ', $failed) . "\n");
    exit(1);
}
echo count($checks), ' checks passed', $withI18n ? ' (with gouveatech/i18n)' : ' (without gouveatech/i18n)', "\n";
