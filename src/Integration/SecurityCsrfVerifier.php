<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Integration;

use GouveaTech\DataGrid\CsrfVerifierInterface;
use GouveaTech\Security\Csrf\CsrfProtector;

/** Adapter for the optional gouveatech/security CSRF protector. */
final class SecurityCsrfVerifier implements CsrfVerifierInterface
{
    public function __construct(private readonly CsrfProtector $protector)
    {
    }

    public function verify(mixed $candidate): bool
    {
        return $this->protector->verify($candidate);
    }
}
