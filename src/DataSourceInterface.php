<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

interface DataSourceInterface
{
    public function fetch(GridQuery $query): GridResult;
}
