<?php

declare(strict_types=1);

namespace App\Support\Sales\Tv;

final class Metrics
{
    public static function percent(?float $actual, ?float $plan): ?float
    {
        return $actual !== null && $plan !== null && $plan > 0 ? $actual / $plan * 100 : null;
    }

    public static function status(?float $completion, ?float $pace): string
    {
        if ($completion === null || $pace === null) {
            return 'unknown';
        }

        $gap = round($completion - $pace, 8);

        return $gap > 3 ? 'ahead' : ($gap < -3 ? 'behind' : 'on-track');
    }

    public static function shortName(string $full): ?string
    {
        $full = preg_replace('/^(?:(?:ЭЛЕК|ЭИ|ВОДА|ЛКМ|ХОЗ|КРЕПЕЖ|КРЕПЁЖ|КОРП|ОПТ|НОЧЬ|ВЕЧЕР|ТЕНДЕР|СЦ)\s+)+/ui', '', trim($full));
        if (preg_match('/(?:^|\s)(?:касса|кассир|терминал|удален|удалён|администратор|менеджер|оператор|супервайзер|руководитель|продавец|тест|отдел)(?:\s|$)|№|[0-9]/ui', $full)) {
            return null;
        }
        $parts = preg_split('/\s+/u', $full);
        if (! $parts || count($parts) < 2 || ! preg_match('/^[\p{L}-]+$/u', $parts[0]) || ! preg_match('/^[\p{L}-]+$/u', $parts[1])) {
            return null;
        }

        // The employee directory stores Russian names as surname, first name, patronymic.
        return $parts[1].' '.mb_substr($parts[0], 0, 1).'.';
    }
}
