<?php

declare(strict_types=1);

namespace App\Http\Requests\Lms;

use Illuminate\Foundation\Http\FormRequest;

final class MoveLessonRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'module_id' => ['required', 'integer', 'exists:course_modules,id'],
            'position' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
