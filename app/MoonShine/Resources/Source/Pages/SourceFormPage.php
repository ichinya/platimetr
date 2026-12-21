<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Source\Pages;

use App\MoonShine\Resources\Source\SourceResource;
use Illuminate\Validation\Rule;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Laravel\Pages\Crud\FormPage;
use MoonShine\UI\Components\Layout\Box;
use MoonShine\UI\Fields\Text;
use MoonShine\UI\Fields\Textarea;

/** @extends FormPage<SourceResource> */
final class SourceFormPage extends FormPage
{
    protected function fields(): iterable
    {
        return [
            Box::make([
                Text::make('Название источника', 'name')->required(),
                Text::make('Ссылка', 'url')->nullable()->hint('Публичный адрес http или https. Для счёта или скриншота оставьте поле пустым.'),
                Textarea::make('Внутренняя заметка', 'notes')->nullable()->hint('Видна только администраторам. Привязанный к тарифу источник удалить нельзя.'),
            ]),
        ];
    }

    protected function rules(DataWrapperContract $item): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('sources')->ignore($item->getKey())],
            'url' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
