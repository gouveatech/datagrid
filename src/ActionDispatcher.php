<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidGridStateException;

/** Validates a POST action, CSRF token, page-bound ids, fresh records and per-record authorization before invoking a handler. */
final class ActionDispatcher
{
    /**
     * @param array<mixed> $post
     * @return list<string>
     */
    public function bulkIdsFromPost(array $post, string $gridId, GridSelection $currentPage): array
    {
        if (!GridDefinition::isIdentifier($gridId) || count($post) > 1024) {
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
        if (strtoupper($method) !== 'POST' || !$csrf->verify($csrfToken)) {
            throw new InvalidGridStateException('Action requires a valid POST request and CSRF token.');
        }
        if ($action->destructive && !$confirmed) {
            throw new InvalidGridStateException('The destructive action was not confirmed.');
        }
        if ($submittedIds === [] || count($submittedIds) > 100 || (!$action->bulk && count($submittedIds) !== 1)) {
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
