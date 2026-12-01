<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SuggestionStatus;
use App\Support\Search\Substring;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeSuggestion extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'new', 'last_reply_id' => 0, 'author_read_reply_id' => 0];

    protected function casts(): array
    {
        return ['status' => SuggestionStatus::class, 'last_reply_at' => 'datetime', 'author_read_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SuggestionAttachment::class, 'suggestion_id')->orderBy('id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(SuggestionReply::class, 'suggestion_id')->orderBy('id');
    }

    public function hasUnreadReply(): bool
    {
        return $this->last_reply_id > $this->author_read_reply_id;
    }

    public function scopeMatching(Builder $query, ?string $search): void
    {
        Substring::apply($query, $search, ['body']);
    }
}
