<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Contracts\HasJsonRequest;
use App\Parsers\Support\ServicePricing;
use UnexpectedValueException;

final class KimiPricing extends ServicePricing implements HasJsonRequest
{
    public const string SOURCE = 'https://www.kimi.com/apiv2/kimi.gateway.order.v1.GoodsService/ListGoods';

    public const string ACCEPT = 'application/json';

    protected const string SERVICE = 'Kimi';

    protected const array PLANS = ['Plus', 'Pro', 'Max', 'Ultra'];

    protected const bool YEARLY = true;

    protected const bool FREE = true;

    public function jsonRequest(): array
    {
        return [
            'headers' => ['Connect-Protocol-Version' => '1'],
            'body' => ['payment_channel' => 'PAYMENT_CHANNEL_UNSPECIFIED'],
        ];
    }

    public function catalogSource(): array
    {
        return ['name' => 'Официальные тарифы Kimi', 'url' => 'https://www.kimi.com/membership/pricing'];
    }

    protected function prices(string $snapshot): iterable
    {
        $goods = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR)['goods'] ?? null;
        if (! is_array($goods) || ! array_is_list($goods)) {
            throw new UnexpectedValueException('В ответе Kimi нет списка подписок.');
        }
        foreach ($goods as $item) {
            if (($item['type'] ?? null) !== 'GOODS_TYPE_SUBSCRIPTION' || ($item['useRegion'] ?? null) !== 'REGION_OVERSEA') {
                continue;
            }
            $cycle = $item['billingCycle'] ?? [];
            if (($cycle['duration'] ?? null) !== 1 || ! is_string($item['title'] ?? null) || ! is_array($item['amounts'] ?? null)) {
                throw new UnexpectedValueException('Изменились условия или период подписки Kimi.');
            }
            $period = match ($cycle['timeUnit'] ?? null) {
                'TIME_UNIT_MONTH' => $item['title'] === 'Free' ? 'free' : 'month',
                'TIME_UNIT_YEAR' => 'year',
                default => throw new UnexpectedValueException('Неизвестный период Kimi.'),
            };
            foreach ($item['amounts'] as $amount) {
                if (($amount['currency'] ?? null) !== 'USD') {
                    continue;
                }
                $price = $amount['priceInCents'] ?? null;
                if ((! is_int($price) && ! is_string($price)) || ! preg_match('/^\d{1,8}$/D', (string) $price)) {
                    throw new UnexpectedValueException('Некорректная цена подписки Kimi.');
                }
                yield [$item['title'], $period, (int) $price];
            }
        }
    }
}
