# My AI Hub — ImageBuilder module

This repository currently contains a standalone local SVG builder foundation.
It is deliberately independent of Groq and all external image APIs.

## Local SVG generation

Load `src/ImageBuilder/LocalSvgBuilder.php` and call:

```php
$builder = new \\MyAIHub\\ImageBuilder\\LocalSvgBuilder();
$svg = $builder->build([
    'width' => 1200,
    'height' => 1200,
    'palette' => 'sunset',
    'title' => 'Campaign concept',
    'subtitle' => 'Generated on this site',
    'motif' => 'sun', // sun, circle, mountain
]);
```

The builder returns SVG markup only. It performs no network requests, reads no API
keys, and escapes user-provided text. Dimensions are limited to 64–4096 pixels.

Available palettes: sunset, ocean, forest, mono.

## Test

```sh
php -d zend.assertions=1 -d assert.exception=1 tests/standalone/local-svg-builder.test.php
```

## Integration boundary

This is a foundation module, not yet wired into the WordPress admin UI or the
existing My AI Hub plugin. Photorealistic image generation can use a self-hosted
ComfyUI server; see [Local ComfyUI generation](docs/COMFYUI-LOCAL-GENERATION.md).
The ComfyUI client/workflow helpers and the new local sd.cpp runner are integration
building blocks, not yet a complete admin screen or end-to-end UI. See
[Local sd.cpp runner](runner/README.md) for running an open-source image model on
your own GPU machine. An SVG illustration is not presented as a photograph.

## Conversational OpenAI image generation

A WordPress admin chat module is available in
[`docs/IMAGE-CHAT.md`](docs/IMAGE-CHAT.md). It uses the OpenAI Responses API
image-generation tool, supports follow-up image edits using the previous response
ID, and saves generated images to the WordPress Media Library. It is an integration
module and must be loaded by the complete plugin bootstrap; this repository does
not currently contain that main plugin file. OpenAI API usage is billed separately.
