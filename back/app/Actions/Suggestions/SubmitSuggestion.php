<?php

declare(strict_types=1);

namespace App\Actions\Suggestions;

use App\Models\EmployeeSuggestion;
use App\Models\User;
use App\Support\Lms\StoredFiles;
use App\Support\Media\WebpImage;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class SubmitSuggestion
{
    public function handle(User $author, string $body, string $token, array $files = []): EmployeeSuggestion
    {
        $stored = [];
        try {
            return DB::transaction(function () use ($author, $body, $token, $files, &$stored): EmployeeSuggestion {
                // Повтор отправки после сетевого сбоя возвращает ту же запись.
                User::whereKey($author->id)->lockForUpdate()->firstOrFail();
                $existing = EmployeeSuggestion::where('author_id', $author->id)->where('client_token', $token)->first();
                if ($existing) {
                    return $existing;
                }
                $suggestion = EmployeeSuggestion::create(['author_id' => $author->id, 'body' => $body, 'client_token' => $token]);
                foreach ($files as $upload) {
                    $file = WebpImage::from($upload);
                    $path = $file->store('suggestions/'.$suggestion->id, 's3');
                    if (! $path) {
                        throw new RuntimeException('Не удалось сохранить вложение.');
                    }
                    $stored[] = $path;
                    $suggestion->attachments()->create([
                        'disk' => 's3', 'path' => $path, 'name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType() ?? 'application/octet-stream', 'size' => $file->getSize(),
                    ]);
                }

                return $suggestion;
            });
        } catch (Throwable $exception) {
            foreach ($stored as $path) {
                StoredFiles::discard('s3', $path);
            }
            throw $exception;
        }
    }
}
