<?php

declare(strict_types=1);

namespace GameTracker\Api\Exceptions;

/** Anything that went wrong with a request. The code is the HTTP status, or 0 when there was no answer. */
class ApiException extends \RuntimeException
{
}
