<?php
/**
 * HTTP client for the self-hosted stable-diffusion.cpp runner.
 *
 * @package MyAIHub
 */
declare(strict_types=1);

namespace MyAIHub\ImageBuilder;

final class LocalSdCppClient
{
    private string $baseUrl;
    private string $token;
    private int $timeout;

    public function __construct(string $baseUrl, string $token = '', int $timeout = 30)
    {
        $baseUrl = rtrim(trim($baseUrl), '/');
        if (!filter_var($baseUrl, FILTER_VALIDATE_URL) || !in_array((string) parse_url($baseUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new \InvalidArgumentException('Local sd.cpp runner URL must be a valid HTTP or HTTPS URL.');
        }
        if (parse_url($baseUrl, PHP_URL_USER) !== null || parse_url($baseUrl, PHP_URL_PASS) !== null) {
            throw new \InvalidArgumentException('Do not embed credentials in the runner URL.');
        }
        $this->baseUrl = $baseUrl;
        $this->token = $token;
        $this->timeout = max(5, min(60, $timeout));
    }

    public function models(): mixed
    {
        return $this->request('GET', '/v1/models');
    }

    /** @param array<string, mixed> $payload */
    public function createJob(array $payload): mixed
    {
        return $this->request('POST', '/v1/jobs', $payload);
    }

    public function job(string $jobId): mixed
    {
        if (!self::validJobId($jobId)) {
            return new \WP_Error('my_ai_hub_sd_cpp_invalid_job', 'Invalid local image job ID.');
        }
        return $this->request('GET', '/v1/jobs/' . rawurlencode($jobId));
    }

    public function image(string $jobId): mixed
    {
        if (!self::validJobId($jobId)) {
            return new \WP_Error('my_ai_hub_sd_cpp_invalid_job', 'Invalid local image job ID.');
        }
        return $this->request('GET', '/v1/jobs/' . rawurlencode($jobId) . '/image', null, false);
    }

    public static function validJobId(string $jobId): bool
    {
        return (bool) preg_match('/^[a-f0-9-]{36}$/i', $jobId);
    }

    private function request(string $method, string $path, ?array $payload = null, bool $json = true): mixed
    {
        $headers = ['Accept' => $json ? 'application/json' : 'image/png'];
        if ($this->token !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        }
        $args = [
            'method' => $method,
            'timeout' => $this->timeout,
            'redirection' => 0,
            'sslverify' => true,
            'headers' => $headers,
        ];
        if ($payload !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($payload);
        }
        $response = wp_remote_request($this->baseUrl . $path, $args);
        if (is_wp_error($response)) {
            return $response;
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        if ($status < 200 || $status >= 300) {
            $details = json_decode((string) $body, true);
            $message = is_array($details) && is_string($details['error'] ?? null)
                ? $details['error']
                : 'Local image runner returned HTTP ' . $status . '.';
            return new \WP_Error('my_ai_hub_sd_cpp_http_error', $message, ['status' => $status]);
        }
        if (!$json) {
            return $body;
        }
        $decoded = json_decode((string) $body, true);
        return is_array($decoded)
            ? $decoded
            : new \WP_Error('my_ai_hub_sd_cpp_invalid_response', 'Local image runner returned invalid JSON.');
    }
}
