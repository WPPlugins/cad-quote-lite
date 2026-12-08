<?php

declare(strict_types=1);

namespace TDPQ\Saved;

use RuntimeException;

/** A quote that cannot be saved as sent. The message is written for the customer. */
final class CannotSave extends RuntimeException
{
}
