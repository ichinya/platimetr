<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\MoonShineUser\Pages;

use App\MoonShine\Resources\MoonShineUser\MoonShineUserResource;
use Illuminate\Validation\Rule;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Laravel\Pages\Crud\FormPage;
use MoonShine\UI\Components\Layout\Box;
use MoonShine\UI\Fields\Email;
use MoonShine\UI\Fields\Password;
use MoonShine\UI\Fields\PasswordRepeat;
use MoonShine\UI\Fields\Text;

/** @extends FormPage<MoonShineUserResource> */
final class MoonShineUserFormPage extends FormPage
{
    protected function fields(): iterable
    {
        return [
            Box::make([
                Text::make('Имя', 'name')->required()->hint('Каждый администратор имеет полный доступ к панели.'),
                Email::make('Электронная почта', 'email')->required(),
                Password::make('Пароль', 'password')->eye()
                    ->customAttributes(['autocomplete' => 'new-password'])
                    ->hint('Минимум 12 символов. При редактировании оставьте пустым, чтобы сохранить пароль.'),
                PasswordRepeat::make('Повторите пароль', 'password_confirmation')->eye()
                    ->customAttributes(['autocomplete' => 'new-password']),
            ]),
        ];
    }

    protected function rules(DataWrapperContract $item): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:190', Rule::unique('moonshine_users')->ignore($item->getKey())],
            'password' => [$item->getKey() ? 'nullable' : 'required', 'string', 'min:12', 'max:72', 'confirmed'],
        ];
    }
}
