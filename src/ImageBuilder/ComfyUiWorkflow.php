<?php
/**
 * Helpers for adapting a ComfyUI API-format workflow.
 *
 * @package MyAIHub
 */
declare(strict_types=1);

namespace MyAIHub\ImageBuilder;

final class ComfyUiWorkflow
{
    /**
     * Insert a prompt into a node/input in an exported ComfyUI API workflow.
     *
     * @param array<string, mixed> $workflow API-format workflow, not the UI-format workflow.
     * @return array<string, mixed>
     */
    public static function withPrompt(array $workflow, string $nodeId, string $inputName, string $prompt): array
    {
        if (!isset($workflow[$nodeId]) || !is_array($workflow[$nodeId])) {
            throw new \InvalidArgumentException('The configured prompt node does not exist in the workflow.');
        }
        if (!isset($workflow[$nodeId]['inputs']) || !is_array($workflow[$nodeId]['inputs'])) {
            throw new \InvalidArgumentException('The configured prompt node has no inputs object.');
        }
        if (!array_key_exists($inputName, $workflow[$nodeId]['inputs'])) {
            throw new \InvalidArgumentException('The configured prompt input does not exist on that node.');
        }
        $prompt = trim($prompt);
        if ($prompt === '') {
            throw new \InvalidArgumentException('Enter a prompt before generating an image.');
        }
        if (strlen($prompt) > 8000) {
            throw new \InvalidArgumentException('The prompt must be 8000 characters or fewer.');
        }
        $workflow[$nodeId]['inputs'][$inputName] = $prompt;
        return $workflow;
    }

    /**
     * Extract image descriptors from a ComfyUI history entry.
     *
     * @param array<string, mixed> $historyEntry
     * @return list<array{filename:string,subfolder:string,type:string}>
     */
    public static function imagesFromHistory(array $historyEntry): array
    {
        $images = [];
        $outputs = $historyEntry['outputs'] ?? [];
        if (!is_array($outputs)) {
            return $images;
        }
        foreach ($outputs as $output) {
            if (!is_array($output) || !isset($output['images']) || !is_array($output['images'])) {
                continue;
            }
            foreach ($output['images'] as $image) {
                if (!is_array($image) || !is_string($image['filename'] ?? null) || $image['filename'] === '') {
                    continue;
                }
                $images[] = [
                    'filename' => $image['filename'],
                    'subfolder' => is_string($image['subfolder'] ?? null) ? $image['subfolder'] : '',
                    'type' => is_string($image['type'] ?? null) ? $image['type'] : 'output',
                ];
            }
        }
        return $images;
    }
}
