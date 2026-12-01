<?php

declare(strict_types=1);

namespace App\Http\Requests\Suggestions;

use App\Enums\Permission;
use App\Enums\SuggestionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReviewSuggestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::ReviewSuggestions->value) ?? false;
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(SuggestionStatus::class)],
            'reply' => ['nullable', 'string', 'max:20000'], 'client_token' => ['required', 'uuid']];
    }

    public function messages(): array
    {
        return ['status.required' => 'Выберите статус рассмотрения.', 'status.enum' => 'Выберите статус из списка.',
            'reply.max' => 'Ответ не должен превышать 20 000 знаков.'];
    }
}
