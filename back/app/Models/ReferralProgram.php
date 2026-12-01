<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferralProgram extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'months' => 'integer', 'bonus_amount' => 'decimal:2',
            'require_employed_referrer' => 'boolean', 'hr_user_ids' => 'array', 'hr_department_ids' => 'array'];
    }

    public static function current(): self
    {
        return self::findOrFail(1);
    }
}
