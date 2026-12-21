# My AI Hub – ImageBuilder

A WordPress plugin package for conversational image generation and optional
self-hosted image-generation integrations.

## Install

1. Download the repository as a ZIP (or use the ZIP artifact produced by the
   GitHub Actions workflow once packaging is enabled).
2. In WordPress, open **Plugins → Add New Plugin → Upload Plugin**.
3. Upload the ZIP and activate **My AI Hub – ImageBuilder**.
4. Open **Tools → My AI Hub – Image Chat** and configure your OpenAI API key.

The plugin bootstrap is `my-ai-hub.php`. It loads the ImageBuilder classes and
registers the OpenAI chat, optional ComfyUI REST bridge, and optional local
sd.cpp integration. No Composer autoloader is required.

## OpenAI conversational image generation

The admin chat uses the OpenAI Responses API with its image-generation tool.
Follow-up prompts reuse the previous response ID to iterate on an image.
Generated images are validated and saved to the WordPress Media Library.

Configure the API key in `wp-config.php` (recommended):

```php
define('MY_AI_HUB_OPENAI_API_KEY', 'your-secret-api-key');
```

You can also configure the key and model IDs under **Tools → My AI Hub – Image
Chat → OpenAI settings**. The key stays server-side and is never sent to the
browser. OpenAI API usage is billed separately.

See [Image Chat documentation](docs/IMAGE-CHAT.md).

## Optional self-hosted providers

- [ComfyUI integration](docs/COMFYUI-LOCAL-GENERATION.md)
- [Local sd.cpp runner](runner/README.md)

These integrations are optional and remain inactive until their server settings
are configured. They are not required for OpenAI image generation.

## Local SVG builder

`src/ImageBuilder/LocalSvgBuilder.php` can produce standalone SVG artwork
without network requests or API keys. It is a simple illustration builder, not
a photorealistic image generator.

## Tests

GitHub Actions runs PHP syntax checks, JavaScript syntax checks, the local
runner's Node tests, and standalone PHP tests on pushes and pull requests.
