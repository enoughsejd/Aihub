<?php
/**
 * ComfyUI HTTP client for a self-hosted image-generation server.
 *
 * @package MyAIHub
 */
declare(strict_types=1);

namespace MyAIHub\ImageBuilder;

final class ComfyUiClient
{
    private string $baseUrl;
    private string $apiToken;
    private int $timeout;

    public function __construct(string $baseUrl, string $apiToken = '', int $timeout = 30)
    {
        $baseUrl = rtrim(trim($baseUrl), '/');
        if (!filter_var($baseUrl, FILTER_VALIDATE_URL) || !in_array((string) parse_url($baseUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new \InvalidArgumentException('ComfyUI URL must be a valid HTTP or HTTPS URL.');
        }
        if (parse_url($baseUrl, PHP_URL_USER) !== null || parse_url($baseUrl, PHP_URL_PASS) !== null) {
            throw new \InvalidArgumentException('Credentials must not be embedded in the ComfyUI URL.');
        }
        $this->baseUrl = $baseUrl;
        $this->apiToken = $apiToken;
        $this->timeout = max(5, min(120, $timeout));
    }

    /** @param array<string, mixed> $workflow */
    public function queue(array $workflow): mixed
    {
        $response = $this->request('POST', '/prompt', ['prompt' => $workflow], true);
        if (is_wp_error($response)) {
            return $response;
        }
        $data = json_decode((string) $response, true);
        if (!is_array($data) || empty($data['prompt_id']) || !is_string($data['prompt_id'])) {
            return new \WP_Error('my_ai_hub_comfyui_invalid_response', 'ComfyUI did not return a prompt ID.');
        }
        return $data;
    }

    /** @return array<string, mixed>|\WP_Error */
    public function history(string $promptId): mixed
    {
        if (!preg_match('/^[a-f0-9-]{8,64}$/i', $promptId)) {
            return new \WP_Error('my_ai_hub_comfyui_invalid_id', 'Invalid ComfyUI prompt ID.');
        }
        $response = $this->request('GET', '/history/' . rawurlencode($promptId));
        if (is_wp_error($response)) {
            return $response;
        }
        $data = json_decode((string) $response, true);
        if (!is_array($data)) {
            return new \WP_Error('my_ai_hub_comfyui_invalid_history', 'ComfyUI returned invalid history data.');
        }
        return $data;
    }

    /** @param array{filename:string,subfolder?:string,type?:string} $image */
    public function downloadImage(array $image): mixed
    {
        $filename = $image['filename'] ?? '';
        if (!is_string($filename) || $filename === '' || str_contains($filename, '/') || str_contains($filename, '\\')) {
            return new \WP_Error('my_ai_hub_comfyui_invalid_image', 'Invalid image filename from ComfyUI.');
        }
        $query = [
            'filename' => $filename,
            'subfolder' => is_string($image['subfolder'] ?? null) ? $image['subfolder'] : '',
            'type' => is_string($image['type'] ?? null) ? $image['type'] : 'output',
        ];
        return $this->request('GET', '/view?' . http_build_query($query));
    }

    private function request(string $method, string $path, ?array $body = null, bool $json = false): mixed
    {
        if (!function_exists('wp_remote_request')) {
            return new \WP_Error('my_ai_hub_wordpress_http_missing', 'WordPress HTTP API is unavailable.');
        }
        $headers = ['Accept' => $json ? 'application/json' : '*/*'];
        if ($this->apiToken !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->apiToken;
        }
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        $args = [
            'method' => $method,
            'timeout' => $this->timeout,
            'redirection' => 0,
            'sslverify' => true,
            'headers' => $headers,
        ];
        if ($body !== null) {
            $args['body'] = wp_json_encode($body);
        }
        $response = wp_remote_request($this->baseUrl . $path, $args);
        if (is_wp_error($response)) {
            return $response;
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        $content = wp_remote_retrieve_body($response);
        if ($status < 200 || $status >= 300) {
            return new \WP_Error('my_ai_hub_comfyui_http_error', 'ComfyUI request failed with HTTP ' . $status . '.', ['status' => $status]);
        }
        return $content;
    }
}
