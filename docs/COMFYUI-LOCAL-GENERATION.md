# ComfyUI local image generation

My AI Hub can use a self-hosted ComfyUI instance as its image-generation engine.
ComfyUI runs the model on a machine you control; WordPress sends a workflow and
retrieves the generated image. No per-image image API is involved.

## Recommended first model

Start with **FLUX.1 schnell** for a locally hosted text-to-image workflow.
Its model card identifies the Apache-2.0 license and 1–4 step generation.
Check the current model card and hardware requirements before downloading:
https://huggingface.co/black-forest-labs/FLUX.1-schnell

ComfyUI supports FLUX and many other local image models:
https://github.com/comfy-org/ComfyUI

## Network layout

1. Install ComfyUI on a GPU workstation or GPU server.
2. Import a text-to-image workflow in ComfyUI.
3. Export it using **Save (API Format)**. The exported JSON is the workflow
   template required by the integration.
4. Make the ComfyUI API reachable from the WordPress server over a private
   network, VPN, or authenticated HTTPS reverse proxy.
5. Do not expose ComfyUI's default port (8188) publicly without authentication.
   Use a strong token/reverse-proxy access control and TLS.
6. Configure the API base URL, optional bearer token, workflow JSON, prompt
   node ID, and prompt input name in the WordPress integration settings.

A ComfyUI instance running only on a laptop at localhost is NOT reachable from
a remote WordPress web host. A tunnel/VPN or a GPU server with a private,
authenticated route is required.

## Workflow configuration

The PHP helper expects the API-format workflow object (the JSON object keyed by
node IDs). Find the text-encoder node containing the positive prompt and note
its node ID and input name (often `text`). Pass the decoded workflow to
`ComfyUiWorkflow::withPrompt($workflow, $nodeId, $inputName, $prompt)`.

Queue it with `ComfyUiClient::queue($workflow)`. The response contains
`prompt_id`. Poll `ComfyUiClient::history($promptId)` until that ID appears
with completed outputs. Use `ComfyUiWorkflow::imagesFromHistory($entry)` to
find saved image descriptors, then `ComfyUiClient::downloadImage($descriptor)`
to retrieve the binary image bytes. Store the bytes using WordPress Media
Library APIs (for example, a carefully validated temporary file followed by
`media_handle_sideload()`).

## PHP files

- `src/ImageBuilder/ComfyUiClient.php`: WordPress HTTP API client for
  `POST /prompt`, `GET /history/{prompt_id}`, and `GET /view`.
- `src/ImageBuilder/ComfyUiWorkflow.php`: safe prompt injection and output
  image extraction from an API-format workflow.
- `tests/standalone/comfyui-workflow.test.php`: workflow helper tests.

The client returns `WP_Error` for transport, HTTP, and response errors. It
uses TLS verification, disables redirects, bounds the request timeout, and
does not put credentials in the URL.

## Important integration status

These are reusable integration classes, not yet a complete WordPress admin
screen or a finished end-to-end UI integration. This repository currently has
no complete plugin bootstrap/admin application to attach them to. The live
ComfyUI URL, authentication method, API workflow JSON, and GPU host are
deployment-specific and must be configured before generation can run.

## WordPress REST endpoints

A REST controller is provided in `src/ImageBuilder/ComfyUiRestController.php`.
Load the three ImageBuilder classes and register the controller from the main
plugin bootstrap:

```php
require_once __DIR__ . '/src/ImageBuilder/ComfyUiWorkflow.php';
require_once __DIR__ . '/src/ImageBuilder/ComfyUiClient.php';
require_once __DIR__ . '/src/ImageBuilder/ComfyUiRestController.php';
(new \\MyAIHub\\ImageBuilder\\ComfyUiRestController())->register();
```

Configure these constants in `wp-config.php` (the workflow is the JSON exported
from ComfyUI using **Save (API Format)**):

```php
define('MY_AI_HUB_COMFYUI_URL', 'https://your-private-comfyui-host');
define('MY_AI_HUB_COMFYUI_TOKEN', 'replace-with-your-proxy-token');
define('MY_AI_HUB_COMFYUI_PROMPT_NODE', '6');
define('MY_AI_HUB_COMFYUI_PROMPT_INPUT', 'text');
define('MY_AI_HUB_COMFYUI_WORKFLOW_JSON', file_get_contents(__DIR__ . '/comfyui-api-workflow.json'));
```

Authenticated WordPress users with the `upload_files` capability can POST a
JSON body containing `prompt` to `/wp-json/my-ai-hub/v1/comfyui/generate`.
The response includes a `prompt_id` and `status_url`. Poll that URL until it
returns `status: completed`; the controller validates PNG/JPEG/WebP output and
saves it to the WordPress Media Library. WordPress REST cookie authentication
requires the standard `X-WP-Nonce` header in browser requests.

The REST controller is a backend integration component. The existing repository
still has no plugin bootstrap or ImageBuilder admin screen, so the require/register
step and the frontend Generate/poll UI must be connected in the full plugin.
