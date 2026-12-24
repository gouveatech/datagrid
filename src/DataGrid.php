<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

use GouveaTech\Ui\Html\TrustedHtml;

final class DataGrid
{
    public function __construct(
        public readonly GridDefinition $definition,
        private readonly DataSourceInterface $source,
        private readonly GridRendererInterface $renderer = new HtmlGridRenderer(),
    ) {
    }

    /**
     * @param array<mixed> $queryParameters
     * @param array<string, mixed> $renderOptions
     */
    public function render(array $queryParameters = [], array $renderOptions = []): TrustedHtml
    {
        $state = $this->definition->stateFromQuery($queryParameters);
        $query = new GridQuery($this->definition, $state);
        $result = $this->source->fetch($query);
        $renderOptions['queryParameters'] = $queryParameters;
        if ($this->source instanceof RecordLookupInterface) {
            $renderOptions['recordIdResolver'] = fn (array $record): string => $this->source->idOf($record);
        }
        return $this->renderer->render($query, $result, $renderOptions);
    }

    /** @param array<mixed> $queryParameters */
    public function result(array $queryParameters = []): GridResult
    {
        return $this->source->fetch(new GridQuery($this->definition, $this->definition->stateFromQuery($queryParameters)));
    }

    public function source(): DataSourceInterface
    {
        return $this->source;
    }
}
