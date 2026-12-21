<?php
/**
 * Minimal WordPress admin screen for local sd.cpp image generation.
 *
 * @package MyAIHub
 */
declare(strict_types=1);

namespace MyAIHub\ImageBuilder;

final class LocalSdCppAdminPage
{
    private string $pageHook = '';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addPage']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function addPage(): void
    {
        $this->pageHook = (string) add_management_page(
            'My AI Hub ImageBuilder',
            'My AI Hub ImageBuilder',
            'upload_files',
            'my-ai-hub-local-image-builder',
            [$this, 'render']
        );
    }

    public function enqueueAssets(string $hook): void
    {
        if ($this->pageHook === '' || $hook !== $this->pageHook) {
            return;
        }
        wp_enqueue_script(
            'my-ai-hub-local-image-builder',
            plugins_url('../../assets/js/local-image-builder.js', __FILE__),
            [],
            '0.1.0',
            true
        );
        wp_localize_script('my-ai-hub-local-image-builder', 'MyAIHubLocalImageBuilder', [
            'root' => esc_url_raw(rest_url()),
            'nonce' => wp_create_nonce('wp_rest'),
            'namespace' => 'my-ai-hub/v1/local-sd',
            'strings' => [
                'loading' => 'Laddar lokala modeller…',
                'noModels' => 'Inga installerade modeller hittades på bildservern.',
                'generating' => 'Skapar bilden lokalt…',
                'failed' => 'Bildgenereringen misslyckades.',
                'ready' => 'Bilden är klar och sparad i mediabiblioteket.',
            ],
        ]);
    }

    public function render(): void
    {
        if (!current_user_can('upload_files')) {
            wp_die(esc_html__('Du saknar behörighet att skapa bilder.', 'my-ai-hub'));
        }
        ?>
        <div class="wrap">
            <h1>My AI Hub – Local ImageBuilder</h1>
            <p>Generera bilder med en lokal stable-diffusion.cpp-motor på din egen GPU-dator.</p>
            <div id="my-ai-hub-local-image-builder" class="card" style="max-width:900px;padding:20px">
                <p><label for="my-ai-hub-local-model"><strong>Bildmodell</strong></label></p>
                <select id="my-ai-hub-local-model" class="regular-text" style="max-width:100%;width:420px">
                    <option value="">Laddar modeller…</option>
                </select>
                <p><label for="my-ai-hub-local-prompt"><strong>Prompt</strong></label></p>
                <textarea id="my-ai-hub-local-prompt" rows="5" maxlength="8000" style="width:100%" placeholder="Beskriv bilden du vill skapa…"></textarea>
                <p><label for="my-ai-hub-local-negative"><strong>Negativ prompt (valfri)</strong></label></p>
                <textarea id="my-ai-hub-local-negative" rows="2" maxlength="3000" style="width:100%" placeholder="Exempel: blurry, low quality"></textarea>
                <div style="display:flex;gap:16px;flex-wrap:wrap;margin:16px 0">
                    <label>Bredd<br><input id="my-ai-hub-local-width" type="number" min="256" max="1536" step="64" value="1024"></label>
                    <label>Höjd<br><input id="my-ai-hub-local-height" type="number" min="256" max="1536" step="64" value="1024"></label>
                    <label>Steg<br><input id="my-ai-hub-local-steps" type="number" min="1" max="100" value="25"></label>
                    <label>CFG<br><input id="my-ai-hub-local-cfg" type="number" min="0" max="30" step="0.5" value="7"></label>
                    <label>Seed (-1 = slumpad)<br><input id="my-ai-hub-local-seed" type="number" min="-1" max="2147483647" value="-1"></label>
                </div>
                <p><button type="button" class="button button-primary" id="my-ai-hub-local-generate" disabled>Generera bild</button></p>
                <p id="my-ai-hub-local-status" role="status" aria-live="polite">Kontrollerar lokal bildmotor…</p>
                <div id="my-ai-hub-local-result" hidden>
                    <img id="my-ai-hub-local-preview" alt="Genererad bild" style="display:block;max-width:100%;height:auto;margin:16px 0">
                    <p><a id="my-ai-hub-local-attachment" href="#" target="_blank" rel="noopener">Öppna bilden i mediabiblioteket</a></p>
                </div>
            </div>
        </div>
        <?php
    }
}
