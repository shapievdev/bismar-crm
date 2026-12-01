<?php

declare(strict_types=1);

namespace App\Enums;

enum SuggestionStatus: string
{
    case New = 'new';
    case Reviewing = 'reviewing';
    case Accepted = 'accepted';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Новое', self::Reviewing => 'На рассмотрении',
            self::Accepted => 'Принято', self::Declined => 'Отклонено',
        };
    }
}
