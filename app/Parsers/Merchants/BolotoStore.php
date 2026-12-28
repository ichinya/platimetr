<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\MerchantParser;
use App\Parsers\Support\ParserResultData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

final class BolotoStore implements LocalParser, MerchantParser
{
    public const string KEY = 'boloto.catalog';

    private const string VERIFIED_ON = '2026-12-21';

    private const array BUTTONS = [
        'ChatGPT' => [
            'ChatGPT Plus • 1950 ₽ • 1 шт',
            'ChatGPT Plus FW • 1099 ₽ • 61 шт',
            'ChatGPT Pro 100/X10 • 8999 ₽ • 6 шт',
            'ChatGPT Pro 200/X20 • 15700 ₽ • 4 шт',
            'ChatGPT Pro 500/X50 • 41915 ₽ • 1 шт',
            'ChatGPT Go • 649 ₽ • 9 шт',
            'ChatGPT Business Invite • 1799 ₽ • 711 шт',
            'Номер для Codex • 99 ₽ • 4 шт',
            'ChatGPT Plus 1DW • нет в наличии',
        ],
        'Suno' => [
            'Suno Pro • 1250 ₽ • 9 шт',
            'Suno Premier • 3320 ₽ • 12 шт',
            'Suno Platinum • 12500 ₽ • 10 шт',
        ],
        'Gemini' => [
            'Gemini Pro • 1990 ₽ • нет в наличии',
            'Gemini Pro 3 мес • 399 ₽ • нет в наличии',
            'Gemini Plus 6 мес • нет в наличии',
        ],
        'Claude' => [
            'KYC-верификация • 3490 ₽ • 6 шт',
            'Готовый аккаунт с KYC • 3749 ₽ • 5 шт',
            'Готовый аккаунт • 390 ₽ • 8 шт',
            'Claude Pro • нет в наличии',
            'Claude Max 5x • нет в наличии',
            'Claude Max 20x • нет в наличии',
        ],
        'Grok' => [
            'Grok Plus • 1245 ₽ • 4 шт',
            'Grok Premium • 2990 ₽ • 4 шт',
            'Grok Super • 10200 ₽ • 6 шт',
            'Grok Ultra • 19990 ₽ • 6 шт',
        ],
        'Cursor' => [
            'Cursor Plus • 1245 ₽ • 6 шт',
            'Cursor Premium • 2990 ₽ • 2 шт',
            'Cursor Super • 10200 ₽ • 5 шт',
            'Cursor Ultra • 19990 ₽ • 4 шт',
        ],
        'Perplexity' => [
            'Perplexity Pro • 2075 ₽ • 1 шт',
            'Perplexity Pro Trial • 799 ₽ • 1 шт',
            'Perplexity Max • нет в наличии',
        ],
        'OpenCode' => [
            'OpenCode Go • 1250 ₽ • 3 шт',
            'OpenCode Go Plus • 4565 ₽ • 5 шт',
        ],
        'Muse AI' => [
            'ACC Muse AI (1 млрд токенов) • нет в наличии',
            'ACC Muse AI (2 млрд токенов) • нет в наличии',
            'ACC Muse AI (31 млрд токенов) • нет в наличии',
        ],
        'Kimi' => [
            'Kimi Plus • 2075 ₽ • 8 шт',
            'Kimi Pro • 4150 ₽ • 9 шт',
            'Kimi Max • 10790 ₽ • 10 шт',
            'Kimi Ultra • 20490 ₽ • 10 шт',
        ],
    ];

    public function localSnapshot(): string
    {
        return json_encode(['verified_on' => self::VERIFIED_ON] + self::BUTTONS, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function shouldSync(string $origin, ?string $sourceUrl): bool
    {
        return in_array($origin, ['admin', 'schedule'], true);
    }

    /** @return ParserResultData<array<string,array{category:string,title:string,priceKop:?int,stock:int}>> */
    public function parseLocal(?string $snapshot, string $origin): ParserResultData
    {
        if ($origin !== 'admin') {
            $snapshot ??= $this->localSnapshot();
        }
        if ($snapshot === null || strlen($snapshot) > 262_144) {
            throw new UnexpectedValueException('Укажите локальный JSON кнопок до 256 КБ. Подключение Telegram отключено.');
        }

        $result = $this->parse($snapshot);
        if ($origin === 'admin' && $result->snapshotOn !== null && $result->snapshotOn > now('Asia/Yekaterinburg')->toDateString()) {
            throw new UnexpectedValueException('Дата проверки витрины не может быть в будущем.');
        }
        if ($this->shouldSync($origin, null) && array_diff(array_keys(self::BUTTONS), array_column($result->records, 'category')) !== []) {
            throw new UnexpectedValueException('Для публикации нужны все категории. Текущая витрина сохранена.');
        }

        return $result;
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return 'Болото · кнопки каталога';
    }

    public function productSlug(): string
    {
        return 'boloto';
    }

    public function sourceUrl(): string
    {
        return 'https://t.me/BolotoStore_bot';
    }

    /** @return ParserResultData<array<string, array{category: string, title: string, priceKop: ?int, stock: int}>> */
    public function parse(string $snapshot): ParserResultData
    {
        [$categories, $verifiedOn] = BolotoSnapshot::categories($snapshot, array_keys(self::BUTTONS));
        $records = [];
        $slugs = [];
        foreach ($categories as $category => $buttons) {
            $count = count($records);
            foreach (BolotoButtons::labels($buttons) as $label) {
                $offer = BolotoStock::parse($category, $label);
                if ($offer === null) {
                    continue;
                }
                [$title,$priceKop,$stock] = $offer;
                $key = Str::slug($category).'.'.Str::slug($title, '-', 'ru');
                $slug = self::offerSlug($category, $title);
                if (isset($records[$key]) || isset($slugs[$slug])) {
                    throw new UnexpectedValueException("Повтор товара в категории {$category}.");
                }
                $slugs[$slug] = true;
                $records[$key] = compact('category', 'title', 'priceKop', 'stock');
            }
            if ($count === count($records)) {
                throw new UnexpectedValueException("Нет товаров в категории {$category}.");
            }
        }

        return new ParserResultData($records, $verifiedOn);
    }

    /** @return array{date: string, items: list<array{category: string, title: string, priceKop: ?int, stock: int}>} */
    public function catalog(): array
    {
        /** @var object{checked_at:string,snapshot:string,origin:string,snapshot_on:?string}|null $run */
        $run = DB::table('parser_runs')->where('parser_key', self::KEY)->whereIn('origin', ['admin', 'schedule'])
            ->whereNotNull('snapshot')->latest('id')->first();
        /** @var array<string,array{category:string,title:string,priceKop:?int,stock:int}> $items */
        $items = $run
            ? json_decode($run->snapshot, true, flags: JSON_THROW_ON_ERROR)
            : $this->parse($this->localSnapshot())->records;
        $date = $run->snapshot_on ?? ($run?->origin === 'admin'
            ? Carbon::parse($run->checked_at, 'UTC')->timezone('Asia/Yekaterinburg')->toDateString()
            : self::VERIFIED_ON);

        return ['date' => Carbon::parse($date)->format('d.m.Y'), 'items' => array_values($items)];
    }

    public static function offerSlug(string $category, string $title): string
    {
        return BolotoSlug::offerSlug($category, $title);
    }

    public static function legacyOfferSlug(string $category, string $title): string
    {
        return BolotoSlug::legacyOfferSlug($category, $title);
    }

    public function editableSnapshot(): string
    {
        $catalog = $this->catalog();

        return BolotoSnapshot::encode($catalog['items'], Carbon::parse($catalog['date'])->toDateString());
    }
}
