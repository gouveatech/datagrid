<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Integration;

use Closure;
use GouveaTech\Authorization\Contract\AuthorizationManagerInterface;
use GouveaTech\Authorization\Request\AuthorizationRequest;
use GouveaTech\DataGrid\GridAction;
use GouveaTech\DataGrid\RecordAuthorizerInterface;
use LogicException;

/** Delegates each freshly re-fetched record to the optional framework Authorization manager. */
final class AuthorizationRecordAuthorizer implements RecordAuthorizerInterface
{
    /** @param Closure(GridAction, array<string, mixed>): AuthorizationRequest $requestFactory */
    public function __construct(
        private readonly AuthorizationManagerInterface $manager,
        private readonly Closure $requestFactory,
    ) {
    }

    /** @param array<string, mixed> $record */
    public function allows(GridAction $action, array $record): bool
    {
        $request = self::validatedRequest(($this->requestFactory)($action, $record));

        return $this->manager->allows($request);
    }

    private static function validatedRequest(mixed $request): AuthorizationRequest
    {
        if (!$request instanceof AuthorizationRequest) {
            throw new LogicException('Authorization request factory must return AuthorizationRequest.');
        }
        return $request;
    }
}
