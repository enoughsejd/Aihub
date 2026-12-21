<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/ImageBuilder/ComfyUiWorkflow.php';

use MyAIHub\ImageBuilder\ComfyUiWorkflow;

$workflow = [
    '6' => ['inputs' => ['text' => 'old prompt'], 'class_type' => 'CLIPTextEncode'],
    '9' => ['inputs' => ['filename_prefix' => 'my-ai-hub'], 'class_type' => 'SaveImage'],
];
$updated = ComfyUiWorkflow::withPrompt($workflow, '6', 'text', 'A cinematic mountain landscape');
assert($updated['6']['inputs']['text'] === 'A cinematic mountain landscape');
assert($updated['9'] === $workflow['9']);

$images = ComfyUiWorkflow::imagesFromHistory([
    'outputs' => [
        '9' => ['images' => [['filename' => 'result.png', 'subfolder' => '', 'type' => 'output']]],
        '3' => ['images' => [['filename' => 'preview.webp']]],
    ],
]);
assert(count($images) === 2);
assert($images[0]['filename'] === 'result.png');

try {
    ComfyUiWorkflow::withPrompt($workflow, '99', 'text', 'test');
    throw new RuntimeException('Missing node should be rejected.');
} catch (InvalidArgumentException) {
}

echo "ComfyUiWorkflow tests passed.\\n";
