<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeReferral extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['months' => 'integer', 'bonus_amount' => 'decimal:2', 'require_employed_referrer' => 'boolean',
            'due_on' => 'immutable_date', 'qualified_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function achievement(): BelongsTo
    {
        return $this->belongsTo(Achievement::class)->withTrashed();
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
