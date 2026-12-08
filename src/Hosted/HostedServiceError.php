<?php

declare(strict_types=1);

namespace TDPQ\Hosted;

use RuntimeException;

/** The hosted slicing service refused a request or could not be reached. The message is written for a shop owner. */
final class HostedServiceError extends RuntimeException
{
}
