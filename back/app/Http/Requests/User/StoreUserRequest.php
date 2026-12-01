<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Data\User\NewUserData;
use App\Enums\WorkMode;
use App\Models\User;
use App\Support\Email;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class StoreUserRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return self::rulesFor();
    }

    /**
     * Те же правила — тем, кто заводит сотрудника не формой.
     *
     * Статические и отдельно от `rules()`, потому что спрашивает их ещё и
     * инструмент MCP (App\Mcp\Tools\Staff\CreateStaff): коннектор приходит с
     * JSON-RPC, а не с HTTP-формой, и собрать из него FormRequest нечем. Списком
     * в двух местах эти правила быть не должны — разойдутся на первой же правке.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rulesFor(): array
    {
        return [
            'last_name' => ['required', 'string', 'max:255'],
            'first_name' => ['required', 'string', 'max:255'],
            // Not everyone has one, so it is the only part that may be left out.
            'middle_name' => ['nullable', 'string', 'max:255'],
            /*
             * Почта необязательна: входят по телефону, а адрес есть не у
             * каждого. Записанный — по-прежнему указывает на одного человека.
             *
             * Уникальность спрашивается у живых записей — то же условие, что и
             * у индекса в базе. Удалённая запись номер и адрес не держит: иначе
             * форма отвечала бы «номер занят», а кем — не показала бы, потому
             * что удалённого в приложении не видно.
             */
            'email' => [
                'nullable', 'string', 'email', 'max:255',
                Rule::unique(User::class, 'email')->whereNull('deleted_at'),
            ],

            // Телефон обязателен и уникален: с него сотрудник входит, и запись
            // без номера была бы учётной записью, в которую нельзя попасть.
            'phone' => [
                'required', 'string', 'regex:'.Phone::PATTERN,
                Rule::unique(User::class, 'phone')->whereNull('deleted_at'),
            ],

            // Должность по-прежнему необязательна: под рукой она бывает не
            // всегда, а завести человека нужно сегодня.
            'job_title' => ['nullable', 'string', 'max:255'],

            /*
             * День приёма спрашивается здесь, при заведении, — и это лучшее
             * место: заполненная задним числом, она не заполняется почти
             * никогда. Необязателен, потому что человека иногда заводят до
             * того, как кадровик оформил приём.
             */
            'hired_at' => ['required_with:referrer_id', 'nullable', 'date', 'before_or_equal:today'],
            'referrer_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')->whereNull('dismissed_at')],
            'work_mode' => ['nullable', Rule::enum(WorkMode::class)],

            // The administrator sets the first password and passes it on; the
            // same strength rules apply as when someone registers themselves.
            'password' => ['required', 'string', Password::defaults()],
        ];
    }

    /**
     * Отказы — по-русски и одни на оба экрана, см. StaffFieldMessages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return StaffFieldMessages::all();
    }

    /**
     * Номер приводится к хранимому виду до проверки: пришедшие «8 (999)…» и
     * «+7 999 …» — один и тот же номер, и правилу достаётся уже он.
     *
     * Пустая почта приводится к «нет почты»: пустую строку правило `email`
     * забракует, хотя человек всего лишь ничего не написал.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => Phone::normalize($this->input('phone')),
            'email' => Email::normalize($this->input('email')),
        ]);
    }

    public function toData(): NewUserData
    {
        /** @var array{last_name: string, first_name: string, middle_name?: string|null, email?: string|null, phone: string, job_title?: string|null, hired_at?: string|null, work_mode?: string|null, password: string} $validated */
        $validated = $this->validated();

        return NewUserData::fromArray($validated);
    }
}
