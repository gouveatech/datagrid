<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Tests;

use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\CellFormatterInterface;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\HtmlGridRenderer;
use GouveaTech\DataGrid\Exception\InvalidDefinitionException;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\I18n\Catalog\ArrayCatalogLoader;
use GouveaTech\I18n\Locale\LocaleContext;
use GouveaTech\I18n\Translation\MissingTranslationBehavior;
use GouveaTech\I18n\Translation\Translator;
use GouveaTech\I18n\Translation\TranslatorConfig;
use PHPUnit\Framework\TestCase;

final class GridLocaleTest extends TestCase
{
    public function testDefaultAndExplicitEnglishKeepTheLegacyInterface(): void
    {
        $default = $this->basicGrid()->render();
        $explicit = $this->basicGrid('en-US')->render();

        self::assertSame((string) $default, (string) $explicit);
        self::assertStringContainsString('Search', (string) $default);
        self::assertStringContainsString('Rows per page', (string) $default);
        self::assertStringContainsString('Always shown: Name', (string) $default);
        self::assertStringContainsString('No records match this view.', (string) $default);
        self::assertStringContainsString('0 records; page 1 of 1.', (string) $default);
        $single = (string) (new DataGrid($this->basicDefinition(), new ArrayDataSource([['id' => 1, 'name' => 'One']])))->render();
        self::assertStringContainsString('1 records; page 1 of 1.', $single, 'The legacy English summary stays unchanged.');
    }

    public function testBrazilianPortugueseLocalizesGridControlsPaginationActionsAndAccessibleNames(): void
    {
        $definition = (new GridBuilder('orders', 'Pedidos'))
            ->locale('pt-BR')
            ->column('name', 'Nome <b>', 'name', sortable: true)
            ->column('active', 'Ativo', 'active', type: 'boolean')
            ->column('raw-flag', 'Indicador', 'raw_flag')
            ->filter('active', 'Estado', 'active', 'boolean')
            ->filter('nullable', 'Referência', 'reference', 'nullable')
            ->filter('range', 'Data', 'created_at', 'range', rangeType: 'date')
            ->filter('kind', 'Tipo', 'kind', 'select', ['regular' => 'Normal'])
            ->filter('tags', 'Marcadores', 'tag', 'multi', ['new' => 'Novo'])
            ->searchable('name')
            ->pageSizes([1, 2], 1)
            ->action('archive', 'Arquivar', '/actions', static fn (array $record): mixed => $record['id'], destructive: true, confirmationLabel: 'Aprovar arquivamento')
            ->action('remove', 'Remover selecionados', '/actions', static fn (array $records): int => count($records), bulk: true, destructive: true)
            ->build();
        $records = [
            ['id' => 1, 'name' => 'Café A', 'active' => true, 'raw_flag' => true, 'reference' => null, 'created_at' => '2026-01-01', 'kind' => 'regular', 'tag' => 'new'],
            ['id' => 2, 'name' => 'Café B', 'active' => false, 'raw_flag' => false, 'reference' => 'R-2', 'created_at' => '2026-01-02', 'kind' => 'regular', 'tag' => 'new'],
            ['id' => 3, 'name' => 'Café C', 'active' => true, 'raw_flag' => true, 'reference' => null, 'created_at' => '2026-01-03', 'kind' => 'regular', 'tag' => 'new'],
        ];
        $html = (string) (new DataGrid($definition, new ArrayDataSource($records), new HtmlGridRenderer()))->render(
            ['gtg_orders_page' => '2', 'gtg_orders_q' => 'Café'],
            ['baseUrl' => '/orders', 'csrfToken' => 'synthetic-csrf'],
        );

        foreach ([
            'Buscar Pedidos', 'Linhas por página', 'Sempre visível: Nome &lt;b&gt;', 'Exibir Ativo',
            'Limpar filtros da grade', 'Aplicar', 'Qualquer', 'Não', 'Sim', 'Está vazio', 'Possui valor',
            'De', 'Até', 'Selecionar', 'Ações', 'Ordenar por Nome &lt;b&gt;', 'Selecionar registro 2',
            'data-label="Ativo" data-priority="2" class="gt-datagrid__align-start">Não</td>',
            'data-label="Indicador" data-priority="2" class="gt-datagrid__align-start">Não</td>',
            'Ação em lote', 'Aplicar aos registros selecionados', 'Confirmar esta ação', 'Aprovar arquivamento',
            'Página anterior', 'Anterior', 'aria-label="Página 2"', 'Próxima página', 'Próxima', 'Páginas da grade',
            '3 registros; página 2 de 3.',
        ] as $translated) {
            self::assertStringContainsString($translated, $html, 'Expected translated UI text: ' . $translated);
        }
        foreach (['Search', 'Rows per page', 'Always shown:', 'Clear grid filters', 'Bulk action', 'Previous page', 'Grid pages'] as $english) {
            self::assertStringNotContainsString($english, $html);
        }
        self::assertStringContainsString('Estado', $html, 'Consumer-owned filter labels are not translated.');
        self::assertStringContainsString('Normal', $html, 'Consumer-owned option labels are not translated.');
        self::assertStringContainsString('name="gtg_orders_q"', $html);
        self::assertStringContainsString('name="gtg_orders_f_active"', $html);
        self::assertStringContainsString('name="gtg_orders_action"', $html);
        self::assertStringContainsString('method="post"', $html);
        self::assertStringNotContainsString('<b>', $html);
    }

    public function testEmptyAndSingularSummariesUseTheSelectedLocale(): void
    {
        $empty = $this->basicGrid('pt-BR')->render();
        $singleDefinition = (new GridBuilder('single', 'Único'))
            ->locale('pt-BR')
            ->column('name', 'Nome', 'name')
            ->build();
        $single = (string) (new DataGrid($singleDefinition, new ArrayDataSource([['id' => 1, 'name' => 'João']])))->render();

        self::assertStringContainsString('Nenhum registro corresponde a esta visualização.', (string) $empty);
        self::assertStringContainsString('0 registros; página 1 de 1.', (string) $empty);
        self::assertStringContainsString('1 registro; página 1 de 1.', $single);
    }

    public function testDefaultEnglishBooleanCellValuesStayCompatible(): void
    {
        $definition = (new GridBuilder('flags', 'Flags'))
            ->column('enabled', 'Enabled', 'enabled', type: 'boolean')
            ->build();
        $html = (string) (new DataGrid($definition, new ArrayDataSource([
            ['id' => 1, 'enabled' => true],
            ['id' => 2, 'enabled' => false],
        ])))->render();

        self::assertStringContainsString('data-label="Enabled" data-priority="2" class="gt-datagrid__align-start">Yes</td>', $html);
        self::assertStringContainsString('data-label="Enabled" data-priority="2" class="gt-datagrid__align-start">No</td>', $html);
    }

    public function testCustomCellFormatterRemainsResponsibleForItsOwnLabels(): void
    {
        $formatter = new class implements CellFormatterInterface {
            public function format(\GouveaTech\DataGrid\GridColumn $column, mixed $value, array $record): TrustedHtml
            {
                return TrustedHtml::text($value === true ? 'Custom positive' : 'Custom negative');
            }
        };
        $definition = (new GridBuilder('custom', 'Custom'))
            ->locale('pt-BR')
            ->column('flag', 'Flag', 'flag', type: 'boolean')
            ->build();
        $html = (string) (new DataGrid($definition, new ArrayDataSource([['id' => 1, 'flag' => false]]), new HtmlGridRenderer($formatter)))->render();

        self::assertStringContainsString('Custom negative', $html);
        self::assertStringNotContainsString('Não</td>', $html);
    }

    public function testTranslatorIsOptionalAndFallsBackToBuiltInCatalogPerGrid(): void
    {
        $localeContext = new LocaleContext();
        $translator = new Translator(
            new ArrayCatalogLoader(['pt-BR' => ['datagrid' => ['search' => ['label' => 'Pesquisar agora']]]]),
            $localeContext,
            new TranslatorConfig(missingBehavior: MissingTranslationBehavior::THROW_EXCEPTION),
        );
        $renderer = new HtmlGridRenderer(translator: $translator);
        $portuguese = '';
        $english = '';
        $localeContext->run('en-US', function () use ($renderer, &$portuguese, &$english): void {
            $portuguese = (string) (new DataGrid($this->basicDefinition('pt-BR'), new ArrayDataSource([]), $renderer))->render();
            $english = (string) (new DataGrid($this->basicDefinition(), new ArrayDataSource([]), $renderer))->render();
        });

        self::assertStringContainsString('Pesquisar agora', $portuguese);
        self::assertStringContainsString('Linhas por página', $portuguese, 'Missing catalog entries use the built-in locale catalog.');
        self::assertStringContainsString('Rows per page', $english);
        self::assertStringNotContainsString('Linhas por página', $english, 'One grid locale cannot leak into another.');
    }

    public function testTranslationAndConsumerInterpolationAreEscapedAsText(): void
    {
        $translator = new Translator(
            new ArrayCatalogLoader(['pt-BR' => ['datagrid' => ['search' => ['aria' => 'Buscar {title} & <script>{count}</script>']]]]),
            new LocaleContext(),
        );
        $definition = (new GridBuilder('safe', 'Pedidos "<img src=x onerror=alert(1)>"'))
            ->locale('pt-BR')
            ->column('name', 'Nome', 'name')
            ->build();
        $html = (string) (new DataGrid($definition, new ArrayDataSource([]), new HtmlGridRenderer(translator: $translator)))->render();

        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringContainsString('Pedidos &quot;&lt;img', $html);
    }

    public function testUnsupportedLocaleIsRejectedByBuilderAndDefinition(): void
    {
        try {
            (new GridBuilder('orders', 'Orders'))->locale('fr-FR');
            self::fail('Unsupported builder locale should be rejected.');
        } catch (InvalidDefinitionException) {
        }

        $this->expectException(InvalidDefinitionException::class);
        new \GouveaTech\DataGrid\GridDefinition('orders', 'Orders', [
            new \GouveaTech\DataGrid\GridColumn('name', 'Name', 'name'),
        ], locale: 'fr-FR');
    }

    private function basicGrid(?string $locale = null): DataGrid
    {
        return new DataGrid($this->basicDefinition($locale), new ArrayDataSource([]));
    }

    private function basicDefinition(?string $locale = null): \GouveaTech\DataGrid\GridDefinition
    {
        $builder = (new GridBuilder('orders', 'Orders'))->column('name', 'Name', 'name', sortable: true)->searchable('name');
        if ($locale !== null) {
            $builder->locale($locale);
        }
        return $builder->build();
    }
}
