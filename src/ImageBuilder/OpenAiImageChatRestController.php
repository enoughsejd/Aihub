<?php
/**
 * REST routes for the OpenAI ImageBuilder chat.
 *
 * @package MyAIHub
 */
declare(strict_types=1);

namespace MyAIHub\ImageBuilder;

final class OpenAiImageChatRestController
{
    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route('my-ai-hub/v1', '/image-chat', [
            'methods' => 'POST',
            'callback' => [$this, 'generate'],
            'permission_callback' => static fn (): bool => current_user_can('manage_options'),
        ]);
    }

    public function generate(\WP_REST_Request $request): mixed
    {
        $prompt = trim((string) $request->get_param('prompt'));
        if ($prompt === '' || strlen($prompt) > 6000) {
            return new \WP_Error('my_ai_hub_image_chat_prompt', 'Skriv en instruktion på 1–6000 tecken.', ['status' => 400]);
        }

        $apiKey = defined('MY_AI_HUB_OPENAI_API_KEY')
            ? (string) MY_AI_HUB_OPENAI_API_KEY
            : (string) get_option('my_ai_hub_openai_api_key', '');
        if ($apiKey === '') {
            return new \WP_Error('my_ai_hub_openai_not_configured', 'OpenAI API-nyckel saknas. Lägg till den under Inställningar → My AI Hub Image Chat.', ['status' => 503]);
        }
        $responseModel = defined('MY_AI_HUB_OPENAI_RESPONSES_MODEL')
            ? (string) MY_AI_HUB_OPENAI_RESPONSES_MODEL
            : (string) get_option('my_ai_hub_openai_response_model', 'gpt-6.3-astra');
        $imageModel = defined('MY_AI_HUB_OPENAI_IMAGE_MODEL')
            ? (string) MY_AI_HUB_OPENAI_IMAGE_MODEL
            : (string) get_option('my_ai_hub_openai_image_model', 'gpt-image-2.5-sunburst');

        try {
            $client = new OpenAiImageChatClient($apiKey, $responseModel, $imageModel);
        } catch (\InvalidArgumentException $exception) {
            return new \WP_Error('my_ai_hub_openai_config', $exception->getMessage(), ['status' => 503]);
        }

        $previousId = sanitize_text_field((string) $request->get_param('previous_response_id'));
        $result = $client->generate($prompt, $previousId !== '' ? $previousId : null);
        if (is_wp_error($result)) {
            return $result;
        }

        $attachmentId = $this->saveImage($result['image'], $prompt);
        if (is_wp_error($attachmentId)) {
            return $attachmentId;
        }
        return new \WP_REST_Response([
            'response_id' => $result['response_id'],
            'text' => $result['text'],
            'model' => $result['model'],
            'attachment_id' => $attachmentId,
            'image_url' => (string) wp_get_attachment_url($attachmentId),
        ], 200);
    }

    private function saveImage(string $binary, string $prompt): int|\WP_Error
    {
        if (!function_exists('media_handle_sideload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }
        $mime = function_exists('getimagesizefromstring') ? @getimagesizefromstring($binary) : false;
        if (!is_array($mime) || !in_array($mime['mime'] ?? '', ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return new \WP_Error('my_ai_hub_openai_invalid_image', 'OpenAI returnerade ett bildformat som inte stöds.', ['status' => 502]);
        }
        $extension = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime['mime']];
        $tmp = wp_tempnam('my-ai-hub-openai-image');
        if (!$tmp || file_put_contents($tmp, $binary) === false) {
            if (is_string($tmp) && file_exists($tmp)) {
                @unlink($tmp);
            }
            return new \WP_Error('my_ai_hub_openai_temp_file', 'Kunde inte skapa temporär bildfil.', ['status' => 500]);
        }
        $attachmentId = media_handle_sideload([
            'name' => 'my-ai-hub-ai-' . gmdate('Ymd-His') . '.' . $extension,
            'tmp_name' => $tmp,
            'type' => $mime['mime'],
        ], 0, wp_trim_words(sanitize_text_field($prompt), 18, ''));
        if (is_wp_error($attachmentId)) {
            @unlink($tmp);
            return $attachmentId;
        }
        return (int) $attachmentId;
    }
}
