<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\MerchantParser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

final class BolotoStore implements LocalParser, MerchantParser
{
    public const string KEY = 'boloto.catalog';

    private const string VERIFIED_ON = '2026-12-20';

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
            'Gemini Pro • 1990 ₽ • 1 шт',
            'Gemini Pro 3 мес • нет в наличии',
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

    private const array LEGACY_SLUG_WORDS = [
        'chatgpt' => 'чатгпт', 'suno' => 'суно', 'gemini' => 'джемини', 'claude' => 'клод',
        'grok' => 'грок', 'cursor' => 'курсор', 'perplexity' => 'перплексити', 'opencode' => 'опенкод',
        'muse' => 'мьюз', 'kimi' => 'кими', 'codex' => 'кодекс', 'pro' => 'про', 'plus' => 'плюс',
        'max' => 'макс', 'go' => 'го', 'premium' => 'премиум', 'ultra' => 'ультра', 'trial' => 'триал',
        'super' => 'супер', 'premier' => 'премьер', 'platinum' => 'платинум', 'business' => 'бизнес',
        'invite' => 'инвайт',
    ];

    public function localSnapshot(): string
    {
        return json_encode(['verified_on' => self::VERIFIED_ON] + self::BUTTONS, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function shouldSync(string $origin, ?string $sourceUrl): bool
    {
        return in_array($origin, ['admin', 'schedule'], true);
    }

    public function parseLocal(?string $snapshot, string $origin): array
    {
        if ($origin !== 'admin') {
            $snapshot ??= $this->localSnapshot();
        }
        if ($snapshot === null || strlen($snapshot) > 262144) {
            throw new UnexpectedValueException('Укажите локальный JSON кнопок до 256 КБ. Подключение Telegram отключено.');
        }

        $records = $this->parse($snapshot);
        if ($this->shouldSync($origin, null) && array_diff(array_keys(self::BUTTONS), array_column($records, 'category'))) {
            throw new UnexpectedValueException('Для публикации нужны все категории. Текущая витрина сохранена.');
        }

        return $records;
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

    /** @return array<string, array{category: string, title: string, priceKop: ?int, stock: int}> */
    public function parse(string $snapshot): array
    {
        $categories = json_decode($snapshot, true, 16, JSON_THROW_ON_ERROR);
        if (isset($categories['verified_on'])) {
            if (! is_string($categories['verified_on']) || ! Carbon::hasFormat($categories['verified_on'], 'Y-m-d')) {
                throw new UnexpectedValueException('Укажите дату снимка в формате ГГГГ-ММ-ДД.');
            }
            unset($categories['verified_on']);
        }
        if (! is_array($categories) || ! $categories || array_diff(array_keys($categories), array_keys(self::BUTTONS))) {
            throw new UnexpectedValueException('Ожидается JSON с названиями категорий и кнопками товаров.');
        }

        $records = [];
        $slugs = [];
        foreach ($categories as $category => $buttons) {
            $count = count($records);
            foreach ($this->labels($buttons) as $label) {
                $label = preg_replace('/\s+/u', ' ', trim($label));
                $label = preg_replace('/^[^\p{L}\d]+/u', '', $label);
                if ($label === 'Назад') {
                    continue;
                }

                $parts = preg_split('/\s*[•·]\s*/u', $label);
                $title = $parts[0];
                if (! preg_match('/^[\p{L}\d][\p{L}\d .,+\/()×_-]{0,119}$/uD', $title)) {
                    throw new UnexpectedValueException("Проверьте название товара в категории {$category}.");
                }
                if (count($parts) === 2 && mb_strtolower($parts[1]) === 'нет в наличии') {
                    $priceKop = null;
                    $stock = 0;
                } elseif (count($parts) === 3
                    && preg_match('/^(\d{1,8}|\d{1,3}(?: \d{3}){1,2})(?:[,.](\d{1,2}))? ?₽$/uD', $parts[1], $price)
                    && preg_match('/^([1-9]\d{0,6}) ?шт\.?$/uiD', $parts[2], $quantity)) {
                    $priceKop = (int) str_replace(' ', '', $price[1]) * 100 + (int) str_pad($price[2] ?? '', 2, '0');
                    $stock = (int) $quantity[1];
                    if ($priceKop <= 0) {
                        throw new UnexpectedValueException("Нулевая цена в категории {$category}.");
                    }
                } else {
                    throw new UnexpectedValueException("Проверьте цену и остаток в категории {$category}.");
                }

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

        return $records;
    }

    /** @return iterable<string> */
    private function labels(mixed $buttons): iterable
    {
        $markup = $buttons['reply_markup'] ?? $buttons;
        $rows = $markup['inline_keyboard'] ?? $markup['rows'] ?? $markup;
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new UnexpectedValueException('Ожидается список подписей кнопок или клавиатура Telegram.');
        }
        foreach ($rows as $row) {
            if (is_string($row)) {
                yield $row;

                continue;
            }
            $items = $row['buttons'] ?? $row;
            if (! is_array($items) || ! array_is_list($items)) {
                throw new UnexpectedValueException('Не удалось прочитать ряд кнопок.');
            }
            foreach ($items as $item) {
                if (! is_string($item['text'] ?? null)) {
                    throw new UnexpectedValueException('Отсутствует подпись кнопки.');
                }
                yield $item['text'];
            }
        }
    }

    /** @return array{date: string, items: list<array{category: string, title: string, priceKop: ?int, stock: int}>} */
    public function catalog(): array
    {
        $run = DB::table('parser_runs')->where('parser_key', self::KEY)->whereIn('origin', ['admin', 'schedule'])
            ->whereIn('status', ['baseline', 'changed'])->whereNotNull('snapshot')->latest('id')->first();
        $items = $run
            ? json_decode($run->snapshot, true, flags: JSON_THROW_ON_ERROR)
            : $this->parse($this->localSnapshot());
        $date = $run ? Carbon::parse($run->checked_at, 'UTC')->timezone('Asia/Yekaterinburg')->format('d.m.Y') : null;
        if ($run === null || $run->origin === 'schedule') {
            $date = Carbon::createFromFormat('!Y-m-d', self::VERIFIED_ON)->format('d.m.Y');
        }

        return ['date' => $date ?? 'Дата не указана', 'items' => array_values($items)];
    }

    public static function offerSlug(string $category, string $title): string
    {
        return Str::slug(self::offerName($category, $title), '-', 'ru');
    }

    public static function legacyOfferSlug(string $category, string $title): string
    {
        $localized = preg_replace_callback('/[a-z]+/', static fn (array $word): string => self::LEGACY_SLUG_WORDS[$word[0]] ?? $word[0], self::offerName($category, $title));

        return trim(preg_replace('/[^\p{L}\d]+/u', '-', $localized), '-');
    }

    private static function offerName(string $category, string $title): string
    {
        $name = mb_strtolower($title);
        if (! str_contains($name, strtolower($category))) {
            $name = strtolower($category).' '.$name;
        }

        return match ($name) {
            'chatgpt pro 100/x10' => 'chatgpt pro 100',
            'chatgpt pro 200/x20' => 'chatgpt pro',
            'chatgpt pro 500/x50' => 'chatgpt pro 500',
            default => $name,
        };
    }

    public function editableSnapshot(): string
    {
        $categories = [];
        foreach ($this->catalog()['items'] as $item) {
            $price = $item['priceKop'];
            $availability = $price === null ? 'нет в наличии'
                : number_format($price / 100, $price % 100 ? 2 : 0, ',', '').' ₽ • '.$item['stock'].' шт';
            $categories[$item['category']][] = $item['title'].' • '.$availability;
        }

        return json_encode($categories, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
