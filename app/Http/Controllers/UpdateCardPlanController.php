<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Cards\ManualCardPlans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class UpdateCardPlanController
{
    public function __invoke(Request $request, string $plan, ManualCardPlans $plans): RedirectResponse
    {
        $rules = ['name' => 'required|string|max:255', 'is_published' => 'required|boolean'];
        foreach (array_keys(ManualCardPlans::FIELDS) as $field) {
            $rules[$field] = match (true) {
                $field === 'rate' => 'nullable|numeric|decimal:0,4|min:0.0001|max:1000000',
                $field === 'transferPercent' => 'nullable|numeric|decimal:0,2|between:0,99.99',
                str_ends_with($field, 'Percent') => 'nullable|numeric|decimal:0,2|between:0,100',
                default => 'nullable|numeric|decimal:0,2|between:0,10000000',
            };
        }

        /** @var array<string,string|int|float|null> $values */
        $values = $request->validate($rules, [
            'numeric' => 'Введите число в поле «:attribute».',
            'decimal' => 'Проверьте точность числа в поле «:attribute».',
            'between' => 'Поле «:attribute» должно быть в диапазоне от :min до :max.',
            'min' => 'Минимальное значение поля «:attribute» — :min.',
            'max' => 'Максимальное значение поля «:attribute» — :max.',
            'required' => 'Заполните поле «:attribute».',
        ], ManualCardPlans::FIELDS + ['name' => 'Название тарифа']);
        $plans->update((int) $plan, $values);

        return redirect()->route('moonshine.page', ['pageUri' => 'card-plans'])
            ->with('card_saved', $plan);
    }
}
