<?php

declare(strict_types=1);

namespace App\Support\Chat;

final class SuggestionCard
{
    public static function render(mixed $about): ?array
    {
        if (! is_array($about) || ($about['kind'] ?? null) !== 'suggestion') {
            return null;
        }

        return ['kind' => 'suggestion', 'kind_label' => 'Предложение',
            'title' => (string) ($about['title'] ?? ''), 'context' => $about['context'] ?? null,
            'url' => $about['url'] ?? null, 'reason' => null, 'reason_label' => null, 'image_url' => null];
    }
}
