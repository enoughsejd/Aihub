<?php
/**
 * WordPress REST bridge between ImageBuilder and a self-hosted ComfyUI server.
 *
 * Register this controller from the main plugin bootstrap after loading the
 * ImageBuilder classes. Configuration is read from wp-config.php constants.
 *
 * @package MyAIHub
 */
declare(strict_types=1);

namespace MyAIHub\ImageBuilder;

final class ComfyUiRestController
{
    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route('my-ai-hub/v1', '/comfyui/generate', [
            'methods' => 'POST',
            'callback' => [$this, 'generate'],
            'permission_callback' => static fn (): bool => current_user_can('upload_files'),
            'args' => [
                'prompt' => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field'],
            ],
        ]);
        register_rest_route('my-ai-hub/v1', '/comfyui/status/(?P<prompt_id>[a-fA-F0-9-]{8,64})', [
            'methods' => 'GET',
            'callback' => [$this, 'status'],
            'permission_callback' => static fn (): bool => current_user_can('upload_files'),
        ]);
    }

    public function generate(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $prompt = trim((string) $request->get_param('prompt'));
        if ($prompt === '' || strlen($prompt) > 8000) {
            return new \WP_Error('my_ai_hub_invalid_prompt', 'Prompten måste innehålla 1–8000 tecken.', ['status' => 400]);
        }
        $workflow = $this->workflow();
        if (is_wp_error($workflow)) {
            return $workflow;
        }
        try {
            $workflow = ComfyUiWorkflow::withPrompt(
                $workflow,
                (string) $this->constant('MY_AI_HUB_COMFYUI_PROMPT_NODE', ''),
                (string) $this->constant('MY_AI_HUB_COMFYUI_PROMPT_INPUT', 'text'),
                $prompt
            );
        } catch (\InvalidArgumentException $exception) {
            return new \WP_Error('my_ai_hub_comfyui_workflow_error', $exception->getMessage(), ['status' => 500]);
        }
        $result = $this->client()->queue($workflow);
        if (is_wp_error($result)) {
            return $result;
        }
        return new \WP_REST_Response([
            'status' => 'queued',
            'prompt_id' => $result['prompt_id'],
            'status_url' => rest_url('my-ai-hub/v1/comfyui/status/' . rawurlencode($result['prompt_id'])),
        ], 202);
    }

    public function status(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $promptId = (string) $request['prompt_id'];
        $history = $this->client()->history($promptId);
        if (is_wp_error($history)) {
            return $history;
        }
        if (!isset($history[$promptId]) || !is_array($history[$promptId])) {
            return new \WP_REST_Response(['status' => 'processing', 'prompt_id' => $promptId], 202);
        }
        $images = ComfyUiWorkflow::imagesFromHistory($history[$promptId]);
        if ($images === []) {
            return new \WP_Error('my_ai_hub_comfyui_no_output', 'ComfyUI slutförde jobbet utan att returnera någon bild.', ['status' => 502]);
        }
        $binary = $this->client()->downloadImage($images[0]);
        if (is_wp_error($binary)) {
            return $binary;
        }
        $attachmentId = $this->saveImage((string) $binary, $images[0]['filename']);
        if (is_wp_error($attachmentId)) {
            return $attachmentId;
        }
        return new \WP_REST_Response([
            'status' => 'completed',
            'prompt_id' => $promptId,
            'attachment_id' => $attachmentId,
            'image_url' => wp_get_attachment_url($attachmentId),
        ], 200);
    }

    private function client(): ComfyUiClient
    {
        return new ComfyUiClient(
            (string) $this->constant('MY_AI_HUB_COMFYUI_URL', ''),
            (string) $this->constant('MY_AI_HUB_COMFYUI_TOKEN', ''),
            30
        );
    }

    /** @return array<string, mixed>|\WP_Error */
    private function workflow(): mixed
    {
        $json = (string) $this->constant('MY_AI_HUB_COMFYUI_WORKFLOW_JSON', '');
        $workflow = json_decode($json, true);
        if (!is_array($workflow) || $workflow === []) {
            return new \WP_Error('my_ai_hub_comfyui_not_configured', 'ComfyUI workflow är inte konfigurerat.', ['status' => 503]);
        }
        return $workflow;
    }

    private function constant(string $name, mixed $default): mixed
    {
        return defined($name) ? constant($name) : $default;
    }

    /** @param array{filename:string,subfolder:string,type:string} $descriptor */
    private function saveImage(string $binary, string $sourceName): int|\WP_Error
    {
        if ($binary === '' || strlen($binary) > 25 * 1024 * 1024) {
            return new \WP_Error('my_ai_hub_comfyui_image_size', 'Bildfilen är tom eller större än 25 MB.', ['status' => 502]);
        }
        $info = function_exists('getimagesizefromstring') ? @getimagesizefromstring($binary) : false;
        $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        $mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';
        if (!isset($allowed[$mime])) {
            return new \WP_Error('my_ai_hub_comfyui_image_type', 'Bildmotorn returnerade inte en giltig PNG-, JPEG- eller WebP-bild.', ['status' => 502]);
        }
        if (!function_exists('media_handle_sideload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }
        $tmp = wp_tempnam('my-ai-hub-comfyui');
        if (!$tmp || file_put_contents($tmp, $binary) === false) {
            if (is_string($tmp) && file_exists($tmp)) {
                @unlink($tmp);
            }
            return new \WP_Error('my_ai_hub_comfyui_temp_file', 'Kunde inte skapa en temporär bildfil.', ['status' => 500]);
        }
        $base = sanitize_file_name(pathinfo($sourceName, PATHINFO_FILENAME));
        $file = ['name' => ($base !== '' ? $base : 'my-ai-hub-image') . '.' . $allowed[$mime], 'tmp_name' => $tmp];
        $attachmentId = media_handle_sideload($file, 0, 'Generated by My AI Hub ImageBuilder');
        if (is_wp_error($attachmentId)) {
            @unlink($tmp);
            return $attachmentId;
        }
        return (int) $attachmentId;
    }
}
