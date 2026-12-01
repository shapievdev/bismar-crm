<?php

declare(strict_types=1);

namespace App\Actions\Suggestions;

use App\Enums\SuggestionStatus;
use App\Models\EmployeeSuggestion;
use App\Models\User;
use App\Support\Chat\Notifications;
use Illuminate\Support\Facades\DB;

final readonly class ReviewSuggestion
{
    public function __construct(private Notifications $notifications) {}

    public function handle(EmployeeSuggestion $suggestion, User $reviewer, SuggestionStatus $status, ?string $reply, string $token): EmployeeSuggestion
    {
        return DB::transaction(function () use ($suggestion, $reviewer, $status, $reply, $token): EmployeeSuggestion {
            $row = EmployeeSuggestion::lockForUpdate()->findOrFail($suggestion->id);
            if ($row->replies()->where('client_token', $token)->exists()) {
                return $row;
            }
            $changed = $row->status !== $status;
            $hasReply = $reply !== null && trim($reply) !== '';
            if (! $changed && ! $hasReply) {
                return $row;
            }
            $entry = $row->replies()->create([
                'author_id' => $reviewer->id, 'body' => $hasReply ? $reply : null,
                'client_token' => $token, 'status' => $status->value,
            ]);
            $row->update(['status' => $status, 'last_reply_at' => now(), 'last_reply_id' => $entry->id]);
            if ($row->author !== null) {
                $text = $hasReply ? 'Есть ответ на ваше предложение №' : 'Обновлён статус вашего предложения №';
                $this->notifications->send($row->author, $text.$row->id.'. Статус: «'.$status->label().'».', [
                    'kind' => 'suggestion', 'title' => 'Предложение №'.$row->id,
                    'context' => 'Посмотреть статус и ответ', 'url' => '/suggestions/'.$row->id,
                ]);
            }

            return $row;
        });
    }
}
