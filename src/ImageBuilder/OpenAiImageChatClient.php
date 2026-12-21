<?php
/**
 * OpenAI Responses API client for conversational image generation.
 *
 * @package MyAIHub
 */
declare(strict_types=1);

namespace MyAIHub\ImageBuilder;

final class OpenAiImageChatClient
{
    private string $apiKey;
    private string $responseModel;
    private string $imageModel;

    public function __construct(string $apiKey, string $responseModel = 'gpt-6.3-astra', string $imageModel = 'gpt-image-2.5-sunburst')
    {
        $this->apiKey = trim($apiKey);
        $this->responseModel = trim($responseModel);
        $this->imageModel = trim($imageModel);
        if ($this->apiKey === '') {
            throw new \InvalidArgumentException('OpenAI API key is missing.');
        }
        if (!preg_match('/^[a-zA-Z0-9._-]{2,100}$/', $this->responseModel)
            || !preg_match('/^[a-zA-Z0-9._-]{2,100}$/', $this->imageModel)) {
            throw new \InvalidArgumentException('Invalid OpenAI model identifier.');
        }
    }

    /** @return array<string, mixed>|\WP_Error */
    public function generate(string $prompt, ?string $previousResponseId = null): array|\WP_Error
    {
        $payload = [
            'model' => $this->responseModel,
            'input' => $prompt,
            'tools' => [[
                'type' => 'image_generation',
                'model' => $this->imageModel,
                'action' => 'auto',
            ]],
            'tool_choice' => ['type' => 'image_generation'],
        ];
        if ($previousResponseId !== null && $previousResponseId !== '') {
            if (!preg_match('/^resp_[a-zA-Z0-9_-]{8,200}$/', $previousResponseId)) {
                return new \WP_Error('my_ai_hub_openai_bad_previous_id', 'Ogiltigt konversations-ID.', ['status' => 400]);
            }
            $payload['previous_response_id'] = $previousResponseId;
        }

        $response = wp_remote_post('https://api.openai.com/v1/responses', [
            'timeout' => 180,
            'redirection' => 0,
            'sslverify' => true,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
        ]);
        if (is_wp_error($response)) {
            return new \WP_Error('my_ai_hub_openai_connection', 'Kunde inte nå OpenAI: ' . $response->get_error_message(), ['status' => 502]);
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300 || !is_array($body)) {
            $message = is_array($body) && is_string($body['error']['message'] ?? null)
                ? $body['error']['message']
                : 'OpenAI returnerade HTTP ' . $status . '.';
            return new \WP_Error('my_ai_hub_openai_api_error', $message, ['status' => $status >= 400 && $status < 600 ? $status : 502]);
        }

        $image = '';
        $text = '';
        foreach (($body['output'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (($item['type'] ?? '') === 'image_generation_call' && is_string($item['result'] ?? null)) {
                $image = $item['result'];
            }
            foreach (($item['content'] ?? []) as $part) {
                if (is_array($part) && ($part['type'] ?? '') === 'output_text' && is_string($part['text'] ?? null)) {
                    $text .= $part['text'] . "\n";
                }
            }
        }
        $binary = $image !== '' ? base64_decode($image, true) : false;
        if (!is_string($binary) || $binary === '' || strlen($binary) > 25 * 1024 * 1024
            || (substr($binary, 0, 8) !== "\x89PNG\r\n\x1a\n"
                && substr($binary, 0, 3) !== "\xff\xd8\xff"
                && !(substr($binary, 0, 4) === 'RIFF' && substr($binary, 8, 4) === 'WEBP'))) {
            return new \WP_Error('my_ai_hub_openai_no_image', 'OpenAI-svaret innehöll ingen giltig bild. Kontrollera modellåtkomst och API-inställningar.', ['status' => 502]);
        }

        return [
            'response_id' => sanitize_text_field((string) ($body['id'] ?? '')),
            'text' => trim($text),
            'image' => $binary,
            'model' => $this->imageModel,
        ];
    }
}
