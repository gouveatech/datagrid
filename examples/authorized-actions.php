<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataGrid\ActionDispatcher;
use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\CallbackRecordAuthorizer;
use GouveaTech\DataGrid\CsrfVerifierInterface;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridAction;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridSelection;

$source = new ArrayDataSource([['id' => 1, 'name' => 'Ava Example', 'state' => 'active']]);
$action = new GridAction('disable', 'Disable', '/customers/actions', static fn (array $record): string => 'Queued customer ' . $record['id'], destructive: true, confirmationLabel: 'Confirm disable');
$definition = (new GridBuilder('customers', 'Synthetic customers'))
    ->column('name', 'Name', 'name')
    ->action('disable', 'Disable', '/customers/actions', static fn (array $record): string => 'Queued customer ' . $record['id'], destructive: true, confirmationLabel: 'Confirm disable')
    ->build();
$grid = new DataGrid($definition, $source);
echo $grid->render([], ['baseUrl' => '/customers', 'csrfToken' => 'synthetic-csrf-token']);

// The handler still revalidates a posted selection, CSRF and authorization. This synthetic example does not mutate storage.
$page = $grid->result();
$selection = GridSelection::fromResult($page, $source);
$csrf = new class implements CsrfVerifierInterface {
    public function verify(mixed $candidate): bool { return $candidate === 'synthetic-csrf-token'; }
};
$authorizer = new CallbackRecordAuthorizer(static fn (): bool => true);
$result = (new ActionDispatcher())->dispatch($action, 'POST', 'synthetic-csrf-token', ['1'], true, $selection, $source, $csrf, $authorizer);
assert($result->recordIds === ['1']);
