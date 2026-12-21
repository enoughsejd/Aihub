<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/ImageBuilder/LocalSvgBuilder.php';

use MyAIHub\ImageBuilder\LocalSvgBuilder;

$builder = new LocalSvgBuilder();
$svg = $builder->build([
    'width' => 800,
    'height' => 600,
    'title' => '<My poster>',
    'subtitle' => 'Offline & local',
    'palette' => 'ocean',
    'motif' => 'mountain',
]);

assert(str_starts_with($svg, '<svg'));
assert(str_contains($svg, '&lt;My poster&gt;'));
assert(str_contains($svg, 'width="800"'));
assert(in_array('ocean', $builder->palettes(), true));

try {
    $builder->build(['width' => 20]);
    throw new RuntimeException('Expected invalid dimension to be rejected.');
} catch (InvalidArgumentException $exception) {
    assert(str_contains($exception->getMessage(), 'between 64 and 4096'));
}

echo "LocalSvgBuilder tests passed.\n";
