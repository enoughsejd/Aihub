<?php
/**
 * Admin UI for conversational OpenAI image generation.
 *
 * @package MyAIHub
 */
declare(strict_types=1);

namespace MyAIHub\ImageBuilder;

final class OpenAiImageChatAdminPage
{
    private string $pageHook = '';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function registerSettings(): void
    {
        register_setting('my_ai_hub_image_chat', 'my_ai_hub_openai_api_key', [
            'type' => 'string',
            'sanitize_callback' => static function ($value): string {
                $value = trim(sanitize_text_field((string) $value));
                return $value !== '' ? $value : (string) get_option('my_ai_hub_openai_api_key', '');
            },
            'default' => '',
        ]);
        register_setting('my_ai_hub_image_chat', 'my_ai_hub_openai_response_model', [
            'type' => 'string',
            'sanitize_callback' => static fn ($value): string => preg_match('/^[a-zA-Z0-9._-]{2,100}$/', (string) $value) ? (string) $value : 'gpt-6.3-astra',
            'default' => 'gpt-6.3-astra',
        ]);
        register_setting('my_ai_hub_image_chat', 'my_ai_hub_openai_image_model', [
            'type' => 'string',
            'sanitize_callback' => static fn ($value): string => preg_match('/^[a-zA-Z0-9._-]{2,100}$/', (string) $value) ? (string) $value : 'gpt-image-2.6-sunburst',
            'default' => 'gpt-image-2.6-sunburst',
        ]);
    }

    public function addPage(): void
    {
        $this->pageHook = (string) add_management_page(
            'My AI Hub – Image Chat',
            'My AI Hub – Image Chat',
            'manage_options',
            'my-ai-hub-image-chat',
            [$this, 'render']
        );
    }

    public function enqueueAssets(string $hook): void
    {
        if ($this->pageHook === '' || $hook !== $this->pageHook) {
            return;
        }
        wp_enqueue_script(
            'my-ai-hub-image-chat',
            plugins_url('../../assets/js/openai-image-chat.js', __FILE__),
            [],
            '0.1.0',
            true
        );
        wp_localize_script('my-ai-hub-image-chat', 'MyAIHubImageChat', [
            'root' => esc_url_raw(rest_url()),
            'nonce' => wp_create_nonce('wp_rest'),
            'endpoint' => 'my-ai-hub/v1/image-chat',
        ]);
        wp_enqueue_style('my-ai-hub-image-chat', plugins_url('../../assets/css/openai-image-chat.css', __FILE__), [], '0.1.0');
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Du saknar behörighet att använda bildchatten.', 'my-ai-hub'));
        }
        $configuredByConstant = defined('MY_AI_HUB_OPENAI_API_KEY') && MY_AI_HUB_OPENAI_API_KEY !== '';
        ?>
        <div class="wrap my-ai-hub-image-chat-wrap">
            <h1>My AI Hub – Image Chat</h1>
            <p>Skapa och redigera bilder genom att fortsätta skriva i samma konversation. Resultaten sparas i WordPress mediabibliotek.</p>
            <details class="my-ai-hub-image-chat-settings" <?php echo $configuredByConstant ? '' : 'open'; ?>>
                <summary><strong>OpenAI-inställningar</strong></summary>
                <form method="post" action="options.php">
                    <?php settings_fields('my_ai_hub_image_chat'); ?>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="my_ai_hub_openai_api_key">OpenAI API-nyckel</label></th>
                            <td>
                                <input type="password" id="my_ai_hub_openai_api_key" name="my_ai_hub_openai_api_key" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr($configuredByConstant ? 'Nyckel hanteras i wp-config.php' : 'sk-…'); ?>">
                                <p class="description"><?php echo $configuredByConstant ? 'En API-nyckel i wp-config.php används och har företräde.' : 'Nyckeln sparas som en skyddad WordPress-inställning och skickas aldrig till webbläsaren.'; ?></p>
                                <?php if (!$configuredByConstant && get_option('my_ai_hub_openai_api_key', '') !== '') : ?>
                                    <p class="description">En nyckel finns sparad. Lämna fältet tomt för att behålla den.</p>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr><th scope="row"><label for="my_ai_hub_openai_response_model">Responses-modell</label></th><td><input class="regular-text" id="my_ai_hub_openai_response_model" name="my_ai_hub_openai_response_model" value="<?php echo esc_attr((string) get_option('my_ai_hub_openai_response_model', 'gpt-6.3-astra')); ?>"></td></tr>
                        <tr><th scope="row"><label for="my_ai_hub_openai_image_model">Bildmodell</label></th><td><input class="regular-text" id="my_ai_hub_openai_image_model" name="my_ai_hub_openai_image_model" value="<?php echo esc_attr((string) get_option('my_ai_hub_openai_image_model', 'gpt-image-2.6-sunburst')); ?>"></td></tr>
                    </table>
                    <?php submit_button('Spara inställningar'); ?>
                </form>
            </details>
            <section id="my-ai-hub-image-chat" class="my-ai-hub-image-chat" aria-label="Image generation chat">
                <div id="my-ai-hub-image-chat-messages" class="my-ai-hub-image-chat-messages" aria-live="polite">
                    <div class="my-ai-hub-chat-welcome"><strong>Vad vill du skapa?</strong><p>Beskriv en bild. Fortsätt sedan med instruktioner som ”gör bakgrunden ljusare” eller ”lägg till en detalj”.</p></div>
                </div>
                <form id="my-ai-hub-image-chat-form" class="my-ai-hub-image-chat-form">
                    <label class="screen-reader-text" for="my-ai-hub-image-chat-prompt">Skriv vad du vill skapa eller ändra</label>
                    <textarea id="my-ai-hub-image-chat-prompt" rows="3" maxlength="6000" placeholder="Beskriv bilden eller ändringen…" required></textarea>
                    <div class="my-ai-hub-image-chat-actions"><span id="my-ai-hub-image-chat-status" role="status" aria-live="polite">Redo</span><button class="button button-primary" type="submit" id="my-ai-hub-image-chat-send">Generera bild</button><button class="button" type="button" id="my-ai-hub-image-chat-new">Ny konversation</button></div>
                </form>
            </section>
        </div>
        <?php
    }
}
