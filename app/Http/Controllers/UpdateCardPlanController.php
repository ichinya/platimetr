<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Cards\CardWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class UpdateCardPlanController
{
    public function __invoke(Request $request, string $plan, CardWriter $writer): RedirectResponse
    {
        /** @var array{name:string,is_published:bool|int|string,rate?:string|int|float|null} $values */
        $values = $request->validate([
            'name' => 'required|string|max:255',
            'is_published' => 'required|boolean',
            'rate' => 'nullable|numeric|decimal:0,4|min:0.0001|max:1000000',
        ], [
            'numeric' => 'Введите число в поле «:attribute».',
            'decimal' => 'Проверьте точность числа в поле «:attribute».',
            'min' => 'Минимальное значение поля «:attribute» — :min.',
            'max' => 'Максимальное значение поля «:attribute» — :max.',
            'required' => 'Заполните поле «:attribute».',
        ], ['name' => 'Название тарифа', 'rate' => 'Курс, ₽ за 1 $']);

        $writer->updatePlanSettings(
            (int)$plan,
            $values['name'],
            (bool)$values['is_published'],
            isset($values['rate']) ? (int)round((float)$values['rate'] * 10_000) : null,
        );

        return redirect()->route('moonshine.page', ['pageUri' => 'card-plans'])
            ->with('card_saved', $plan);
    }
}
