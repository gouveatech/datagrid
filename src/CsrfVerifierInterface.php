<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid;

interface CsrfVerifierInterface
{
    public function verify(mixed $candidate): bool;
}
