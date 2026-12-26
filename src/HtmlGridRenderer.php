<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Html\UrlPolicy;
use GouveaTech\I18n\Translation\TranslatorInterface;

/** Semantic table with accessible GET controls, bounded page links and no-JavaScript POST action forms. */
final class HtmlGridRenderer implements GridRendererInterface
{
    public function __construct(
        private readonly CellFormatterInterface $formatter = new DefaultCellFormatter(),
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    /** @param array<string, mixed> $options */
    public function render(GridQuery $query, GridResult $result, array $options = []): TrustedHtml
    {
        $definition = $query->definition;
        $state = $query->state;
        $messages = new GridMessages($definition->locale, $this->translator);
        $baseUrl = $this->stringOption($options, 'baseUrl', '');
        if ($baseUrl !== '') {
            if (preg_match('/\A(?:[A-Za-z][A-Za-z0-9+.-]*:|\/\/)/', $baseUrl) === 1) {
                throw new InvalidGridStateException('Grid base URL must stay on the current origin.');
            }
            UrlPolicy::assertAllowed($baseUrl);
        }
        $parameters = $options['queryParameters'] ?? [];
        if (!is_array($parameters) || count($parameters) > 128) {
            throw new InvalidGridStateException('Renderer query parameters are invalid or too numerous.');
        }
        $csrfToken = $options['csrfToken'] ?? null;
        if ($csrfToken !== null && (!is_string($csrfToken) || strlen($csrfToken) > 4096)) {
            throw new InvalidGridStateException('Renderer CSRF token must be a short string.');
        }
        $csrfValue = is_string($csrfToken) ? $csrfToken : null;
        $csrfField = $this->stringOption($options, 'csrfFieldName', 'csrf_token');
        if (!self::isInputName($csrfField)) {
            throw new InvalidGridStateException('CSRF field name is invalid.');
        }

        $visibleColumns = $definition->visibleColumns($state->visibleColumns);
        $hasBulk = $csrfValue !== null && array_filter($definition->actions, static fn (GridAction $action): bool => $action->bulk) !== [];
        $hasRowActions = $csrfValue !== null && array_filter($definition->actions, static fn (GridAction $action): bool => !$action->bulk) !== [];
        $parts = [];
        $titleId = 'gtg-title-' . $definition->id;
        $parts[] = Element::render('h2', Attributes::of(['id' => $titleId, 'class' => 'gt-datagrid__title']), $definition->title);
        $parts[] = $this->renderControls($query, $baseUrl, $parameters, $messages);
        if ($hasBulk) {
            $parts[] = $this->renderBulkForm($query, $csrfValue, $csrfField, $messages);
        }
        $summaryKey = $result->total === 1 ? 'summary.one' : 'summary.other';
        $parts[] = Element::render('p', Attributes::of([
            'class' => 'gt-datagrid__summary',
            'role' => 'status',
            'aria-live' => 'polite',
            'aria-atomic' => 'true',
        ]), $messages->text($summaryKey, ['count' => $result->total, 'page' => $result->page, 'pages' => max(1, $result->totalPages())]));
        $parts[] = $this->renderTable($query, $result, $visibleColumns, $hasBulk, $hasRowActions, $csrfValue, $csrfField, $options, $baseUrl, $parameters, $messages);
        $parts[] = $this->renderPagination($query, $result, $baseUrl, $parameters, $messages);

        $content = Element::render('section', Attributes::of([
            'class' => 'gt-datagrid',
            'aria-labelledby' => $titleId,
            'data-grid-id' => $definition->id,
        ]), TrustedHtml::join(...$parts));

        $frameId = $options['uiLiveFrameId'] ?? null;
        if (is_string($frameId) && $frameId !== '') {
            if (!class_exists(\GouveaTech\UiLive\Frame\Frames::class)) {
                throw new InvalidGridStateException('UI Live frame requested but gouveatech/ui-live is not installed.');
            }
            return \GouveaTech\DataGrid\Integration\UiLiveFrame::wrap($frameId, $content, $definition->title);
        }
        return $content;
    }

    /** @param array<mixed> $parameters */
    private function renderControls(GridQuery $query, string $baseUrl, array $parameters, GridMessages $messages): TrustedHtml
    {
        $definition = $query->definition;
        $state = $query->state;
        $prefix = 'gtg_' . $definition->id . '_';
        $parts = [];
        foreach ($this->otherParameters($parameters, $prefix) as $name => $value) {
            $parts[] = $this->hidden($name, $value);
        }
        foreach ($state->toQueryParameters($definition) as $name => $value) {
            if ($name === $prefix . 'page' || str_starts_with($name, $prefix . 'q') || str_starts_with($name, $prefix . 'f_')
                || $name === $prefix . 'per_page' || $name === $prefix . 'visible_set' || str_starts_with($name, $prefix . 'v_')
            ) {
                continue;
            }
            $parts[] = $this->hidden($name, $value);
        }
        $parts[] = Element::render('input', Attributes::of(['type' => 'search', 'id' => 'gtg-search-' . $definition->id, 'name' => $prefix . 'q', 'value' => $state->search, 'maxlength' => $definition->maxSearchLength, 'aria-label' => $messages->text('search.aria', ['title' => $definition->title])]));
        $parts[] = Element::render('label', Attributes::of(['for' => 'gtg-search-' . $definition->id]), $messages->text('search.label'));

        foreach ($definition->filters as $filter) {
            $value = $state->filters[$filter->id] ?? null;
            $parts[] = $this->filterControl($filter, $prefix, $value, $messages);
        }
        $parts[] = Element::render('label', Attributes::of(['for' => 'gtg-size-' . $definition->id]), $messages->text('page_size.label'));
        $sizeOptions = [];
        foreach ($definition->pageSizes as $size) {
            $sizeOptions[] = Element::render('option', Attributes::of(['value' => $size, 'selected' => $size === $state->perPage]), (string) $size);
        }
        $parts[] = Element::render('select', Attributes::of(['id' => 'gtg-size-' . $definition->id, 'name' => $prefix . 'per_page']), TrustedHtml::join(...$sizeOptions));

        $parts[] = $this->hidden($prefix . 'visible_set', '1');
        $primaryVisibleId = null;
        foreach ($definition->columns as $column) {
            if ($column->visible) {
                $primaryVisibleId = $column->id;
                break;
            }
        }
        foreach ($definition->columns as $column) {
            if (!$column->visible) {
                continue;
            }
            if ($column->id === $primaryVisibleId) {
                $parts[] = $this->hidden($prefix . 'v_' . $column->id, '1');
                $parts[] = Element::render('span', Attributes::of(['class' => 'gt-datagrid__primary-column']), $messages->text('column.always_shown', ['label' => $column->label]));
                continue;
            }
            $checked = $state->visibleColumns === null ? true : in_array($column->id, $state->visibleColumns, true);
            $parts[] = Element::render('label', Attributes::of(['class' => 'gt-datagrid__column-toggle']), TrustedHtml::join(
                Element::render('input', Attributes::of(['type' => 'checkbox', 'name' => $prefix . 'v_' . $column->id, 'value' => '1', 'checked' => $checked])),
                $messages->text('column.show', ['label' => $column->label]),
            ));
        }
        $parts[] = Element::render('button', Attributes::of(['type' => 'submit', 'class' => 'gt-datagrid__button']), $messages->text('filters.apply'));
        $clear = $this->url($baseUrl, $this->otherParameters($parameters, $prefix));
        $parts[] = Element::render('a', Attributes::of(['href' => $clear, 'class' => 'gt-datagrid__clear']), $messages->text('filters.clear'));

        return Element::render('form', Attributes::of(['class' => 'gt-datagrid__filters', 'method' => 'get', 'action' => $baseUrl === '' ? null : $baseUrl]), TrustedHtml::join(...$parts));
    }

    /** @param string|list<string>|array{0: string, 1: string}|null $value */
    private function filterControl(GridFilter $filter, string $prefix, string|array|null $value, GridMessages $messages): TrustedHtml
    {
        $name = $prefix . 'f_' . $filter->id;
        $id = 'gtg-filter-' . $filter->id . '-' . substr(hash('sha256', $prefix), 0, 8);
        $label = Element::render('label', Attributes::of(['for' => $id]), $filter->label);
        if ($filter->kind === 'multi') {
            $parts = [Element::render('legend', Attributes::none(), $filter->label)];
            foreach ($filter->options as $option => $optionLabel) {
                $optionId = $id . '-' . $option;
                $parts[] = Element::render('input', Attributes::of([
                    'type' => 'checkbox', 'id' => $optionId, 'name' => $name . '_' . $option, 'value' => '1',
                    'checked' => is_array($value) && in_array((string) $option, $value, true),
                ]));
                $parts[] = Element::render('label', Attributes::of(['for' => $optionId]), $optionLabel);
            }
            return Element::render('fieldset', Attributes::of(['class' => 'gt-datagrid__filter-options']), TrustedHtml::join(...$parts));
        }
        if ($filter->kind === 'range') {
            $from = is_array($value) ? (string) ($value[0] ?? '') : '';
            $to = is_array($value) ? (string) ($value[1] ?? '') : '';
            $rangeInputType = $filter->rangeType === 'date' ? 'date' : 'number';
            return TrustedHtml::join(
                Element::render('fieldset', Attributes::of(['class' => 'gt-datagrid__range']),
                    TrustedHtml::join(
                        Element::render('legend', Attributes::none(), $filter->label),
                        Element::render('label', Attributes::of(['for' => $id . '-from']), $messages->text('filter.from')),
                        Element::render('input', Attributes::of(['type' => $rangeInputType, 'id' => $id . '-from', 'name' => $name . '_from', 'value' => $from, 'maxlength' => 200, 'step' => $rangeInputType === 'number' ? 'any' : null])),
                        Element::render('label', Attributes::of(['for' => $id . '-to']), $messages->text('filter.to')),
                        Element::render('input', Attributes::of(['type' => $rangeInputType, 'id' => $id . '-to', 'name' => $name . '_to', 'value' => $to, 'maxlength' => 200, 'step' => $rangeInputType === 'number' ? 'any' : null])),
                    ),
                ),
            );
        }
        if (in_array($filter->kind, ['boolean', 'nullable', 'select'], true)) {
            $choices = ['' => $messages->text('filter.any')];
            if ($filter->kind === 'boolean') {
                $choices += ['0' => $messages->text('filter.no'), '1' => $messages->text('filter.yes')];
            } elseif ($filter->kind === 'nullable') {
                $choices += ['null' => $messages->text('filter.is_empty'), 'not_null' => $messages->text('filter.has_value')];
            } else {
                $choices += $filter->options;
            }
            $options = [];
            foreach ($choices as $choice => $choiceLabel) {
                // Numeric option values ("0", "1", "10") become integer array keys, so compare as strings.
                $options[] = Element::render('option', Attributes::of(['value' => (string) $choice, 'selected' => (string) $choice === $value]), $choiceLabel);
            }
            return TrustedHtml::join($label, Element::render('select', Attributes::of(['id' => $id, 'name' => $name]), TrustedHtml::join(...$options)));
        }
        $type = match ($filter->kind) {
            'number' => 'number',
            'date' => 'date',
            default => 'search',
        };
        return TrustedHtml::join($label, Element::render('input', Attributes::of(['type' => $type, 'id' => $id, 'name' => $name, 'value' => is_string($value) ? $value : '', 'maxlength' => 200])));
    }

    /** @param list<GridColumn> $columns */
    /**
     * @param list<GridColumn> $columns
     * @param array<string, mixed> $options
     * @param array<mixed> $queryParameters
     */
    private function renderTable(GridQuery $query, GridResult $result, array $columns, bool $hasBulk, bool $hasRowActions, ?string $csrfToken, string $csrfField, array $options, string $baseUrl, array $queryParameters, GridMessages $messages): TrustedHtml
    {
        $definition = $query->definition;
        $primarySortId = array_key_first($query->state->sort);
        if ($primarySortId === null && $definition->defaultSort !== []) {
            $primarySortId = $definition->defaultSort[0][0];
        }
        $header = [];
        if ($hasBulk) {
            $header[] = Element::render('th', Attributes::of(['scope' => 'col']), $messages->text('selection.column'));
        }
        foreach ($columns as $column) {
            $direction = $query->state->sort[$column->id] ?? null;
            if ($direction === null) {
                foreach ($definition->defaultSort as [$defaultId, $defaultDirection]) {
                    if ($defaultId === $column->id) {
                        $direction = $defaultDirection;
                        break;
                    }
                }
            }
            $ariaSort = $column->id === $primarySortId
                ? ($direction === 'ASC' ? 'ascending' : ($direction === 'DESC' ? 'descending' : null))
                : null;
            $label = $column->label;
            if ($column->sortable) {
                $next = $direction === 'ASC' ? 'DESC' : 'ASC';
                $sort = [$column->id => $next] + $query->state->sort;
                $sortedState = $query->state->withSort(array_slice($sort, 0, 3, true));
                $parameters = $this->otherParameters($queryParameters, 'gtg_' . $definition->id . '_') + $sortedState->toQueryParameters($definition);
                $parameters['gtg_' . $definition->id . '_page'] = '1';
                $label = Element::render('a', Attributes::of(['href' => $this->url($baseUrl, $parameters), 'aria-label' => $messages->text('sort.by', ['label' => $column->label])]), $column->label);
            }
            $header[] = Element::render('th', Attributes::of(['scope' => 'col', 'aria-sort' => $column->sortable ? $ariaSort : null, 'data-priority' => $column->responsivePriority, 'class' => 'gt-datagrid__align-' . $column->alignment . ' gt-datagrid__width-' . $column->width]), $label);
        }
        if ($hasRowActions) {
            $header[] = Element::render('th', Attributes::of(['scope' => 'col']), $messages->text('actions.column'));
        }
        $rows = [];
        foreach ($result->items as $index => $record) {
            $cells = [];
            if ($hasBulk) {
                $id = $this->recordId($record, $options);
                $formId = 'gtg-bulk-' . $definition->id;
                $cells[] = Element::render('td', Attributes::of(['data-label' => $messages->text('selection.column'), 'data-priority' => 0]), TrustedHtml::join(
                    Element::render('input', Attributes::of(['type' => 'checkbox', 'name' => 'gtg_' . $definition->id . '_select_' . $index, 'value' => '1', 'form' => $formId, 'aria-label' => $messages->text('selection.record', ['id' => $id])])),
                    $this->hidden('gtg_' . $definition->id . '_selected_id_' . $index, $id, $formId),
                ));
            }
            foreach ($columns as $column) {
                if (!$column->isVisibleFor($record)) {
                    $cells[] = Element::render('td', Attributes::of(['data-label' => $column->label, 'data-priority' => $column->responsivePriority, 'class' => 'gt-datagrid__cell-empty']), $column->emptyValue);
                    continue;
                }
                $cells[] = Element::render('td', Attributes::of(['data-label' => $column->label, 'data-priority' => $column->responsivePriority, 'class' => 'gt-datagrid__align-' . $column->alignment]), $this->formatCell($column, $record, $messages));
            }
            if ($hasRowActions) {
                $actions = [];
                foreach ($definition->actions as $action) {
                    if ($action->bulk || !$action->isVisibleFor($record)) {
                        continue;
                    }
                    $actions[] = $this->renderRowAction($query, $action, $record, $csrfToken, $csrfField, $options, $messages);
                }
                $cells[] = Element::render('td', Attributes::of(['data-label' => $messages->text('actions.column'), 'data-priority' => 4]), TrustedHtml::join(...$actions));
            }
            $rows[] = Element::render('tr', Attributes::none(), TrustedHtml::join(...$cells));
        }
        if ($rows === []) {
            $rows[] = Element::render('tr', Attributes::none(), Element::render('td', Attributes::of(['colspan' => max(1, count($columns) + (int) $hasBulk + (int) $hasRowActions), 'class' => 'gt-datagrid__empty']), $messages->text('results.empty')));
        }
        return Element::render('table', Attributes::of(['class' => 'gt-datagrid__table']), TrustedHtml::join(
            Element::render('caption', Attributes::of(['class' => 'gt-datagrid__caption']), $definition->title),
            Element::render('thead', Attributes::none(), Element::render('tr', Attributes::none(), TrustedHtml::join(...$header))),
            Element::render('tbody', Attributes::none(), TrustedHtml::join(...$rows)),
        ));
    }

    private function renderBulkForm(GridQuery $query, ?string $csrfToken, string $csrfField, GridMessages $messages): TrustedHtml
    {
        if ($csrfToken === null) {
            throw new InvalidGridStateException('Bulk actions require a CSRF token.');
        }
        $definition = $query->definition;
        $id = 'gtg-bulk-' . $definition->id;
        $actions = [];
        foreach ($definition->actions as $action) {
            if ($action->bulk) {
                $actions[] = Element::render('option', Attributes::of(['value' => $action->id]), $action->label);
            }
        }
        $parts = [
            $this->hidden($csrfField, (string) $csrfToken),
            ...$this->stateFields($query),
            Element::render('label', Attributes::of(['for' => $id . '-action']), $messages->text('bulk.action')),
            Element::render('select', Attributes::of(['id' => $id . '-action', 'name' => 'gtg_' . $definition->id . '_action']), TrustedHtml::join(...$actions)),
            Element::render('button', Attributes::of(['type' => 'submit', 'class' => 'gt-datagrid__button']), $messages->text('bulk.apply')),
        ];
        foreach ($definition->actions as $action) {
            if ($action->bulk && $action->destructive) {
                $confirmId = $id . '-confirm-' . $action->id;
                $parts[] = Element::render('input', Attributes::of(['type' => 'checkbox', 'id' => $confirmId, 'name' => 'gtg_' . $definition->id . '_confirmed', 'value' => '1', 'required' => true]));
                $parts[] = Element::render('label', Attributes::of(['for' => $confirmId]), $action->usesDefaultConfirmationLabel ? $messages->text('action.confirm_default') : $action->confirmationLabel);
                break;
            }
        }
        return Element::render('form', Attributes::of(['id' => $id, 'method' => 'post', 'action' => $this->bulkEndpoint($definition)]), TrustedHtml::join(...$parts));
    }

    /** @param array<string, mixed> $record */
    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $options
     */
    private function renderRowAction(GridQuery $query, GridAction $action, array $record, ?string $csrfToken, string $csrfField, array $options, GridMessages $messages): TrustedHtml
    {
        if ($csrfToken === null) {
            throw new InvalidGridStateException('Row actions require a CSRF token.');
        }
        $prefix = $query->definition->parameterPrefix();
        $id = $this->recordId($record, $options);
        $parts = [
            $this->hidden($csrfField, (string) $csrfToken),
            ...$this->stateFields($query),
            $this->hidden($prefix . 'action', $action->id),
            $this->hidden($prefix . 'record_id', $id),
            Element::render('button', Attributes::of(['type' => 'submit', 'class' => 'gt-datagrid__button']), $action->label),
        ];
        if ($action->destructive) {
            $confirmId = 'gtg-confirm-' . $query->definition->id . '-' . $action->id . '-' . substr(hash('sha256', $id), 0, 16);
            $parts[] = Element::render('input', Attributes::of(['type' => 'checkbox', 'id' => $confirmId, 'name' => $prefix . 'confirmed', 'value' => '1', 'required' => true]));
            $parts[] = Element::render('label', Attributes::of(['for' => $confirmId]), $action->usesDefaultConfirmationLabel ? $messages->text('action.confirm_default') : $action->confirmationLabel);
        }
        return Element::render('form', Attributes::of(['method' => 'post', 'action' => $action->endpoint, 'class' => 'gt-datagrid__row-action']), TrustedHtml::join(...$parts));
    }

    /** @param array<mixed> $parameters */
    private function renderPagination(GridQuery $query, GridResult $result, string $baseUrl, array $parameters, GridMessages $messages): TrustedHtml
    {
        $last = max(1, $result->totalPages());
        // A page beyond the end (stale link, rows deleted meanwhile) still offers a way back to real pages.
        if ($last <= 1 && $result->page <= 1) {
            return TrustedHtml::empty();
        }
        $prefix = 'gtg_' . $query->definition->id . '_';
        $kept = $this->otherParameters($parameters, $prefix) + $query->state->toQueryParameters($query->definition);
        $items = [];
        $window = 2;
        $pages = [1];
        for ($page = max(2, $result->page - $window); $page <= min($last - 1, $result->page + $window); $page++) {
            $pages[] = $page;
        }
        $pages[] = $last;
        if ($result->hasPreviousPage()) {
            $target = $kept;
            $target[$prefix . 'page'] = (string) min($result->page - 1, $last);
            $items[] = Element::render('li', Attributes::none(), Element::render('a', Attributes::of([
                'href' => $this->url($baseUrl, $target),
                'aria-label' => $messages->text('pagination.previous_aria'),
            ]), $messages->text('pagination.previous')));
        }
        $previous = 0;
        foreach (array_values(array_unique($pages)) as $page) {
            if ($page - $previous > 1) {
                $items[] = Element::render('li', Attributes::none(), Element::render('span', Attributes::of(['aria-hidden' => 'true']), '…'));
            }
            $target = $kept;
            $target[$prefix . 'page'] = (string) $page;
            $items[] = Element::render('li', Attributes::none(), Element::render('a', Attributes::of([
                'href' => $this->url($baseUrl, $target),
                'aria-current' => $page === $result->page ? 'page' : null,
                'aria-label' => $messages->text('pagination.page', ['page' => $page]),
            ]), (string) $page));
            $previous = $page;
        }
        if ($result->hasNextPage()) {
            $target = $kept;
            $target[$prefix . 'page'] = (string) ($result->page + 1);
            $items[] = Element::render('li', Attributes::none(), Element::render('a', Attributes::of([
                'href' => $this->url($baseUrl, $target),
                'aria-label' => $messages->text('pagination.next_aria'),
            ]), $messages->text('pagination.next')));
        }
        return Element::render('nav', Attributes::of(['class' => 'gt-datagrid__pagination', 'aria-label' => $messages->text('pagination.navigation')]), Element::render('ul', Attributes::of(['class' => 'gt-datagrid__page-list']), TrustedHtml::join(...$items)));
    }

    /** @param array<string, mixed> $record */
    private function formatCell(GridColumn $column, array $record, GridMessages $messages): TrustedHtml
    {
        $value = $column->value($record);
        if ($this->formatter instanceof DefaultCellFormatter) {
            return $this->formatter->formatWithBooleanLabel(
                $column,
                $value,
                $record,
                fn (bool $boolean): string => $messages->text($boolean ? 'value.boolean_yes' : 'value.boolean_no'),
            );
        }

        return $this->formatter->format($column, $value, $record);
    }

    /** @return list<TrustedHtml> The grid state, so the action handler can rebuild the page the user saw. */
    private function stateFields(GridQuery $query): array
    {
        $fields = [];
        foreach ($query->state->toQueryParameters($query->definition) as $name => $value) {
            $fields[] = $this->hidden($name, $value);
        }
        return $fields;
    }

    private function hidden(string $name, string $value, ?string $form = null): TrustedHtml
    {
        if (!self::isInputName($name)) {
            throw new InvalidGridStateException('Form field name is invalid.');
        }
        return Element::render('input', Attributes::of(['type' => 'hidden', 'name' => $name, 'value' => $value, 'form' => $form]));
    }

    /**
     * @param array<mixed> $parameters
     * @return array<string, string>
     */
    private function otherParameters(array $parameters, string $ownPrefix): array
    {
        $result = [];
        foreach ($parameters as $name => $value) {
            if (!is_string($name) || !self::isInputName($name) || str_starts_with($name, $ownPrefix)
                || (!is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value))
            ) {
                continue;
            }
            $string = (string) $value;
            if (strlen($string) <= 2048 && count($result) < 128) {
                $result[$name] = $string;
            }
        }
        return $result;
    }

    /** @param array<string, string> $parameters */
    private function url(string $baseUrl, array $parameters): string
    {
        if ($baseUrl === '') {
            $baseUrl = '?';
        }
        $path = explode('?', $baseUrl, 2)[0];
        if (isset($baseUrl[0]) && $baseUrl[0] === '?') {
            $path = '';
        }
        $query = http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
        $url = $path . ($query === '' ? '' : '?' . $query);
        return UrlPolicy::isAllowed($url) ? $url : '?';
    }

    private function bulkEndpoint(GridDefinition $definition): string
    {
        foreach ($definition->actions as $action) {
            if ($action->bulk) {
                return $action->endpoint;
            }
        }
        throw new InvalidGridStateException('Bulk form has no configured action endpoint.');
    }

    /** @param array<string, mixed> $record */
    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $options
     */
    private function recordId(array $record, array $options): string
    {
        $resolver = $options['recordIdResolver'] ?? null;
        if ($resolver instanceof \Closure) {
            $resolved = $resolver($record);
            if (is_string($resolved) && $resolved !== '' && strlen($resolved) <= 128) {
                return $resolved;
            }
            throw new InvalidGridStateException('Record id resolver returned an invalid id.');
        }
        foreach (['id', 'uuid', 'key'] as $field) {
            if (isset($record[$field]) && (is_string($record[$field]) || is_int($record[$field])) && (string) $record[$field] !== '' && strlen((string) $record[$field]) <= 128) {
                return (string) $record[$field];
            }
        }
        // A placeholder id would make every row action target the same, nonexistent record.
        throw new InvalidGridStateException('Grid actions need a record id: pass recordIdResolver or use a RecordLookupInterface source.');
    }

    /** @param array<string, mixed> $options */
    private function stringOption(array $options, string $key, string $default): string
    {
        $value = $options[$key] ?? $default;
        if (!is_string($value)) {
            throw new InvalidGridStateException('Renderer option ' . $key . ' must be a string.');
        }
        return $value;
    }

    private static function isInputName(string $name): bool
    {
        return preg_match('/\A[a-zA-Z][a-zA-Z0-9_-]{0,127}\z/D', $name) === 1;
    }
}
