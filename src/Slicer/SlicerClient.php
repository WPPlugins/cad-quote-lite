<?php

declare(strict_types=1);

namespace TDPQ\Slicer;

/**
 * The slicing service, as the plugin sees it.
 */
interface SlicerClient
{
    /**
     * Queues a model for slicing and returns the service's job id.
     *
     * @param array{machine: string, process: string, filament: string, overrides: array<string, mixed>} $options
     * @throws SlicerUnavailable When the service cannot be reached or refuses the request.
     */
    public function submit(string $filePath, string $extension, array $options): string;

    /**
     * @throws SlicerUnavailable   When the service cannot be reached.
     * @throws SlicerJobNotFound   When the service no longer knows the job, for example after a restart.
     */
    public function fetch(string $jobId): SliceJob;

    /**
     * Lists the slicer's preset vendors, or one vendor's printers, processes and filaments.
     *
     * @return array<string, mixed> The service's JSON: {vendors} or {machines, processes, filaments}.
     * @throws SlicerUnavailable When the service cannot be reached or rejects the key.
     */
    public function presets(?string $vendor = null): array;

    /**
     * Describes the plan behind the configured key.
     *
     * @return array{plan: string, monthlySlices: ?int, slicesUsed: ?int, resetsAt: ?string, status: string, expiresAt: ?string}
     * @throws SlicerUnavailable When the service cannot be reached, or the account cannot be used.
     *                           For an account problem the message is the service's own explanation.
     */
    public function account(): array;

    /**
     * How busy the service is and what it runs on: jobs waiting and running, recent slice times, and the machine's
     * processors, load, memory and disk. Only a service run by the shop itself answers this.
     *
     * @return array<string, mixed>|null The service's JSON, or null when the service does not report stats,
     *                                    as the hosted service and slicing services from before CAD Quote 0.17.0 do not.
     * @throws SlicerUnavailable When the service cannot be reached or rejects the key.
     */
    public function stats(): ?array;
}
