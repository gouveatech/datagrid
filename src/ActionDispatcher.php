<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidGridStateException;

/** Validates a POST action, CSRF token, page-bound ids, fresh records and per-record authorization before invoking a handler. */
final class ActionDispatcher
{
    /** Largest number of records one action request may target; bulk grids cannot render larger pages. */
    public const MAX_SELECTION = 100;

    /**
     * @param array<mixed> $post
     * @return list<string>
     */
    public function bulkIdsFromPost(array $post, string $gridId, GridSelection $currentPage): array
    {
        if (!GridDefinition::isGridId($gridId) || count($post) > 1024) {
            throw new InvalidGridStateException('Grid id or bulk action payload size is invalid.');
        }
        $ids = [];
        foreach ($currentPage->ids as $index => $currentId) {
            $selectedKey = 'gtg_' . $gridId . '_select_' . $index;
            $idKey = 'gtg_' . $gridId . '_selected_id_' . $index;
            if (($post[$selectedKey] ?? null) !== '1' && ($post[$selectedKey] ?? null) !== 1) {
                continue;
            }
            $submittedId = $post[$idKey] ?? null;
            if ((!is_string($submittedId) && !is_int($submittedId)) || (string) $submittedId !== $currentId) {
                throw new InvalidGridStateException('Bulk selection changed after the current page was rendered.');
            }
            $ids[] = $currentId;
        }
        foreach (array_keys($post) as $key) {
            if (is_string($key) && preg_match('/\Agtg_' . preg_quote($gridId, '/') . '_select_[0-9]+\z/D', $key) === 1) {
                $index = (int) substr($key, strrpos($key, '_') + 1);
                if (!array_key_exists($index, $currentPage->ids)) {
                    throw new InvalidGridStateException('Bulk selection contains an index outside the current page.');
                }
            }
        }
        return $ids;
    }

    /**
     * Handles the POST produced by one grid's row or bulk action form. The action id, record ids and
     * confirmation are read from that grid's own parameter namespace; the rendered page is rebuilt from the
     * posted grid state through the scoped source, so ids are bound to the page the user actually saw.
     * CSRF and method are verified once, before any data access.
     *
     * @param array<mixed> $post
     */
    public function dispatchPost(
        GridDefinition $definition,
        DataSourceInterface&RecordLookupInterface $source,
        array $post,
        string $method,
        CsrfVerifierInterface $csrf,
        RecordAuthorizerInterface $authorizer,
        string $csrfFieldName = 'csrf_token',
    ): ActionResult {
        $this->assertRequest($method, $csrf, $post[$csrfFieldName] ?? null);
        $prefix = $definition->parameterPrefix();
        $actionId = $post[$prefix . 'action'] ?? null;
        $action = is_string($actionId) ? $definition->action($actionId) : null;
        if ($action === null) {
            throw new InvalidGridStateException('The posted grid action is unknown.');
        }
        $state = $definition->stateFromQuery($post);
        $selection = GridSelection::fromResult($source->fetch(new GridQuery($definition, $state)), $source);
        $ids = $action->bulk
            ? $this->bulkIdsFromPost($post, $definition->id, $selection)
            : [$post[$prefix . 'record_id'] ?? null];
        $confirmed = ($post[$prefix . 'confirmed'] ?? null) === '1';

        return $this->execute($action, $ids, $confirmed, $selection, $source, $authorizer);
    }

    /** @param array<mixed> $submittedIds */
    public function dispatch(
        GridAction $action,
        string $method,
        mixed $csrfToken,
        array $submittedIds,
        bool $confirmed,
        GridSelection $currentPage,
        RecordLookupInterface $source,
        CsrfVerifierInterface $csrf,
        RecordAuthorizerInterface $authorizer,
    ): ActionResult {
        $this->assertRequest($method, $csrf, $csrfToken);

        return $this->execute($action, $submittedIds, $confirmed, $currentPage, $source, $authorizer);
    }

    private function assertRequest(string $method, CsrfVerifierInterface $csrf, mixed $csrfToken): void
    {
        if (strtoupper($method) !== 'POST' || !$csrf->verify($csrfToken)) {
            throw new InvalidGridStateException('Action requires a valid POST request and CSRF token.');
        }
    }

    /** @param array<mixed> $submittedIds */
    private function execute(
        GridAction $action,
        array $submittedIds,
        bool $confirmed,
        GridSelection $currentPage,
        RecordLookupInterface $source,
        RecordAuthorizerInterface $authorizer,
    ): ActionResult {
        if ($action->destructive && !$confirmed) {
            throw new InvalidGridStateException('The destructive action was not confirmed.');
        }
        if ($submittedIds === [] || count($submittedIds) > self::MAX_SELECTION || (!$action->bulk && count($submittedIds) !== 1)) {
            throw new InvalidGridStateException('Action selection is empty or exceeds its limit.');
        }
        $ids = [];
        foreach ($submittedIds as $id) {
            if (!is_string($id) && !is_int($id)) {
                throw new InvalidGridStateException('Submitted record ids must be scalar.');
            }
            $normalized = (string) $id;
            if ($normalized === '' || strlen($normalized) > 128 || in_array($normalized, $ids, true) || !$currentPage->contains($normalized)) {
                throw new InvalidGridStateException('Action contains an unknown, duplicate or out-of-page record id.');
            }
            $ids[] = $normalized;
        }
        $records = $source->findByIds($ids);
        $byId = [];
        foreach ($records as $record) {
            $id = $source->idOf($record);
            if (!in_array($id, $ids, true) || isset($byId[$id])) {
                throw new InvalidGridStateException('Record lookup returned an unexpected or duplicate id.');
            }
            $byId[$id] = $record;
        }
        if (count($byId) !== count($ids)) {
            throw new InvalidGridStateException('A selected record no longer exists in the active scope.');
        }
        $ordered = [];
        foreach ($ids as $id) {
            $record = $byId[$id];
            // visibleWhen is a server-side precondition, not only a rendering hint: a hidden action must not run.
            if (!$action->isVisibleFor($record)) {
                throw new InvalidGridStateException('Action is not available for every selected record.');
            }
            if (!$authorizer->allows($action, $record)) {
                throw new InvalidGridStateException('Action is not authorized for every selected record.');
            }
            $ordered[] = $record;
        }
        $payload = $action->bulk ? $ordered : $ordered[0];
        $value = ($action->handler)($payload);
        return new ActionResult($action->id, $ids, $value);
    }
}
