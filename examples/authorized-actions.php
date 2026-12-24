<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\CallbackRecordAuthorizer;
use GouveaTech\DataGrid\CsrfVerifierInterface;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridBuilder;

// Synthetic records only. The source must already be scoped to the authenticated tenant.
$source = new ArrayDataSource([
    ['id' => 1, 'name' => 'Ava Example', 'state' => 'active'],
    ['id' => 2, 'name' => 'Noah Example', 'state' => 'disabled'],
]);
$definition = (new GridBuilder('customers', 'Synthetic customers'))
    ->column('name', 'Name', 'name')
    ->action(
        'disable',
        'Disable',
        '/customers/actions',
        static fn (array $record): string => 'Queued customer ' . $record['id'],
        destructive: true,
        confirmationLabel: 'Confirm disable',
        // Evaluated when rendering and again, on the freshly loaded record, before the handler runs.
        visibleWhen: static fn (array $record): bool => $record['state'] === 'active',
    )
    ->build();
$grid = new DataGrid($definition, $source);
echo $grid->render([], ['baseUrl' => '/customers', 'csrfToken' => 'synthetic-csrf-token']);

// The POST handler: the action forms carry the grid state, so handleAction() rebuilds the page the user saw,
// verifies POST + CSRF, confirmation, page-bound ids, fresh records, visibleWhen and per-record authorization.
$csrf = new class implements CsrfVerifierInterface {
    public function verify(mixed $candidate): bool
    {
        return is_string($candidate) && hash_equals('synthetic-csrf-token', $candidate);
    }
};
$authorizer = new CallbackRecordAuthorizer(static fn (): bool => true);
$post = [
    'csrf_token' => 'synthetic-csrf-token',
    'gtg_customers_page' => '1',
    'gtg_customers_per_page' => '25',
    'gtg_customers_action' => 'disable',
    'gtg_customers_record_id' => '1',
    'gtg_customers_confirmed' => '1',
];
$result = $grid->handleAction($post, 'POST', $csrf, $authorizer);
assert($result->recordIds === ['1']);
