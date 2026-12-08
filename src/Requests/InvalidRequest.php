<?php

declare(strict_types=1);

namespace TDPQ\Requests;

use RuntimeException;

/** A quote request that cannot be accepted as sent. The message is written for the customer. */
final class InvalidRequest extends RuntimeException
{
}
