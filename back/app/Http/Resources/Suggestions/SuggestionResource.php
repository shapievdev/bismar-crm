<?php

declare(strict_types=1);

namespace App\Http\Resources\Suggestions;

use App\Enums\SuggestionStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

final class SuggestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'excerpt' => Str::limit($this->body, 240),
            'body' => $this->whenLoaded('replies', fn () => $this->body),
            'status' => $this->status->value, 'status_label' => $this->status->label(),
            'created_at' => $this->created_at?->toIso8601String(),
            'last_reply_at' => $this->last_reply_at?->toIso8601String(),
            'has_unread_reply' => $request->user()?->id === $this->author_id && $this->hasUnreadReply(),
            'author' => $this->whenLoaded('author', fn () => $this->author ? ['id' => $this->author->id, 'name' => $this->author->name] : null),
            'attachments_count' => $this->whenCounted('attachments'),
            'replies_count' => $this->whenCounted('replies'),
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($file) => [
                'id' => $file->id, 'name' => $file->name, 'mime_type' => $file->mime_type,
                'size' => $file->size, 'is_image' => str_starts_with($file->mime_type, 'image/'), 'url' => $file->temporaryUrl(),
            ])),
            'replies' => $this->whenLoaded('replies', fn () => $this->replies->map(fn ($reply) => [
                'id' => $reply->id, 'body' => $reply->body, 'status' => $reply->status,
                'status_label' => SuggestionStatus::from($reply->status)->label(),
                'created_at' => $reply->created_at?->toIso8601String(),
                'author' => $reply->author ? ['id' => $reply->author->id, 'name' => $reply->author->name] : null,
            ])),
        ];
    }
}
