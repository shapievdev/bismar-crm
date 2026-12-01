<?php

declare(strict_types=1);

namespace App\Http\Requests\Referrals;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveReferralProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::ConfigureReferrals->value) ?? false;
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'], 'title' => ['required', 'string', 'max:120'],
            'months' => ['required', 'integer', 'min:1', 'max:36'],
            'bonus_amount' => ['required', 'numeric', 'min:0', 'max:10000000', 'decimal:0,2'],
            'achievement_id' => ['required', 'integer', Rule::exists('achievements', 'id')->whereNull('deleted_at')],
            'require_employed_referrer' => ['required', 'boolean'],
            'employee_message' => ['required', 'string', 'max:2000'],
            'hr_message' => ['required', 'string', 'max:2000'],
            'hr_user_ids' => ['present', 'array', 'max:100'],
            'hr_user_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->whereNull('deleted_at')->whereNull('dismissed_at')],
            'hr_department_ids' => ['present', 'array', 'max:100'],
            'hr_department_ids.*' => ['integer', 'distinct', 'exists:departments,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Заполните поле «:attribute».',
            'present' => 'Передайте список «:attribute», даже если он пуст.',
            'integer' => 'В поле «:attribute» нужно целое число.',
            'numeric' => 'В поле «:attribute» нужно число.',
            'months.min' => 'Срок должен быть не меньше одного месяца.',
            'months.max' => 'Срок не может превышать 36 месяцев.',
            'bonus_amount.min' => 'Премия не может быть отрицательной.',
            'bonus_amount.max' => 'Премия не может превышать 10 000 000 ₽.',
            'bonus_amount.decimal' => 'Укажите сумму с точностью до копеек.',
            'achievement_id.exists' => 'Выберите доступное достижение из каталога.',
            'hr_user_ids.*.exists' => 'Получателем должен быть работающий сотрудник.',
            'hr_department_ids.*.exists' => 'Выбранный отдел не найден.',
            'max' => 'Поле «:attribute» превышает допустимую длину (:max).',
        ];
    }

    public function attributes(): array
    {
        return ['title' => 'Название программы', 'months' => 'Срок работы', 'bonus_amount' => 'Сумма премии',
            'achievement_id' => 'Достижение', 'employee_message' => 'Сообщение сотруднику', 'hr_message' => 'Сообщение HR',
            'hr_user_ids' => 'Сотрудники HR', 'hr_department_ids' => 'Отделы HR'];
    }
}
