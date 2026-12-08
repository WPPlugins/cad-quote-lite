<?php

declare(strict_types=1);

namespace TDPQ\Quote;

use RuntimeException;

/**
 * An upload the customer can fix. The message is shown to them.
 */
final class InvalidUpload extends RuntimeException
{
}
