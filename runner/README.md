# My AI Hub local sd.cpp runner

This companion service adapts the local inference approach used by
[Open Generative AI](https://github.com/Anil-matcha/Open-Generative-AI) to a
headless HTTP service suitable for a WordPress-to-GPU-host connection.

It runs the **stable-diffusion.cpp `sd-cli` binary on the machine where the
models and GPU live**. It does not call Groq or a paid image-generation API.

## Important architecture

A normal WordPress web host cannot execute a GPU model on the visitor's PC.
Run this service on the GPU computer or a GPU server. WordPress must be able to
reach it through a private VPN/network or an authenticated HTTPS reverse proxy
(e.g. a Cloudflare Tunnel with access controls). Do not expose port 8787 directly
to the public internet.

By default it binds only to `127.0.0.1`. If you deliberately bind it to a
network interface, a bearer token is mandatory. TLS should terminate at a
trusted reverse proxy. The token is not a substitute for TLS.

## Requirements

- Node.js 20+
- A built `sd-cli` binary from stable-diffusion.cpp, with GPU backend compiled
  for the host when applicable (CUDA, Vulkan, Metal, or CPU).
- One or more compatible model files installed in the configured models folder.
- Enough system RAM/VRAM for the chosen model. The model card and sd.cpp support
  matrix determine actual compatibility.

Upstream engine: https://github.com/leejet/stable-diffusion.cpp

## Install and run

1. Build or install `sd-cli` on the GPU computer.
2. Put compatible model files in a dedicated model directory.
3. Copy `.env.example` to `.env` and update paths and model filenames.
4. Set a long random `SD_CPP_TOKEN` if a reverse proxy or network route will
   reach the service. Keep the service bound to loopback behind a local tunnel
   whenever possible.
5. Start with `npm start`.

The service currently accepts a JSON model registry through
`SD_CPP_MODELS`. Each entry has a unique `id`, a model `file` basename, and
a `flag`:
- `sd`: regular Stable Diffusion / SDXL checkpoints passed with `-m`.
- `diffusion`: diffusion-transformer GGUF passed with `--diffusion-model`
  (for example, compatible Z-Image or FLUX GGUF variants).

Do not assume every model format or quantization is supported by every sd.cpp
build. Verify with the upstream project before downloading large weights.

## API

All endpoints, including health, require `Authorization: Bearer <token>` when a
token is configured.

- `GET /health` — process health.
- `GET /v1/models` — configured models and whether each model file exists.
- `POST /v1/jobs` — queue one generation job; returns HTTP 202 and a job ID.
- `GET /v1/jobs/{uuid}` — poll job status.
- `GET /v1/jobs/{uuid}/image` — retrieve completed PNG.

Example request:

```json
{
  "model": "sd15-realistic",
  "prompt": "A cinematic photograph of a lighthouse at dawn",
  "negative_prompt": "blurry, low quality",
  "width": 1024,
  "height": 1024,
  "steps": 25,
  "cfg_scale": 7,
  "seed": -1
}
```

The runner permits one generation at a time, validates model IDs and image
dimensions, invokes the binary without a shell, restricts model paths to
configured filenames, limits prompt and image sizes, and stores outputs in its
own output directory.

## WordPress integration

The existing `src/ImageBuilder/ComfyUi*` classes provide a ComfyUI backend.
This runner is a second, sd.cpp-based local engine. The WordPress REST adapter and a minimal Tools → My AI Hub ImageBuilder admin
screen are implemented in this repository. They still need to be loaded and
registered by the full My AI Hub plugin bootstrap. The current `Aihub` repository
does not contain the complete production plugin, so these additions are not yet
a standalone installable plugin ZIP.

## Tests

```bash
npm test
```

## Connect the runner from the WordPress plugin

The PHP adapter is in `src/ImageBuilder/LocalSdCppClient.php` and
`src/ImageBuilder/LocalSdCppRestController.php`. After loading those files from
the main My AI Hub plugin bootstrap, register the controller:

```php
require_once __DIR__ . '/src/ImageBuilder/LocalSdCppClient.php';
require_once __DIR__ . '/src/ImageBuilder/LocalSdCppRestController.php';
(new \\MyAIHub\\ImageBuilder\\LocalSdCppRestController())->register();
```

Set the URL reachable **from the WordPress server**, not from the visitor's
browser, and keep the bearer token out of the database and frontend:

```php
define('MY_AI_HUB_LOCAL_SD_CPP_URL', 'https://your-private-tunnel.example');
define('MY_AI_HUB_LOCAL_SD_CPP_TOKEN', 'the-same-long-random-token-as-SD_CPP_TOKEN');
```

The adapter registers authenticated WordPress REST endpoints:
- `GET /wp-json/my-ai-hub/v1/local-sd/models`
- `POST /wp-json/my-ai-hub/v1/local-sd/jobs`
- `GET /wp-json/my-ai-hub/v1/local-sd/jobs/{uuid}`

A completed job is fetched as PNG and saved to the WordPress Media Library.
Browser calls to the WordPress REST API must use the normal WordPress REST nonce.
The existing repository still does not contain the complete plugin bootstrap.
Load the client, REST controller, and admin page classes using the registration
instructions below; the admin JavaScript already calls these REST endpoints.

The optional Tools → **My AI Hub ImageBuilder** screen is implemented in
`src/ImageBuilder/LocalSdCppAdminPage.php` and
`assets/js/local-image-builder.js`. Register it from the main plugin bootstrap
alongside the REST controller:

```php
require_once __DIR__ . '/src/ImageBuilder/LocalSdCppClient.php';
require_once __DIR__ . '/src/ImageBuilder/LocalSdCppRestController.php';
require_once __DIR__ . '/src/ImageBuilder/LocalSdCppAdminPage.php';

(new \\MyAIHub\\ImageBuilder\\LocalSdCppRestController())->register();
(new \\MyAIHub\\ImageBuilder\\LocalSdCppAdminPage())->register();
```

The screen lists installed models, applies each model's default step/CFG values,
submits a prompt, polls the job, and displays the PNG saved in the Media Library.
It is a separate Tools page until the full plugin's actual admin menu/bootstrap
is available for a native submenu integration.
