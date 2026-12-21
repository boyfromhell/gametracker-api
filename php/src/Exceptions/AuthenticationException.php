<?php

declare(strict_types=1);

namespace GameTracker\Api\Exceptions;

/** The token is missing, wrong or revoked. */
final class AuthenticationException extends ApiException
{
}
