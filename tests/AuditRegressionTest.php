<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Tests;

use GouveaTech\DataGrid\ActionDispatcher;
use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\CallbackGridExportAuthorizer;
use GouveaTech\DataGrid\CallbackRecordAuthorizer;
use GouveaTech\DataGrid\CsrfVerifierInterface;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\DataSourceInterface;
use GouveaTech\DataGrid\Exception\InvalidDefinitionException;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\DataGrid\GridAction;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridCsvExporter;
use GouveaTech\DataGrid\GridDefinition;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\DataGrid\GridResult;
use GouveaTech\DataGrid\GridSelection;
use GouveaTech\DataGrid\HtmlGridRenderer;
use GouveaTech\DataGrid\RecordLookupInterface;
use PHPUnit\Framework\TestCase;

/** Regressions for the defects reproduced by the independent P2 audit (GT-FRAMEWORK-049). */
final class AuditRegressionTest extends TestCase
{
    /** F1/F2: numeric option values became integer array keys, crashing definitions and losing selected state. */
    public function testNumericAndBooleanFilterOptionsKeepTheirSelectedState(): void
    {
        $definition = (new GridBuilder('items', 'Items'))
            ->column('name', 'Name', 'name')
            ->filter('size', 'Size', 'size', 'select', ['10' => 'Ten', '20' => 'Twenty'])
            ->filter('tags', 'Tags', 'tag', 'multi', ['1' => 'One', '2' => 'Two'])
            ->filter('active', 'Active', 'active', 'boolean')
            ->build();
        $parameters = ['gtg_items_f_size' => '20', 'gtg_items_f_tags_2' => '1', 'gtg_items_f_active' => '0'];
        $state = $definition->stateFromQuery($parameters);
        self::assertSame(['size' => '20', 'tags' => ['2'], 'active' => '0'], $state->filters);
        $html = (string) (new DataGrid($definition, new ArrayDataSource([
            ['id' => 1, 'name' => 'A', 'size' => 20, 'tag' => '2', 'active' => false],
        ])))->render($parameters);
        self::assertStringContainsString('<option value="20" selected>Twenty</option>', $html);
        self::assertStringContainsString('<option value="0" selected>No</option>', $html);
        self::assertMatchesRegularExpression('/name="gtg_items_f_tags_2" value="1" checked/', $html);
        self::assertStringNotContainsString('name="gtg_items_f_tags_1" value="1" checked', $html);
        $roundTrip = $state->toQueryParameters($definition);
        ksort($roundTrip);
        $expected = $parameters + ['gtg_items_page' => '1', 'gtg_items_per_page' => '25'];
        ksort($expected);
        self::assertSame($expected, $roundTrip);
    }

    /** F3: two filters could generate the same query parameter and silently read each other's input. */
    public function testFilterParameterCollisionsAreRejectedAtDefinitionTime(): void
    {
        $collisions = [
            static fn () => (new GridBuilder('g', 'G'))->column('a', 'A', 'a')->filter('a', 'A', 'a', 'multi', ['b_c' => 'X'])->filter('a_b', 'AB', 'ab', 'multi', ['c' => 'Y'])->build(),
            static fn () => (new GridBuilder('g', 'G'))->column('a', 'A', 'a')->filter('x', 'X', 'x', 'range')->filter('x_from', 'XF', 'xf')->build(),
            static fn () => (new GridBuilder('g', 'G'))->column('a', 'A', 'a')->filter('x', 'X', 'x', 'multi', ['to' => 'T'])->filter('x_to', 'XT', 'xt')->build(),
        ];
        foreach ($collisions as $build) {
            try {
                $build();
                self::fail('A colliding filter parameter was accepted.');
            } catch (InvalidDefinitionException $exception) {
                self::assertStringContainsString('would share the query parameter', $exception->getMessage());
            }
        }
        $distinct = (new GridBuilder('g', 'G'))->column('a', 'A', 'a')->filter('x', 'X', 'x', 'range')->filter('y_from', 'Y', 'y')->build();
        self::assertSame(['y_from' => '5'], $distinct->stateFromQuery(['gtg_g_f_y_from' => '5'])->filters);
    }

    /** F4: grid "a" with a filter "page" wrote gtg_a_f_page, which grid "a_f" read as its page number. */
    public function testGridIdsCannotCreateCrossGridParameterPrefixes(): void
    {
        foreach (['a_f', 'orders_2', 'x_'] as $id) {
            try {
                new GridBuilder($id, 'Grid');
                self::fail('Grid id ' . $id . ' was accepted.');
            } catch (InvalidDefinitionException) {
                self::assertFalse(GridDefinition::isGridId($id));
            }
        }
        $orders = (new GridBuilder('orders', 'Orders'))->column('name', 'Name', 'name')->filter('page', 'Page filter', 'page_field')->build();
        $ordersArchive = (new GridBuilder('orders-archive', 'Archive'))->column('name', 'Name', 'name')->build();
        $query = ['gtg_orders_f_page' => '7', 'gtg_orders_page' => '1', 'gtg_orders-archive_page' => '3'];
        self::assertSame(['page' => '7'], $orders->stateFromQuery($query)->filters);
        self::assertSame(1, $orders->stateFromQuery($query)->page);
        self::assertSame(3, $ordersArchive->stateFromQuery($query)->page);
        $this->expectException(InvalidGridStateException::class);
        (new ActionDispatcher())->bulkIdsFromPost([], 'a_f', new GridSelection(['1']));
    }

    /** F5: confirmation checkbox ids and row-action field names were shared by every grid on a page. */
    public function testConfirmationIdsAndActionFieldsAreScopedPerGrid(): void
    {
        $records = [['id' => 1, 'name' => 'A'], ['id' => 2, 'name' => 'B']];
        $html = '';
        foreach (['users', 'orders'] as $id) {
            $definition = (new GridBuilder($id, $id))->column('name', 'Name', 'name')
                ->action('delete', 'Delete', '/actions', static fn (array $record): int => 1, destructive: true)->build();
            $html .= (string) (new DataGrid($definition, new ArrayDataSource($records)))->render([], ['csrfToken' => 'synthetic-token']);
        }
        preg_match_all('/\sid="([^"]+)"/', $html, $ids);
        self::assertSame(array_unique($ids[1]), $ids[1], 'Every DOM id must be unique across grids.');
        preg_match_all('/<label for="([^"]+)"/', $html, $labels);
        foreach ($labels[1] as $for) {
            self::assertContains($for, $ids[1]);
        }
        self::assertStringNotContainsString('name="gtg_action"', $html);
        self::assertStringNotContainsString('name="gtg_record_id"', $html);
        self::assertStringNotContainsString('name="gtg_confirmed"', $html);
        self::assertStringContainsString('name="gtg_users_action" value="delete"', $html);
        self::assertStringContainsString('name="gtg_orders_confirmed"', $html);
    }

    /** F6: visibleWhen only hid the button; a forged POST still ran the action. It is now revalidated on fresh data. */
    public function testHiddenActionCannotBeDispatchedForAFreshRecord(): void
    {
        $calls = 0;
        $records = [['id' => 1, 'state' => 'pending'], ['id' => 2, 'state' => 'approved']];
        $source = new ArrayDataSource($records);
        $action = new GridAction('approve', 'Approve', '/actions', static function () use (&$calls): string {
            $calls++;
            return 'approved';
        }, visibleWhen: static fn (array $record): bool => $record['state'] === 'pending');
        $dispatcher = new ActionDispatcher();
        $selection = new GridSelection(['1', '2']);
        $this->assertRejected(static fn () => $dispatcher->dispatch($action, 'POST', 't', ['2'], false, $selection, $source, self::csrf(), self::allowAll()), 'not available');
        self::assertSame(0, $calls);
        self::assertSame('approved', $dispatcher->dispatch($action, 'POST', 't', ['1'], false, $selection, $source, self::csrf(), self::allowAll())->value);
        // TOCTOU: the record changed state after the page was rendered; the fresh lookup is what counts.
        $changed = new ArrayDataSource([['id' => 1, 'state' => 'approved'], ['id' => 2, 'state' => 'approved']]);
        $this->assertRejected(static fn () => $dispatcher->dispatch($action, 'POST', 't', ['1'], false, $selection, $changed, self::csrf(), self::allowAll()), 'not available');
        self::assertSame(1, $calls);
    }

    /** F7: action forms carried no grid state, so the server could not bind ids to the page the user saw. */
    public function testRowAndBulkActionsRebuildThePostedPage(): void
    {
        $records = [];
        for ($id = 1; $id <= 30; $id++) {
            $records[] = ['id' => $id, 'name' => sprintf('Synthetic %02d', $id), 'state' => $id % 2 === 0 ? 'even' : 'odd'];
        }
        $source = new ArrayDataSource($records);
        $definition = (new GridBuilder('people', 'People'))
            ->column('name', 'Name', 'name', sortable: true)
            ->filter('state', 'State', 'state', 'select', ['even' => 'Even', 'odd' => 'Odd'])
            ->pageSizes([5], 5)
            ->action('open', 'Open', '/actions', static fn (array $record): mixed => $record['id'])
            ->action('tag', 'Tag', '/actions', static fn (array $rows): array => array_column($rows, 'id'), bulk: true)
            ->build();
        $grid = new DataGrid($definition, $source);
        $view = ['gtg_people_page' => '2', 'gtg_people_sort' => 'name:desc', 'gtg_people_f_state' => 'even'];
        $html = (string) $grid->render($view, ['csrfToken' => 'synthetic-token']);
        $post = self::firstRowActionPost($html);
        self::assertSame('2', $post['gtg_people_page']);
        self::assertSame('name:desc', $post['gtg_people_sort']);
        self::assertSame('even', $post['gtg_people_f_state']);
        self::assertSame(20, $grid->handleAction($post, 'POST', self::csrf(), self::allowAll())->value);

        $this->assertRejected(static fn () => $grid->handleAction(['gtg_people_record_id' => '30'] + $post, 'POST', self::csrf(), self::allowAll()), 'out-of-page');
        $this->assertRejected(static fn () => $grid->handleAction(['gtg_people_action' => 'missing'] + $post, 'POST', self::csrf(), self::allowAll()), 'unknown');
        $this->assertRejected(static fn () => $grid->handleAction(['csrf_token' => 'forged'] + $post, 'POST', self::csrf(), self::allowAll()), 'CSRF');
        $this->assertRejected(static fn () => $grid->handleAction($post, 'GET', self::csrf(), self::allowAll()), 'POST');
        $otherGrid = ['gtg_others_action' => 'open', 'gtg_others_record_id' => '20', 'csrf_token' => 'synthetic-token'];
        $this->assertRejected(static fn () => $grid->handleAction($otherGrid, 'POST', self::csrf(), self::allowAll()), 'unknown');

        $bulk = $post;
        unset($bulk['gtg_people_record_id']);
        $bulk['gtg_people_action'] = 'tag';
        $bulk['gtg_people_select_0'] = '1';
        $bulk['gtg_people_selected_id_0'] = '20';
        $bulk['gtg_people_select_2'] = '1';
        $bulk['gtg_people_selected_id_2'] = '16';
        self::assertSame([20, 16], $grid->handleAction($bulk, 'POST', self::csrf(), self::allowAll())->value);
        $bulk['gtg_people_selected_id_2'] = '15';
        $this->assertRejected(static fn () => $grid->handleAction($bulk, 'POST', self::csrf(), self::allowAll()), 'changed');

        $noLookup = new DataGrid($definition, new class implements DataSourceInterface {
            public function fetch(GridQuery $query): GridResult
            {
                return new GridResult([], 0, 1, $query->state->perPage);
            }
        });
        $this->expectException(\LogicException::class);
        $noLookup->handleAction($post, 'POST', self::csrf(), self::allowAll());
    }

    /** F8: a page beyond the end linked "Previous" to another empty page, or offered no navigation at all. */
    public function testPaginationBeyondTheLastPageLinksBack(): void
    {
        $definition = (new GridBuilder('g', 'G'))->column('name', 'Name', 'name')->pageSizes([1, 10], 1)->build();
        $grid = new DataGrid($definition, new ArrayDataSource([['id' => 1, 'name' => 'A'], ['id' => 2, 'name' => 'B']]));
        $html = (string) $grid->render(['gtg_g_page' => '999']);
        self::assertStringContainsString('?gtg_g_page=2&amp;gtg_g_per_page=1" aria-label="Previous page"', $html);
        self::assertStringNotContainsString('gtg_g_page=998', $html);
        $single = (string) $grid->render(['gtg_g_page' => '5', 'gtg_g_per_page' => '10']);
        self::assertStringContainsString('aria-label="Page 1"', $single);
        self::assertStringNotContainsString('aria-label="Page 0"', $single);
        $empty = (string) (new DataGrid($definition, new ArrayDataSource([])))->render(['gtg_g_page' => '3']);
        self::assertStringContainsString('aria-label="Page 1"', $empty);
        self::assertStringNotContainsString('Page 0', $empty);
        self::assertStringNotContainsString('<nav', (string) $grid->render(['gtg_g_per_page' => '10']));
    }

    /** F9: tab/CR-led and full-width formulas reached spreadsheets; plain negative numbers were corrupted. */
    public function testCsvNeutralizesTabCrFullWidthAndKeepsPlainNegativeNumbers(): void
    {
        $values = [
            '-12.50' => '-12.50', '0' => '0', '-0.5' => '-0.5',
            "\tcmd" => "'\tcmd", "\rX" => "'\rX", '＝1+1' => "'＝1+1", '＋1' => "'＋1", '－1' => "'－1", '＠SUM(A1)' => "'＠SUM(A1)",
            '=HYPERLINK("http://example.invalid")' => '\'=HYPERLINK("http://example.invalid")', ' =1' => "' =1", "\u{200B}=1" => "'\u{200B}=1",
            '-1+cmd|x' => "'-1+cmd|x", '+5' => "'+5", '@x' => "'@x", '1-2' => '1-2', 'plain' => 'plain', '--1' => "'--1",
        ];
        $records = [];
        $index = 0;
        foreach (array_keys($values) as $value) {
            $records[] = ['id' => ++$index, 'value' => (string) $value];
        }
        $definition = (new GridBuilder('csv', 'CSV'))->column('value', 'Value', 'value')->build();
        $rows = [];
        foreach ((new GridCsvExporter())->stream(new GridQuery($definition, $definition->stateFromQuery([])), new ArrayDataSource($records), new CallbackGridExportAuthorizer(static fn (): bool => true)) as $row) {
            $rows[] = $row;
        }
        array_shift($rows);
        $decoded = array_map(static fn (string $row): string => (string) (str_getcsv(substr($row, 0, -2), ',', '"', '')[0] ?? ''), $rows);
        self::assertSame(array_values(array_map('strval', $values)), $decoded);
    }

    /** F10: without a resolvable id, every row action posted the placeholder id "record". */
    public function testActionsRequireARealRecordId(): void
    {
        $definition = (new GridBuilder('g', 'G'))->column('name', 'Name', 'name')->action('open', 'Open', '/actions', static fn (array $r): int => 1)->build();
        $query = new GridQuery($definition, $definition->stateFromQuery([]));
        $this->assertRejected(static fn () => (new HtmlGridRenderer())->render($query, new GridResult([['name' => 'x']], 1, 1, 25), ['csrfToken' => 't']), 'record id');
        $html = (string) (new HtmlGridRenderer())->render($query, new GridResult([['uuid' => 'u-1', 'name' => 'x']], 1, 1, 25), ['csrfToken' => 't']);
        self::assertStringContainsString('name="gtg_g_record_id" value="u-1"', $html);
    }

    /** F11: page sizes up to 500 were allowed for bulk grids whose dispatcher refuses more than 100 ids. */
    public function testBulkGridsCannotOfferPagesLargerThanTheSelectionLimit(): void
    {
        $build = static fn (int $largest): GridDefinition => (new GridBuilder('g', 'G'))->column('name', 'Name', 'name')
            ->action('tag', 'Tag', '/actions', static fn (array $rows): int => count($rows), bulk: true)->pageSizes([25, $largest], 25)->build();
        self::assertSame([25, 100], $build(100)->pageSizes);
        $this->expectException(InvalidDefinitionException::class);
        $build(500);
    }

    /** F12: NUL and other control characters reached the database (PostgreSQL rejects NUL in text). */
    public function testControlCharactersAreRejectedInSearchAndFilters(): void
    {
        $definition = (new GridBuilder('g', 'G'))->column('name', 'Name', 'name')->searchable('name')
            ->filter('name', 'Name', 'name')->filter('when', 'When', 'when', 'range', rangeType: 'date')->build();
        foreach (["a\0b", "a\x1Bb", "a\x7Fb", "line\nbreak"] as $hostile) {
            $this->assertRejected(static fn () => $definition->stateFromQuery(['gtg_g_q' => $hostile]), '');
            $this->assertRejected(static fn () => $definition->stateFromQuery(['gtg_g_f_name' => $hostile]), '');
        }
        self::assertSame("Conceição \u{1F600} \u{202E}rtl", $definition->stateFromQuery(['gtg_g_q' => "Conceição \u{1F600} \u{202E}rtl"])->search);
    }

    public function testRemovedRecordsRevokedPermissionsAndHandlerFailuresFailClosed(): void
    {
        $calls = 0;
        $action = new GridAction('archive', 'Archive', '/actions', static function (array $rows) use (&$calls): never {
            $calls++;
            throw new \RuntimeException('Synthetic storage failure.');
        }, bulk: true);
        $selection = new GridSelection(['1', '2']);
        $dispatcher = new ActionDispatcher();
        $removed = new ArrayDataSource([['id' => 1, 'tenant' => 'a']]);
        $this->assertRejected(static fn () => $dispatcher->dispatch($action, 'POST', 't', ['1', '2'], false, $selection, $removed, self::csrf(), self::allowAll()), 'no longer exists');
        $otherTenant = new ArrayDataSource([['id' => 1, 'tenant' => 'a'], ['id' => 2, 'tenant' => 'b']]);
        $tenantA = new CallbackRecordAuthorizer(static fn (GridAction $action, array $record): bool => $record['tenant'] === 'a');
        $this->assertRejected(static fn () => $dispatcher->dispatch($action, 'POST', 't', ['1', '2'], false, $selection, $otherTenant, self::csrf(), $tenantA), 'not authorized');
        $this->assertRejected(static fn () => $dispatcher->dispatch($action, 'POST', 't', ['1', '1'], false, $selection, $otherTenant, self::csrf(), self::allowAll()), 'duplicate');
        $this->assertRejected(static fn () => $dispatcher->dispatch($action, 'POST', 't', [['1']], false, $selection, $otherTenant, self::csrf(), self::allowAll()), 'scalar');
        self::assertSame(0, $calls, 'No handler may run before every record is revalidated.');
        $lying = new class implements RecordLookupInterface {
            public function findByIds(array $ids): array
            {
                return [['id' => '1'], ['id' => '9']];
            }

            public function idOf(array $record): string
            {
                return is_string($record['id'] ?? null) ? $record['id'] : '';
            }
        };
        $this->assertRejected(static fn () => $dispatcher->dispatch($action, 'POST', 't', ['1', '2'], false, $selection, $lying, self::csrf(), self::allowAll()), 'unexpected');
        try {
            $dispatcher->dispatch($action, 'POST', 't', ['1', '2'], false, $selection, $otherTenant, self::csrf(), self::allowAll());
            self::fail('The handler failure was swallowed.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Synthetic storage failure.', $exception->getMessage());
        }
        self::assertSame(1, $calls, 'A bulk handler runs once with every record, so it owns its transaction.');
    }

    public function testHostileMarkupAttributesAndUrlsStayInert(): void
    {
        $xss = '"><script>alert(1)</script><img src=x onerror=alert(2)>';
        $definition = (new GridBuilder('xss', 'Title ' . $xss))
            ->column('name', 'Label ' . $xss, 'name', sortable: true)
            ->column('site', 'Site', 'site', type: 'link', linkUrl: static fn (array $record): ?string => is_string($record['site'] ?? null) ? $record['site'] : null)
            ->filter('state', 'State ' . $xss, 'state', 'select', ['a' => 'Option ' . $xss])
            ->build();
        $records = [];
        foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', ' javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'vbscript:x', '//evil.example', "java\tscript:x", '/safe/1'] as $index => $url) {
            $records[] = ['id' => $index + 1, 'name' => $xss . ' &amp; already-escaped', 'site' => $url, 'state' => 'a'];
        }
        $html = (string) (new DataGrid($definition, new ArrayDataSource($records)))->render(['gtg_xss_q' => $xss, 'other' => $xss], ['baseUrl' => '/grid']);
        $document = new \DOMDocument();
        self::assertTrue($document->loadHTML('<!doctype html><meta charset="utf-8">' . $html, LIBXML_NOERROR));
        self::assertSame(0, $document->getElementsByTagName('script')->length);
        self::assertSame(0, $document->getElementsByTagName('img')->length);
        $xpath = new \DOMXPath($document);
        $handlers = $xpath->query('//@*[starts-with(name(), "on")]');
        self::assertNotFalse($handlers);
        self::assertSame(0, $handlers->length, 'No event-handler attribute may be produced.');
        self::assertStringContainsString('&amp;amp; already-escaped', $html, 'Values are escaped exactly once.');
        preg_match_all('/href="([^"]*)"/', $html, $hrefs);
        foreach ($hrefs[1] as $href) {
            self::assertMatchesRegularExpression('#\A(?:/|\?)#', html_entity_decode($href), 'Unsafe href: ' . $href);
        }
        self::assertSame(1, substr_count($html, 'href="/safe/1"'));
        foreach (['javascript:alert(1)', '//evil.example/actions', 'data:text/html,x', '/actions#frag'] as $endpoint) {
            try {
                new GridAction('a', 'A', $endpoint, static fn (): int => 1);
                self::fail('Unsafe endpoint accepted: ' . $endpoint);
            } catch (InvalidDefinitionException) {
                self::addToAssertionCount(1);
            }
        }
        $this->assertRejected(static fn () => (new DataGrid($definition, new ArrayDataSource($records)))->render([], ['baseUrl' => '//evil.example/']), 'origin');
        $this->assertRejected(static fn () => (new DataGrid($definition, new ArrayDataSource($records)))->render([], ['baseUrl' => 'javascript:alert(1)']), 'origin');
    }

    public function testHostileQueryShapesAreRejectedOrIgnored(): void
    {
        $definition = (new GridBuilder('q', 'Q'))->column('name', 'Name', 'name', sortable: true)->column('age', 'Age', 'age', sortable: true)
            ->column('city', 'City', 'city', sortable: true)->column('zip', 'Zip', 'zip', sortable: true)
            ->filter('age', 'Age', 'age', 'range')->filter('tags', 'Tags', 'tags', 'multi', ['a' => 'A'])->searchable('name')->build();
        $rejected = [
            ['gtg_q_page' => ['1']], ['gtg_q_q' => ['x' => ['y']]], ['gtg_q_page' => '0'], ['gtg_q_page' => '-1'], ['gtg_q_page' => '1e3'],
            ['gtg_q_page' => '0x10'], ['gtg_q_page' => '01'], ['gtg_q_page' => '1000001'], ['gtg_q_per_page' => '7'],
            ['gtg_q_q' => "\xC3\x28"], ['gtg_q_q' => str_repeat('x', 201)], ['gtg_q_q' => str_repeat('x', 3000)],
            ['gtg_q_sort' => 'name:asc,age:asc,city:asc,zip:asc'], ['gtg_q_sort' => 'name:asc,name:desc'], ['gtg_q_sort' => 'secret:asc'],
            ['gtg_q_sort' => 'name:ASC'], ['gtg_q_sort' => 'name'], ['gtg_q_f_age_from' => '9', 'gtg_q_f_age_to' => '1'],
            ['gtg_q_f_age_from' => '1e9'], ['gtg_q_f_age_from' => 'NaN'], ['gtg_q_f_tags_a' => ['1']], ['gtg_q_visible_set' => '1', 'gtg_q_v_age' => ['1']],
        ];
        foreach ($rejected as $parameters) {
            $this->assertRejected(static fn () => $definition->stateFromQuery($parameters), '');
        }
        $ignored = $definition->stateFromQuery(['gtg_q_unknown' => 'x', 'gtg_q_f_tags_evil' => '1', 'gtg_q_v_secret' => '1', 'gtg_q_f_tags_a' => '0', 'other_page' => ['x']]);
        self::assertSame([], $ignored->filters);
        self::assertNull($ignored->visibleColumns);
        $visible = $definition->stateFromQuery(['gtg_q_visible_set' => '1', 'gtg_q_v_city' => '1']);
        self::assertSame(['name', 'city'], $visible->visibleColumns, 'The primary column stays visible and order follows the definition.');
        $encoded = [];
        parse_str('gtg_q_q=%C3%A1gua%20%26%20sal&gtg_q_sort=name%3Adesc', $encoded);
        self::assertSame('água & sal', $definition->stateFromQuery($encoded)->search);
        self::assertSame(['name' => 'DESC'], $definition->stateFromQuery($encoded)->sort);
        $this->assertRejected(static fn () => (new DataGrid($definition, new ArrayDataSource([])))->render(array_fill_keys(array_map(static fn (int $i): string => 'p' . $i, range(1, 129)), 'x')), 'too numerous');
    }

    public function testCsvIsLazyBoundedAndExcludesHiddenSensitiveAndActionColumns(): void
    {
        $records = [];
        for ($id = 1; $id <= 1000; $id++) {
            $records[] = ['id' => $id, 'name' => 'Synthetic ' . $id, 'secret' => 'token-' . $id, 'internal' => 'hidden-' . $id];
        }
        $inner = new ArrayDataSource($records, 'id', 1000);
        $fetches = 0;
        $counting = new class ($inner, $fetches) implements DataSourceInterface {
            public function __construct(private readonly DataSourceInterface $inner, private int &$fetches)
            {
            }

            public function fetch(GridQuery $query): GridResult
            {
                $this->fetches++;
                return $this->inner->fetch($query);
            }
        };
        $definition = (new GridBuilder('csv', 'CSV'))
            ->column('name', 'Name', 'name')
            ->column('secret', 'Secret', 'secret', sensitive: true)
            ->column('internal', 'Internal', 'internal', visible: false)
            ->column('actions', 'Actions', 'id', type: 'actions', exportable: false)
            ->build();
        $stream = (new GridCsvExporter(250, 100))->stream(new GridQuery($definition, $definition->stateFromQuery([])), $counting, new CallbackGridExportAuthorizer(static fn (): bool => true));
        self::assertInstanceOf(\Generator::class, $stream);
        self::assertSame(0, $fetches, 'Nothing is fetched before the first chunk is read.');
        $header = $stream->current();
        self::assertSame("Name\r\n", $header);
        $stream->next();
        self::assertSame(1, $fetches);
        $rows = 1;
        while ($stream->valid()) {
            self::assertStringNotContainsString('token-', $stream->current());
            self::assertStringNotContainsString('hidden-', $stream->current());
            $rows++;
            $stream->next();
        }
        self::assertSame(251, $rows, 'Header plus the 250-row cap.');
        self::assertSame(3, $fetches, 'Rows are read in bounded pages.');
    }

    private static function csrf(): CsrfVerifierInterface
    {
        return new class implements CsrfVerifierInterface {
            public function verify(mixed $candidate): bool
            {
                return $candidate === 't' || $candidate === 'synthetic-token';
            }
        };
    }

    private static function allowAll(): CallbackRecordAuthorizer
    {
        return new CallbackRecordAuthorizer(static fn (): bool => true);
    }

    /** @return array<string, string> */
    private static function firstRowActionPost(string $html): array
    {
        if (preg_match('/<form method="post"[^>]*class="gt-datagrid__row-action">(.*?)<\/form>/s', $html, $form) !== 1) {
            self::fail('No row action form was rendered.');
        }
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)"/', $form[1], $fields, PREG_SET_ORDER);
        $post = [];
        foreach ($fields as $field) {
            $post[$field[1]] = html_entity_decode($field[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return $post;
    }

    private function assertRejected(callable $operation, string $messageFragment): void
    {
        try {
            $operation();
        } catch (InvalidGridStateException $exception) {
            self::assertStringContainsString($messageFragment, $exception->getMessage());
            return;
        }
        self::fail('The operation was not rejected.');
    }
}
