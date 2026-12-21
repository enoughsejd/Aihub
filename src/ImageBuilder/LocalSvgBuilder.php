<?php
/**
 * Local SVG illustration builder.
 *
 * Generates deterministic, self-contained SVG artwork without network calls,
 * API credentials, or third-party dependencies.
 *
 * @package MyAIHub
 */

declare(strict_types=1);

namespace MyAIHub\ImageBuilder;

final class LocalSvgBuilder
{
    private const MAX_DIMENSION = 4096;
    private const MIN_DIMENSION = 64;

    /** @var array<string, array<string, mixed>> */
    private const PALETTES = [
        'sunset' => ['bg' => '#fff1e6', 'primary' => '#e76f51', 'secondary' => '#f4a261', 'accent' => '#264653'],
        'ocean' => ['bg' => '#e8f4f8', 'primary' => '#287271', 'secondary' => '#2a9d8f', 'accent' => '#264653'],
        'forest' => ['bg' => '#edf4e8', 'primary' => '#386641', 'secondary' => '#6a994e', 'accent' => '#a7c957'],
        'mono' => ['bg' => '#f3f4f6', 'primary' => '#374151', 'secondary' => '#9ca3af', 'accent' => '#111827'],
    ];

    /**
     * Build a simple poster/abstract illustration.
     *
     * Supported options: width, height, palette, title, subtitle, motif.
     *
     * @param array<string, mixed> $options
     */
    public function build(array $options = []): string
    {
        $width = $this->dimension($options['width'] ?? 1200);
        $height = $this->dimension($options['height'] ?? 1200);
        $paletteName = is_string($options['palette'] ?? null) ? $options['palette'] : 'sunset';
        $palette = self::PALETTES[$paletteName] ?? self::PALETTES['sunset'];
        $title = $this->escapeText($this->text($options['title'] ?? 'A new idea', 80));
        $subtitle = $this->escapeText($this->text($options['subtitle'] ?? 'Created locally', 120));
        $motif = is_string($options['motif'] ?? null) ? $options['motif'] : 'sun';
        $cx = (int) round($width * 0.5);
        $cy = (int) round($height * 0.43);
        $radius = (int) round(min($width, $height) * 0.19);

        $shape = match ($motif) {
            'mountain' => sprintf(
                '<path d="M %d %d L %d %d L %d %d L %d %d Z" fill="%s"/><path d="M %d %d L %d %d L %d %d Z" fill="%s"/>',
                (int) ($width * .12), (int) ($height * .72), (int) ($width * .43), (int) ($height * .25),
                (int) ($width * .76), (int) ($height * .72), (int) ($width * .12), (int) ($height * .72), $palette['primary'],
                (int) ($width * .48), (int) ($height * .72), (int) ($width * .72), (int) ($height * .39),
                (int) ($width * .94), (int) ($height * .72), $palette['secondary']
            ),
            'circle' => sprintf('<circle cx="%d" cy="%d" r="%d" fill="%s"/>', $cx, $cy, $radius, $palette['primary']),
            default => sprintf('<circle cx="%d" cy="%d" r="%d" fill="%s"/><circle cx="%d" cy="%d" r="%d" fill="%s" opacity=".78"/>',
                $cx, $cy, $radius, $palette['primary'], (int) ($cx + $radius * .55), (int) ($cy - $radius * .45),
                (int) ($radius * .43), $palette['secondary']),
        };

        $titleY = (int) ($height * .84);
        $subtitleY = (int) ($height * .90);
        $fontSize = (int) max(18, min(96, $width * .055));
        $smallSize = (int) max(12, min(40, $width * .025));

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" role="img" aria-label="%s">' .
            '<rect width="100%%" height="100%%" fill="%s"/>%s' .
            '<text x="50%%" y="%d" text-anchor="middle" font-family="Arial,sans-serif" font-size="%d" font-weight="700" fill="%s">%s</text>' .
            '<text x="50%%" y="%d" text-anchor="middle" font-family="Arial,sans-serif" font-size="%d" fill="%s">%s</text></svg>',
            $width, $height, $width, $height, $this->escapeText($title), $palette['bg'], $shape,
            $titleY, $fontSize, $palette['accent'], $title, $subtitleY, $smallSize, $palette['accent'], $subtitle
        );
    }

    /** @return list<string> */
    public function palettes(): array
    {
        return array_keys(self::PALETTES);
    }

    private function dimension(mixed $value): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT);
        if ($number === false) {
            throw new \InvalidArgumentException('Image dimensions must be whole numbers.');
        }
        if ($number < self::MIN_DIMENSION || $number > self::MAX_DIMENSION) {
            throw new \InvalidArgumentException('Image dimensions must be between 64 and 4096 pixels.');
        }
        return $number;
    }

    private function text(mixed $value, int $limit): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $text = trim((string) $value);
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $limit);
        }
        return substr($text, 0, $limit);
    }

    private function escapeText(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
