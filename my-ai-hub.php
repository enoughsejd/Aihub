<?php
/**
 * Plugin Name: My AI Hub – ImageBuilder
 * Description: Conversational OpenAI image generation and optional self-hosted image-builder integrations for My AI Hub.
 * Version: 0.1.0
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Author: My AI Hub
 * Text Domain: my-ai-hub
 *
 * @package MyAIHub
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('MY_AI_HUB_IMAGEBUILDER_VERSION', '0.1.0');
define('MY_AI_HUB_IMAGEBUILDER_FILE', __FILE__);
define('MY_AI_HUB_IMAGEBUILDER_DIR', plugin_dir_path(__FILE__));

/**
 * Load the ImageBuilder classes and register their WordPress integrations.
 *
 * This repository is the ImageBuilder plugin package. The classes are loaded
 * explicitly so no Composer autoloader is required on a standard WordPress site.
 */
function my_ai_hub_imagebuilder_init(): void
{
    $classFiles = [
        'ComfyUiClient.php',
        'ComfyUiWorkflow.php',
        'ComfyUiRestController.php',
        'LocalSdCppClient.php',
        'LocalSdCppRestController.php',
        'LocalSdCppAdminPage.php',
        'LocalSvgBuilder.php',
        'OpenAiImageChatClient.php',
        'OpenAiImageChatRestController.php',
        'OpenAiImageChatAdminPage.php',
    ];

    foreach ($classFiles as $classFile) {
        $path = MY_AI_HUB_IMAGEBUILDER_DIR . 'src/ImageBuilder/' . $classFile;
        if (is_readable($path)) {
            require_once $path;
        }
    }

    (new \\MyAIHub\\ImageBuilder\\OpenAiImageChatRestController())->register();
    (new \\MyAIHub\\ImageBuilder\\OpenAiImageChatAdminPage())->register();

    // Optional integrations are safe to register even when their providers
    // are not configured; their REST routes return a clear configuration error.
    (new \\MyAIHub\\ImageBuilder\\ComfyUiRestController())->register();
    (new \\MyAIHub\\ImageBuilder\\LocalSdCppRestController())->register();
    (new \\MyAIHub\\ImageBuilder\\LocalSdCppAdminPage())->register();
}
add_action('plugins_loaded', 'my_ai_hub_imagebuilder_init');
