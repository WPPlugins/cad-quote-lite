<?php

declare(strict_types=1);

namespace TDPQ\Slicer;

use TDPQ\Pricing\SliceEstimate;

/**
 * The state of one slicing job: still working, finished with an estimate, or failed with the slicer's reason.
 */
final class SliceJob
{
    /** @param array{float, float, float} $sizeMm Width, depth and height of the part as printed; zeros when unknown. */
    private function __construct(
        public readonly ?SliceEstimate $estimate,
        public readonly ?string $error,
        public readonly array $sizeMm = [0.0, 0.0, 0.0],
        /** @var list<list<float>>|null How the service turned the part before slicing it; null when it was left as drawn, or the service does not turn parts. */
        public readonly ?array $rotation = null,
    ) {
    }

    /**
     * A rotation from the service as rows of a 3 x 3 matrix, or null for none: when it is missing, malformed, or leaves the part as it was.
     *
     * @return list<list<float>>|null
     */
    public static function rotation(mixed $rows): ?array
    {
        if (! is_array($rows) || count($rows) !== 3) {
            return null;
        }
        $matrix = [];
        foreach (array_values($rows) as $row) {
            if (! is_array($row) || count($row) !== 3 || array_filter($row, static fn (mixed $value): bool => ! is_int($value) && ! is_float($value)) !== []) {
                return null;
            }
            $matrix[] = array_map('floatval', array_values($row));
        }
        return $matrix === [[1.0, 0.0, 0.0], [0.0, 1.0, 0.0], [0.0, 0.0, 1.0]] ? null : $matrix;
    }

    /** @param array<string, mixed> $payload The service's job JSON. */
    public static function fromPayload(array $payload): self
    {
        return match ($payload['status'] ?? null) {
            'done' => new self(
                new SliceEstimate((float) $payload['result']['filamentGrams'], (int) $payload['result']['printTimeSeconds']),
                null,
                array_map('floatval', array_slice(array_pad((array) ($payload['result']['sizeMm'] ?? []), 3, 0), 0, 3)),
                self::rotation($payload['result']['rotation'] ?? null),
            ),
            'failed' => new self(null, (string) ($payload['error'] ?? '')),
            'queued', 'running' => new self(null, null),
            default => throw new SlicerUnavailable('The slicing service sent an unexpected reply.'),
        };
    }

    public function isPending(): bool
    {
        return $this->estimate === null && $this->error === null;
    }
}
