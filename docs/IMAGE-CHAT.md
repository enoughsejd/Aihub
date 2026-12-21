# My AI Hub Image Chat (OpenAI)

The Image Chat module adds a conversational image-generation screen to WordPress
Tools. It uses the OpenAI Responses API with the built-in image-generation tool.
A follow-up prompt reuses the previous Responses API response ID so the model can
edit or iterate on the image in the same conversation. Generated images are
validated and imported into the WordPress Media Library.

## Requirements

- WordPress with REST API and Media Library enabled.
- PHP 8.0+.
- An OpenAI API key with access to the selected Responses and GPT Image models.
- Organization verification may be required by OpenAI.
- API usage is billed by OpenAI. Local generation remains a separate provider.

## Add the module to the main plugin

This repository currently does not contain the main plugin bootstrap file. Once
these files are copied into the complete My AI Hub plugin, load and register them
from its main plugin file:

```php
require_once __DIR__ . '/src/ImageBuilder/OpenAiImageChatClient.php';
require_once __DIR__ . '/src/ImageBuilder/OpenAiImageChatRestController.php';
require_once __DIR__ . '/src/ImageBuilder/OpenAiImageChatAdminPage.php';

(new \\MyAIHub\\ImageBuilder\\OpenAiImageChatRestController())->register();
(new \\MyAIHub\\ImageBuilder\\OpenAiImageChatAdminPage())->register();
```

The page appears under **Tools → My AI Hub – Image Chat**.

## Configure the API key

Preferred production configuration in `wp-config.php`:

```php
define('MY_AI_HUB_OPENAI_API_KEY', 'your-secret-api-key');
define('MY_AI_HUB_OPENAI_RESPONSES_MODEL', 'gpt-6.3-astra');
define('MY_AI_HUB_OPENAI_IMAGE_MODEL', 'gpt-image-2.5-sunburst');
```

Alternatively, enter the key in the page's OpenAI settings. The key is stored
server-side in WordPress options and is never localized to JavaScript.

The response model and image model are configurable because model availability
depends on the OpenAI project and account. Confirm supported model IDs in the
current OpenAI documentation before production use.

## REST API

Authenticated WordPress users with `upload_files` capability can call:

- `POST /wp-json/my-ai-hub/v1/image-chat`

JSON body:

```json
{
  "prompt": "Create a cinematic photograph of a small cabin in a snowy forest",
  "previous_response_id": null
}
```

For follow-up edits, send the `response_id` returned by the previous turn as
`previous_response_id`. The endpoint saves the returned image to the Media
Library and responds with `image_url` and `attachment_id`.

## Security and limitations

- API keys stay on the WordPress server.
- The REST endpoint checks the WordPress REST nonce and `upload_files` capability.
- Prompt length and image MIME type/size are validated.
- The browser currently retains the active response ID for the current page session;
  this initial version does not persist chat history across reloads.
- Reference-image upload UI, Groq prompt enhancement, local-engine selection in
  the same chat, persistent chat history, and rate/budget controls are not yet implemented.
- The chat screen is a module, not a standalone installable plugin ZIP: the main
  plugin bootstrap is absent from this repository and must load the three classes.
