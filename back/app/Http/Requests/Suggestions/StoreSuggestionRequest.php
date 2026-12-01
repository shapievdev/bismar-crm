<?php

declare(strict_types=1);

namespace App\Http\Requests\Suggestions;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

final class StoreSuggestionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:50000'],
            'client_token' => ['required', 'uuid'],
            'attachments' => ['sometimes', 'array', 'max:8'],
            'attachments.*' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,odt,ods'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $files = $this->file('attachments', []);
            $size = collect(is_array($files) ? $files : [])
                ->filter(fn ($file) => $file instanceof UploadedFile)
                ->sum(fn ($file) => $file->getSize());
            if ($size > 30 * 1024 * 1024) {
                $validator->errors()->add('attachments', 'Общий размер вложений не должен превышать 30 МБ.');
            }
        }];
    }

    public function messages(): array
    {
        return ['body.required' => 'Расскажите о своём предложении.', 'body.max' => 'Текст не должен превышать 50 000 знаков.',
            'client_token.uuid' => 'Обновите страницу и попробуйте ещё раз.',
            'attachments.max' => 'Можно приложить не больше восьми файлов.',
            'attachments.*.max' => 'Размер одного файла — не больше 10 МБ.',
            'attachments.*.mimes' => 'Подойдут изображения, PDF, текстовые документы, таблицы и презентации.',
            'attachments.*.file' => 'Не удалось прочитать вложение. Выберите файл заново.'];
    }
}
