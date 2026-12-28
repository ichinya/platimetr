@php
    $isAltyn = $parser instanceof \App\Parsers\Cards\Altyn;
    $isAltynRules = $parser instanceof \App\Parsers\Cards\AltynRules;
    $isZarub = $parser instanceof \App\Parsers\Cards\Zarub;
    $cardTitle = $parser instanceof \App\Parsers\Support\CardTerms ? str($parser->name())->before(' · ')->toString() : null;
    $isCbr = $parser instanceof \App\Parsers\Rates\CbrUsdRate;
    $isBoloto = $parser instanceof \App\Parsers\Merchants\BolotoStore;
    $isManualPricing = $parser instanceof \App\Parsers\Support\ManualPricing;
    $store = $parser instanceof \App\Parsers\Contracts\MerchantParser ? ($stores[$parser->productSlug()] ?? null) : null;
    $run = $lastRuns->get($key);
    $stats = $summary->get($key);
    $status = $run?->status ?? 'new';
    $sync = session('catalog_sync', [])[$key] ?? ($run?->catalog_sync ? json_decode($run->catalog_sync, true) : null);
@endphp
<div class="head">
    <div>
        @if ($grouped)
            <h3>{{ str($parser->name())->after($groupTitle.' · ')->ucfirst() }}</h3>
        @else
            <h2>{{ $parser->name() }}</h2>
        @endif
        <small>{{ $key }} · {{ parse_url($parser->sourceUrl(), PHP_URL_HOST) }}</small>
    </div>
    <span class="badge-status {{ $status }}">{{ $statuses[$status] }}</span>
</div>
<dl>
    @unless ($grouped)
        <div>
            <dt>{{ $store ? 'Посредник' : ($isCbr ? 'Курсы к рублю' : (($isAltyn || $isAltynRules || $isZarub || $cardTitle !== null) ? 'Карта' : 'Сервис')) }}</dt>
            <dd>
                @if ($isCbr)
                    USD / RUB
                    @if (count($exchangeRates) > 1)
                        <small>{{ implode(', ', array_diff(array_keys($exchangeRates), ['USD'])) }}</small>
                    @endif
                @elseif ($store)
                    {{ $store['name'] }} · {{ parse_url($store['source'], PHP_URL_HOST) }}
                @elseif ($isAltyn || $isAltynRules)
                    Алтын · виртуальная USD
                @elseif ($cardTitle !== null)
                    @if (in_array($slug, array_column($cardPlans, 'service'), true))
                        <a href="{{ route('cards.show', $slug) }}">{{ $cardTitle }}</a>
                    @else
                        {{ $cardTitle }} <small>Тариф пока не опубликован</small>
                    @endif
                @elseif ($isZarub && in_array($parser->productSlug(), array_column($cardPlans, 'service'), true))
                    <a href="{{ route('cards.show', $parser->productSlug()) }}">Zarub · тарифы карт</a>
                @elseif ($isZarub)
                    Zarub · тарифы карт <small>Тариф пока не опубликован</small>
                @elseif ($service)
                    <a href="{{ $productResource->getFormPageUrl($service->id) }}">{{ $service->name }}</a>
                @else
                    {{ $parser->productSlug() }} <small>Не найден в каталоге</small>
                @endif
            </dd>
        </div>
    @endunless
    <div>
        <dt>{{ $isManualPricing ? 'Последний запуск' : 'Последняя проверка' }}</dt>
        <dd>{{ $time($run?->checked_at) }}
            @if ($run && $run->record_count !== null)
                <small>Получено записей — {{ $run->record_count }}</small>
            @endif
        </dd>
    </div>
    <div>
        <dt>Последняя успешная</dt>
        <dd>{{ $time($stats?->succeeded_at) }}</dd>
    </div>
    @if (! $parser instanceof \App\Parsers\Contracts\LocalParser)
        <div>
            <dt>Последний ответ сайта с данными</dt>
            <dd>{{ $time($stats?->online_at) }}
                @if (! $stats?->online_at || \Illuminate\Support\Carbon::parse($stats->online_at)->lt(now()->subDays(2)))
                    <small class="issue">За последние двое суток нет подтверждения от сайта.</small>
                @endif
            </dd>
        </div>
    @endif
    <div>
        <dt>Изменение данных</dt>
        <dd>{{ $stats?->changed_at ? $time($stats->changed_at) : ($stats?->baseline_at ? 'Изменений не было' : '—') }}
            @if ($stats?->baseline_at)
                <small>Первый снимок · {{ $time($stats->baseline_at) }}</small>
            @endif
        </dd>
    </div>
</dl>
@if (isset($groupResult['busy'][$key]))
    <p class="issue" role="status">{{ $groupResult['busy'][$key] }}</p>
@endif
@if ($run?->fallback_reason)
    <p class="hint source-note">
        {{ $run->fallback_reason }}
        @if ($run->snapshot_on)
            Резервный снимок от {{ \Illuminate\Support\Carbon::parse($run->snapshot_on)->format('d.m.Y') }}.
        @else
            {{ $run->error ? 'Не удалось проверить и резервный источник' : 'Цены получены с резервной страницы' }}
        @endif
        <a href="{{ $run->source_url }}" target="_blank" rel="noopener noreferrer">{{ parse_url($run->source_url, PHP_URL_HOST) }} ↗</a>
    </p>
@endif
@if ($run?->error)
    <p class="issue" role="alert">{{ $run->error }}</p>
@endif
@if ($sync)
    <p class="{{ $sync['error'] ? 'issue' : 'sync-result' }}" role="status">{{ $sync['message'] }}</p>
@endif
@if ($isCbr && isset($exchangeRates['USD']))
    <p class="hint source-note">
        <a href="{{ $altynRate['url'] ?? $parser->sourceUrl() }}" target="_blank" rel="noopener noreferrer">ЦБ РФ с {{ $exchangeRates['USD']['effective_on'] }} ↗</a>
        {{ number_format($exchangeRates['USD']['rub_ten_thousandths'] / 10000, 4, ',', ' ') }} ₽/$.
        <br>Примерные курсы карт ·
        @foreach ($cardPlans as $card)
            @if ($card['featured'] && isset($card['rateSourceUrl']))
                <a href="{{ route('cards.show', $card['service']) }}">{{ $card['provider'] }}</a>
                <strong>≈ {{ number_format($card['rate'], 2, ',', ' ') }} ₽/$</strong>.
            @endif
        @endforeach
    </p>
@elseif ($isAltyn && $altynRate)
    <p class="hint source-note">
        <a href="{{ $altynRate['url'] }}" target="_blank" rel="noopener noreferrer">ЦБ РФ с {{ $altynRate['effective_on'] }} ↗</a>
        {{ number_format($altynRate['cbr_units'] / 10000, 4, ',', ' ') }} ₽/$.
        Примерный курс Алтына <strong>≈ {{ number_format($altynRate['kopecks'] / 100, 2, ',', ' ') }} ₽/$</strong>.
        Фактический курс оплаты указан в кошельке.
    </p>
@endif
@if ($isAltynRules && $altynRules)
    @php
        $rules = $altynRules['terms'];
    @endphp
    <details class="card-terms" @if ($selected === $parser) open @endif>
        <summary>Приложение № 1 · последняя успешная проверка {{ $altynRules['checked_on'] }}</summary>
        <dl>
            <div>
                <dt>Пробный период · 9.2</dt>
                <dd>{{ $rules->freeTrial ? 'Поддерживается' : 'Не поддерживается' }}</dd>
            </div>
            <div>
                <dt>Авторизация на 0 $ · 9.2</dt>
                <dd>{{ $rules->zeroAuthorization ? 'Поддерживается' : 'Запрос отклоняется' }}</dd>
            </div>
            @if ($rules->reissuePaidUnlessIncluded)
                <div>
                    <dt>Перевыпуск · 4.3</dt>
                    <dd>Отдельная плата, если не включён в тариф</dd>
                </div>
            @endif
            @if ($rules->issuerCanChangeLimits)
                <div>
                    <dt>Лимиты · 5.1</dt>
                    <dd>Эмитент может изменить</dd>
                </div>
            @endif
            @if ($rules->rubUsdSetByService)
                <div>
                    <dt>Курс RUB → USD · 8.4</dt>
                    <dd>Устанавливает Алтын</dd>
                </div>
            @endif
        </dl>
        <a href="{{ route('cards.show', 'altyn') }}">Страница Алтына на сайте →</a>
    </details>
@endif
@if ($isAltyn && $altynCard)
    @php
        $terms = $altynCard['terms'];
        $decimal = static fn (int $value): string => number_format($value / 100, $value % 100 ? 2 : 0, ',', ' ');
        $fx = $terms['third_currency'];
    @endphp
    @if ($terms['comparison']['domains_agree'] ?? false)
        <p class="hint">Условия на сайте за {{ $altynCard['checked_on'] }} сверены по картам и FAQ на altyn.one и altyn.in.</p>
    @endif
    @if ($terms['article_limits']['agree'] ?? false)
        <p class="hint">Лимиты в статье и на страницах карты совпадают.</p>
    @elseif ($terms['article_limits']['verified'] ?? false)
        <p class="issue">
            Расхождение лимитов. Страницы карт — {{ number_format($terms['limits']['per_payment_usd'], 0, ',', ' ') }} USD за операцию,
            {{ $terms['limits']['per_day_usd'] === null ? 'без суточного и месячного лимита' : number_format($terms['limits']['per_day_usd'], 0, ',', ' ').' USD в сутки' }}.
            <a href="{{ $parser::ARTICLE }}" target="_blank" rel="noopener noreferrer">Статья Алтына ↗</a> —
            {{ number_format($terms['article_limits']['per_payment_usd'], 0, ',', ' ') }} USD за операцию,
            {{ $terms['article_limits']['per_day_usd'] === null ? 'без суточного и месячного лимита' : number_format($terms['article_limits']['per_day_usd'], 0, ',', ' ').' USD в сутки' }}.
        </p>
    @elseif (isset($terms['article_limits']))
        <p class="issue">Не удалось сверить лимиты со статьёй Алтына. Проверьте текст статьи.</p>
    @endif
    <details class="card-terms" @if ($selected === $parser) open @endif>
        <summary>Выпуск {{ $decimal($terms['issue']['kopecks']) }} ₽ · оплата {{ $decimal($terms['purchase']['bps']) }}% · условия на {{ $altynCard['checked_on'] }}</summary>
        <dl>
            <div>
                <dt>Страна выпуска</dt>
                <dd>{{ $terms['card']['country'] }}</dd>
            </div>
            <div>
                <dt>Баланс / карта</dt>
                <dd>RUB / USD</dd>
            </div>
            @isset($terms['verification']['methods'])
                <div>
                    <dt>Подтверждение личности</dt>
                    <dd>{{ implode(' · ', $terms['verification']['methods']) }}</dd>
                </div>
            @endisset
            @isset($terms['rub_card']['issuer'])
                <div>
                    <dt>Эмитент карты RUB</dt>
                    <dd>{{ $terms['rub_card']['issuer'] }} {{ $terms['rub_card']['network'] ? '· '.$terms['rub_card']['network'] : '' }}</dd>
                </div>
            @endisset
            <div>
                <dt>Эмитент карты USD</dt>
                <dd>{{ $terms['card']['issuer'] ?? 'Не указан в FAQ' }}</dd>
            </div>
            @isset($terms['topup']['methods'])
                <div>
                    <dt>Способы пополнения</dt>
                    <dd>{{ implode(', ', $terms['topup']['methods']) }}</dd>
                </div>
            @endisset
            @isset($terms['wallet_bank'])
                <div>
                    <dt>Банк кошелька</dt>
                    <dd>{{ $terms['wallet_bank']['name'] }} · №{{ $terms['wallet_bank']['license'] }}</dd>
                </div>
            @endisset
            @isset($terms['card']['billing_path'])
                <div>
                    <dt>Платёжный адрес</dt>
                    <dd>{{ $terms['card']['billing_path'] }}</dd>
                </div>
            @endisset
            @if ($terms['card']['nfc'] ?? false)
                <div>
                    <dt>Оплата телефоном</dt>
                    <dd>NFC</dd>
                </div>
            @endif
            @isset($terms['card']['confirmation'])
                <div>
                    <dt>Коды подтверждения</dt>
                    <dd>{{ $terms['card']['confirmation'] }}</dd>
                </div>
            @endisset
            <div>
                <dt>Обслуживание</dt>
                <dd>{{ $decimal($terms['maintenance']['kopecks']) }} ₽</dd>
            </div>
            @foreach (['topup' => 'Пополнение кошелька', 'withdrawal' => 'Вывод себе', 'transfer' => 'Перевод другому', 'stablecoin_withdrawal' => 'Вывод в стейблкоинах'] as $fee => $label)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd>{{ $decimal($terms[$fee]['bps']) }}%{{ $fee === 'stablecoin_withdrawal' ? ' + комиссия сети' : '' }}</dd>
                </div>
            @endforeach
            <div>
                <dt>Лимит на операцию</dt>
                <dd>{{ number_format($terms['limits']['per_payment_usd'], 0, ',', ' ') }} USD</dd>
            </div>
            <div>
                <dt>Лимит в сутки</dt>
                <dd>{{ $terms['limits']['per_day_usd'] === null ? 'Без ограничений' : number_format($terms['limits']['per_day_usd'], 0, ',', ' ').' USD' }}</dd>
            </div>
            <div>
                <dt>Третья валюта</dt>
                <dd>{{ $decimal($fx['min_bps']) }}–{{ $decimal($fx['max_bps']) }}%<small>В среднем по FAQ {{ $decimal($fx['average_min_bps']) }}–{{ $decimal($fx['average_max_bps']) }}%</small></dd>
            </div>
        </dl>
        <a href="{{ route('cards.show', 'altyn') }}">Страница Алтына на сайте →</a>
        @if (!$altynRate)
            <p class="hint">До первой загрузки курса ЦБ используется исторический курс от 03.12.2026.</p>
        @endif
    </details>
@endif
@if ($store && $store['items'])
    <details class="card-terms">
        <summary>Связи с каталогом · {{ count($store['items']) }} предложений</summary>
        <p class="hint">Показаны опубликованные сервисы и тарифы. Услуги и аккаунты без подписки связаны только с сервисом.</p>
        <table>
            <thead><tr><th>Предложение</th><th>Сервис</th><th>Тариф</th></tr></thead>
            <tbody>
                @foreach ($store['items'] as $offer)
                    @foreach ($offer['links'] ?: [null] as $link)
                        <tr>
                            <td data-label="Предложение">
                                <a href="{{ $offer['path'] }}">{{ $offer['title'] }}</a>
                                @if ($offer['quote'] === null)
                                    <small>Нет в наличии</small>
                                @endif
                            </td>
                            <td data-label="Сервис">
                                @if ($link)
                                    <a href="{{ $link['productPath'] }}">{{ $link['product'] }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td data-label="Тариф">
                                @if (isset($link['planPath']))
                                    <a href="{{ $link['planPath'] }}">{{ $link['plan'] }}</a>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </details>
@endif
@if ($isManualPricing)
    <p class="hint">Цены внесены вручную на {{ \Illuminate\Support\Carbon::parse($parser::VERIFIED_ON)->format('d.m.Y') }}. При запуске используются данные из кода парсера без обращения к сайту.</p>
@elseif ($isBoloto)
    <p class="hint">Локальный снимок кнопок. Подключение Telegram и автоматическая проверка отключены.</p>
    <details class="card-terms">
        <summary>Обновить витрину «Болота»</summary>
        <form action="{{ route('parsers.check', ['key' => $key]) }}" method="POST">
            @csrf
            <label for="boloto-buttons">Подписи кнопок по категориям в JSON</label>
            <p class="hint">В поле verified_on укажите дату фактической проверки витрины в формате ГГГГ-ММ-ДД.</p>
            <p class="hint">Измените цены и остатки в списке. Сохраните все категории. Для отсутствующих товаров укажите «нет в наличии» вместо количества. Последнюю цену можно оставить. Персональные данные и ссылки на оплату не нужны.</p>
            <textarea id="boloto-buttons" name="buttons" rows="16" maxlength="262144" required spellcheck="false"
                      style="width:100%;font-family:monospace;padding:12px;background:transparent;color:inherit">{{ $parser->editableSnapshot() }}</textarea>
            <button type="submit">Разобрать и опубликовать</button>
        </form>
    </details>
@endif
<div class="actions">
    <a href="{{ route('moonshine.page', ['pageUri' => 'parsers', 'history' => $key]) }}#parser-history">Журнал проверок</a>
    @if ($isAltyn)
        <a href="{{ $parser->sourceUrl() }}" target="_blank" rel="noopener noreferrer">Карта .one ↗</a>
        <a href="{{ $parser->referenceUrl() }}" target="_blank" rel="noopener noreferrer">FAQ .one ↗</a>
        <a href="{{ $parser::SECONDARY_SOURCE }}" target="_blank" rel="noopener noreferrer">Карта .in ↗</a>
        <a href="{{ $parser::SECONDARY_REFERENCE }}" target="_blank" rel="noopener noreferrer">FAQ .in ↗</a>
        <a href="{{ $parser::ARTICLE }}" target="_blank" rel="noopener noreferrer">Статья о картах ↗</a>
    @elseif ($isZarub)
        <a href="{{ $parser->sourceUrl() }}#card-restrictions" target="_blank" rel="noopener noreferrer">Тарифы и ограничения ↗</a>
        <a href="{{ $parser->referenceUrl() }}" target="_blank" rel="noopener noreferrer">Виртуальная карта ↗</a>
    @elseif ($parser instanceof \App\Parsers\Contracts\HasJsonRequest)
        <a href="{{ $parser->catalogSource()['url'] }}" target="_blank" rel="noopener noreferrer">Страница тарифов ↗</a>
    @elseif ($parser instanceof \App\Parsers\Contracts\HasPricingReference)
        <a href="{{ $parser->sourceUrl() }}" target="_blank" rel="noopener noreferrer">Страница тарифов ↗</a>
        <a href="{{ $parser->referenceUrl() }}" target="_blank" rel="noopener noreferrer">{{ $cardTitle !== null ? 'Условия карты' : 'Цены в USD' }} ↗</a>
    @else
        <a href="{{ $parser->sourceUrl() }}" target="_blank" rel="noopener noreferrer">Открыть источник ↗</a>
    @endif
    @if ($parser instanceof \App\Parsers\Contracts\CatalogParser && $stats?->online_at)
        <form action="{{ route('parsers.sync', ['key' => $key]) }}" method="POST"
            onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Синхронизация…'">
            @csrf
            <button class="sync" type="submit" title="Применить данные от {{ $time($stats->online_at) }} без загрузки с сайта">Синхронизировать</button>
        </form>
    @endif
    @if ($store)
        <a href="{{ route('intermediaries.store', $parser->productSlug()) }}">Витрина на сайте →</a>
    @endif
    @unless ($isBoloto)
        <form action="{{ route('parsers.check', ['key' => $key]) }}" method="POST"
            onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Проверяем…'">
            @csrf
            <button type="submit">{{ $isManualPricing ? 'Применить встроенные тарифы' : 'Проверить сейчас' }}</button>
        </form>
    @endunless
</div>
