<?php

declare(strict_types=1);

namespace TDPQ\Slicer;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.


/**
 * Talks to the slicing service over HTTP.
 *
 * Uploads go through cURL directly because it streams the model from disk;
 * WordPress's HTTP API would need the whole file, often tens of megabytes, held in memory.
 */
final class HttpSlicerClient implements SlicerClient
{
    private const UPLOAD_TIMEOUT_SECONDS = 120;
    private const STATUS_TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
    ) {
    }

    public function submit(string $filePath, string $extension, array $options): string
    {
        [$status, $payload] = $this->request('/v1/jobs', self::UPLOAD_TIMEOUT_SECONDS, [
            'options' => (string) wp_json_encode($options),
        ], ['model', 'model.' . $extension, $filePath]);

        if ($status !== 202 || empty($payload['id'])) {
            throw new SlicerUnavailable(self::explain($status, $payload));
        }
        return (string) $payload['id'];
    }

    public function fetch(string $jobId): SliceJob
    {
        [$status, $payload] = $this->request('/v1/jobs/' . rawurlencode($jobId), self::STATUS_TIMEOUT_SECONDS);

        if ($status === 404) {
            throw new SlicerJobNotFound();
        }
        if ($status !== 200) {
            throw new SlicerUnavailable(sprintf('The slicing service returned status %d.', $status));
        }
        return SliceJob::fromPayload($payload);
    }

    public function presets(?string $vendor = null): array
    {
        $query = $vendor === null ? '' : '?vendor=' . rawurlencode($vendor);
        return $this->get('/v1/presets' . $query);
    }

    public function account(): array
    {
        $account = $this->get('/v1/account');
        return [
            'plan' => (string) ($account['plan'] ?? ''),
            'monthlySlices' => isset($account['monthlySlices']) ? (int) $account['monthlySlices'] : null,
            'slicesUsed' => isset($account['slicesUsed']) ? (int) $account['slicesUsed'] : null,
            'resetsAt' => isset($account['resetsAt']) ? (string) $account['resetsAt'] : null,
            'status' => (string) ($account['status'] ?? ''),
            'expiresAt' => isset($account['expiresAt']) ? (string) $account['expiresAt'] : null,
            // Whether the plan is a paid subscription, which has a billing page to manage.
            'billed' => ! empty($account['billed']),
        ];
    }

    public function stats(): ?array
    {
        [$status, $payload] = $this->request('/v1/stats', self::STATUS_TIMEOUT_SECONDS);
        if ($status === 404) {
            return null;
        }
        if ($status !== 200) {
            throw new SlicerUnavailable(self::explain($status, $payload));
        }
        return $payload;
    }

    /**
     * @return array<string, mixed>
     * @throws SlicerUnavailable
     */
    private function get(string $path): array
    {
        [$status, $payload] = $this->request($path, self::STATUS_TIMEOUT_SECONDS);
        if ($status === 200) {
            return $payload;
        }
        throw new SlicerUnavailable(self::explain($status, $payload));
    }

    /**
     * Why the service said no. Account problems (suspended, over the allowance) come with the service's
     * own wording, which is written for a shop owner, so that is passed on as it is.
     *
     * @param array<string, mixed> $payload
     */
    private static function explain(int $status, array $payload): string
    {
        if ($status === 401) {
            return 'The slicing service rejected the API key.';
        }
        if (in_array($status, [403, 429], true) && is_string($payload['error'] ?? null) && $payload['error'] !== '') {
            return $payload['error'];
        }
        if ($status === 404) {
            return 'Something answered at that address, but it is not the slicing service. Check the address.';
        }
        return sprintf('The slicing service answered with an error (status %d). Check that it is running properly, then try again.', $status);
    }

    /**
     * @param array<string, string>|null         $fields Form fields; a GET is sent when null.
     * @param array{string, string, string}|null $file   A file to send with them: the field's name, the name to call the file, and where it is.
     * @return array{int, array<string, mixed>}
     */
    private function request(string $path, int $timeoutSeconds, ?array $fields = null, ?array $file = null): array
    {
        if ($this->baseUrl === '') {
            throw new SlicerUnavailable('No slicing service address is configured.');
        }

        $request = ['method' => 'GET', 'timeout' => $timeoutSeconds, 'headers' => ['Authorization' => 'Bearer ' . $this->apiKey]];
        if ($fields !== null) {
            $boundary = 'tdpq' . wp_generate_password(24, false);
            $request['method'] = 'POST';
            $request['headers']['Content-Type'] = 'multipart/form-data; boundary=' . $boundary;
            $request['body'] = self::multipart($boundary, $fields, $file);
        }
        $response = wp_remote_request($this->baseUrl . $path, $request);

        if (is_wp_error($response)) {
            // What went wrong underneath, such as "cURL error 6", means nothing to a shop owner, so it is said in their terms.
            throw new SlicerUnavailable('The slicing service could not be reached at its address. Check the address, and that the service is running and can be reached from this site.');
        }
        $payload = json_decode(wp_remote_retrieve_body($response), true);
        return [(int) wp_remote_retrieve_response_code($response), is_array($payload) ? $payload : []];
    }

    /**
     * A form with a file in it, as it is sent over HTTP.
     *
     * @param array<string, string>              $fields
     * @param array{string, string, string}|null $file
     */
    private static function multipart(string $boundary, array $fields, ?array $file): string
    {
        $body = '';
        foreach ($fields as $name => $value) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        if ($file !== null) {
            [$name, $fileName, $filePath] = $file;
            // The whole model is held in memory while it is sent, so the request is given as much as WordPress allows an admin screen.
            wp_raise_memory_limit('admin');
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"; filename=\"$fileName\"\r\nContent-Type: application/octet-stream\r\n\r\n"
                . file_get_contents($filePath) . "\r\n";
        }
        return $body . "--$boundary--\r\n";
    }
}
