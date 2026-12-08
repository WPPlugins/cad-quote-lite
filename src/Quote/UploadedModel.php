<?php

declare(strict_types=1);

namespace TDPQ\Quote;

/**
 * A customer's model file as stored on the server. The token is how a browser refers to it.
 */
final class UploadedModel
{
    public function __construct(
        public readonly int $id,
        public readonly string $token,
        public readonly string $originalName,
        public readonly string $path,
        /** Which service the file was uploaded for; see TDPQ\Service. */
        public readonly string $service,
    ) {
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->path, PATHINFO_EXTENSION));
    }
}
