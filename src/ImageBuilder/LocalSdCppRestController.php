<?php
/**
 * WordPress REST adapter for the local sd.cpp runner.
 *
 * @package MyAIHub
 */
declare(strict_types=1);

namespace MyAIHub\ImageBuilder;

final class LocalSdCppRestController
{
    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        $permission = static fn (): bool => current_user_can('upload_files');
        register_rest_route('my-ai-hub/v1', '/local-sd/models', [
            'methods' => 'GET',
            'callback' => [$this, 'models'],
            'permission_callback' => $permission,
        ]);
        register_rest_route('my-ai-hub/v1', '/local-sd/jobs', [
            'methods' => 'POST',
            'callback' => [$this, 'createJob'],
            'permission_callback' => $permission,
        ]);
        register_rest_route('my-ai-hub/v1', '/local-sd/jobs/(?P<job_id>[a-fA-F0-9-]{36})', [
            'methods' => 'GET',
            'callback' => [$this, 'job'],
            'permission_callback' => $permission,
        ]);
    }

    public function models(): mixed
    {
        $client = $this->client();
        return is_wp_error($client) ? $client : $client->models();
    }

    public function createJob(\WP_REST_Request $request): mixed
    {
        $prompt = trim((string) $request->get_param('prompt'));
        if ($prompt === '' || strlen($prompt) > 8000) {
            return new \WP_Error('my_ai_hub_sd_cpp_prompt', 'Prompten måste innehålla 1–8000 tecken.', ['status' => 400]);
        }
        $payload = [
            'model' => sanitize_key((string) $request->get_param('model')),
            'prompt' => $prompt,
            'negative_prompt' => sanitize_textarea_field((string) $request->get_param('negative_prompt')),
            'width' => absint($request->get_param('width') ?: 1024),
            'height' => absint($request->get_param('height') ?: 1024),
            'seed' => (int) ($request->get_param('seed') ?? -1),
        ];
        if ($request->get_param('steps') !== null) {
            $payload['steps'] = absint($request->get_param('steps'));
        }
        if ($request->get_param('cfg_scale') !== null) {
            $payload['cfg_scale'] = (float) $request->get_param('cfg_scale');
        }
        $client = $this->client();
        if (is_wp_error($client)) {
            return $client;
        }
        $result = $client->createJob($payload);
        if (is_wp_error($result)) {
            return $result;
        }
        if (!is_string($result['id'] ?? null) || !LocalSdCppClient::validJobId($result['id'])) {
            return new \WP_Error('my_ai_hub_sd_cpp_bad_job', 'Local runner returned an invalid job ID.', ['status' => 502]);
        }
        return new \WP_REST_Response([
            'id' => $result['id'],
            'status' => $result['status'] ?? 'queued',
            'status_url' => rest_url('my-ai-hub/v1/local-sd/jobs/' . $result['id']),
        ], 202);
    }

    public function job(\WP_REST_Request $request): mixed
    {
        $jobId = (string) $request['job_id'];
        $client = $this->client();
        if (is_wp_error($client)) {
            return $client;
        }
        $result = $client->job($jobId);
        if (is_wp_error($result)) {
            return $result;
        }
        if (($result['status'] ?? '') !== 'completed') {
            return $result;
        }

        $cached = get_transient('my_ai_hub_sd_cpp_' . $jobId);
        if (is_array($cached) && !empty($cached['attachment_id'])) {
            return array_merge($result, [
                'attachment_id' => (int) $cached['attachment_id'],
                'image_url' => (string) $cached['image_url'],
            ]);
        }

        $binary = $client->image($jobId);
        if (is_wp_error($binary)) {
            return $binary;
        }
        if (!is_string($binary) || $binary === '' || strlen($binary) > 25 * 1024 * 1024
            || substr($binary, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return new \WP_Error('my_ai_hub_sd_cpp_invalid_image', 'Local runner did not return a valid PNG image.', ['status' => 502]);
        }
        $attachmentId = $this->savePng($binary);
        if (is_wp_error($attachmentId)) {
            return $attachmentId;
        }
        $imageUrl = (string) wp_get_attachment_url($attachmentId);
        set_transient('my_ai_hub_sd_cpp_' . $jobId, [
            'attachment_id' => $attachmentId,
            'image_url' => $imageUrl,
        ], DAY_IN_SECONDS);
        return array_merge($result, ['attachment_id' => $attachmentId, 'image_url' => $imageUrl]);
    }

    private function client(): LocalSdCppClient|\WP_Error
    {
        $url = (string) (defined('MY_AI_HUB_LOCAL_SD_CPP_URL') ? MY_AI_HUB_LOCAL_SD_CPP_URL : '');
        if ($url === '') {
            return new \WP_Error('my_ai_hub_sd_cpp_not_configured', 'Local sd.cpp runner är inte konfigurerad.', ['status' => 503]);
        }
        try {
            return new LocalSdCppClient(
                $url,
                (string) (defined('MY_AI_HUB_LOCAL_SD_CPP_TOKEN') ? MY_AI_HUB_LOCAL_SD_CPP_TOKEN : ''),
                30
            );
        } catch (\InvalidArgumentException $exception) {
            return new \WP_Error('my_ai_hub_sd_cpp_bad_config', $exception->getMessage(), ['status' => 503]);
        }
    }

    private function savePng(string $binary): int|\WP_Error
    {
        if (!function_exists('media_handle_sideload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }
        $tmp = wp_tempnam('my-ai-hub-local-image');
        if (!$tmp || file_put_contents($tmp, $binary) === false) {
            if (is_string($tmp) && file_exists($tmp)) {
                @unlink($tmp);
            }
            return new \WP_Error('my_ai_hub_sd_cpp_temp_file', 'Kunde inte skapa en temporär bildfil.', ['status' => 500]);
        }
        $attachmentId = media_handle_sideload([
            'name' => 'my-ai-hub-' . gmdate('Ymd-His') . '.png',
            'tmp_name' => $tmp,
        ], 0, 'Generated locally by My AI Hub');
        if (is_wp_error($attachmentId)) {
            @unlink($tmp);
            return $attachmentId;
        }
        return (int) $attachmentId;
    }
}
