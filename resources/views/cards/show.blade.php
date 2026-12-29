<x-card-layout :seo="$seo" :title="$service['name'].' — тарифы, курс и пополнение карты'" :description="$service['description']" :crumb="$service['name']">
    <nav class="card-crumbs" aria-label="Навигация по картам">
        <a href="{{ route('cards.index', ['verification' => $verification]) }}">← Все карты</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $service['name'] }}</span>
    </nav>

    @if ($noMatchingPlans)
        <section class="card-intro">
            <h1>{{ $seo->heading ?? $service['name'] }}</h1>
            <x-card-verification-filter :verification="$verification" :service="$service['slug']" />
            <p>Нет карт с выбранным условием.</p>
        </section>
    @else
    <section class="service-hero" aria-labelledby="service-name">
        <div class="service-info">
            <p class="service-check">{{ $service['checked'] }}</p>
            <h1 id="service-name">{{ $seo->heading ?? 'Карты '.$service['name'] }}</h1>
            <p>{{ $service['description'] }}</p>
            <a class="profile-link" href="{{ route('profiles.provider', $service['slug']) }}">О провайдере {{ $service['name'] }} →</a>
            <div class="hero-figures">
                <div>
                    <span>Страна выпуска</span>
                    <strong>{{ $service['country'] }}</strong>
                </div>
                <div>
                    <span>{{ $service['rate_heading'] ?? 'Курс для расчёта' }}</span>
                    <strong>{{ $service['rate'] }}</strong>
                    <small>{{ $service['rate_label'] }}</small>
                </div>
            </div>
            @isset($service['verification_label'])
                <div class="card-verification">
                    <span>Верификация</span>
                    <strong>{{ $service['verification_label'] }}</strong>
                    @isset($service['verification_note'])
                        <p>{{ $service['verification_note'] }}</p>
                    @endisset
                </div>
            @endisset
            @if (config('affiliates.'.$service['slug']))
                <div class="card-actions">
                    <x-affiliate-link :slug="$service['slug']" class="button button-primary">Перейти в {{ $service['name'] }}</x-affiliate-link>
                    <x-affiliate-link :slug="$service['slug'].'-telegram'" class="affiliate-link">Открыть в Telegram</x-affiliate-link>
                    <x-affiliate-link :slug="$service['slug'].'-max'" class="affiliate-link">Открыть в MAX</x-affiliate-link>
                </div>
            @endif
        </div>
        <div class="hero-art"><x-card-art :service="$service" /></div>
    </section>

    <div class="service-body">
        <div class="service-terms">
            <section class="service-section">
                <h2>{{ count($service['plans']) > 1 ? 'Сравнение тарифов' : 'Стоимость карты' }}</h2>
                @if ($service['mixed_verification'])
                    <x-card-verification-filter :verification="$verification" :service="$service['slug']" />
                @endif
                <div class="plan-list {{ count($service['plans']) > 1 ? 'plan-list-multiple' : '' }}">
                    @foreach ($service['plans'] as $plan)
                        <article id="{{ $plan['id'] }}" class="plan-panel">
                            <h3><a class="profile-link" href="{{ App\Domains\Seo\PublicPages::cardPath($service['slug'], $plan['id']) }}">{{ $plan['name'] }} →</a></h3>
                            <div class="plan-price"><strong>{{ $plan['issue'] }}</strong> за выпуск</div>
                            <dl class="term-list">
                                @foreach ($plan['rows'] as $label => $value)
                                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                                @endforeach
                            </dl>
                        </article>
                    @endforeach
                </div>
                @if ($service['slug'] !== 'altyn' || $service['plans'][0]['wallet'])
                    <p class="card-note">{{ $service['wallet_note'] }}</p>
                @endif
            </section>

            @if ($service['slug'] === 'altyn')
                <section class="service-section">
                    <h2>Подписки и привязка карты</h2>
                    @if ($service['rules'])
                        @php($rules = $service['rules']['terms'])
                        <dl class="term-list">
                            <div><dt>Бесплатный пробный период</dt><dd>{{ $rules->freeTrial ? 'Поддерживается' : 'Не поддерживается' }}</dd></div>
                            <div><dt>Проверка карты на 0 $</dt><dd>{{ $rules->zeroAuthorization ? 'Поддерживается' : 'Запрос отклоняется' }}</dd></div>
                            @if ($rules->reissuePaidUnlessIncluded)
                                <div><dt>Перевыпуск</dt><dd>Оплачивается отдельно, если тариф не предусматривает иное.</dd></div>
                            @endif
                        </dl>
                        <p class="card-note">
                            @if (! $rules->zeroAuthorization)
                                Даже при платной подписке сервис может сначала проверить карту без списания. В таком случае привязка не пройдёт.
                            @endif
                            <a href="{{ $service['sources']['Правила сервиса'] }}" target="_blank" rel="sponsored noopener noreferrer">Правила Алтына, приложение № 1, п. 4.3 и 9.2 ↗</a>
                            Проверено {{ $service['rules']['checked_on'] }}.
                        </p>
                    @else
                        <p>Условия пробного периода и проверки на 0 $ пока не подтверждены.</p>
                    @endif
                </section>
            @endif

            <section class="service-section">
                <h2>Пополнение и комиссии</h2>
                <dl class="term-list">
                    @forelse ($service['details'] as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @empty
                        <div><dt>Данные появятся после первой успешной проверки.</dt></div>
                    @endforelse
                    @isset($service['limits'])
                        <div><dt>По странице карты</dt><dd>{{ $service['limits'] }}</dd></div>
                        @isset($service['article_limit'])
                            <div><dt>По статье Алтына о картах</dt><dd>{{ $service['article_limit'] }}</dd></div>
                        @endisset
                    @endisset
                </dl>
                @isset($service['article_limit'])
                    <aside class="card-warning">
                        <strong>Источники указывают разные лимиты</strong>
                        <p>Перед крупной покупкой откройте «Карты» → «Тарифы и лимиты». В кошельке одной из виртуальных карт 19.12.2026 отображалось 16 000 $ на операцию без ограничений за сутки и месяц.</p>
                    </aside>
                @endisset
            </section>

            @isset($service['card_restrictions'])
                @php($restrictions = $service['card_restrictions'])
                <section class="service-section" id="restrictions">
                    <h2>Ограничения карты</h2>
                    @isset($service['virtual_rules'])
                        <dl class="term-list">
                            <div><dt>Виртуальная Visa</dt><dd>Для оплаты в интернете</dd></div>
                            <div><dt>Оплата на кассе</dt><dd>{{ $service['virtual_rules']['in_store'] ? 'Да' : 'Нет' }}</dd></div>
                            <div><dt>Снятие наличных</dt><dd>{{ $service['virtual_rules']['cash_withdrawal'] ? 'Да' : 'Нет' }}</dd></div>
                        </dl>
                        <p class="card-note">Возможность оплатить подписку зависит от сервиса и региона аккаунта.</p>
                    @endisset

                    @if ($restrictions['cards'])
                        <p class="card-note">
                            У карт <strong>{{ implode(' и ', $restrictions['cards']) }}</strong> есть ограничения по странам и категориям продавцов.
                            @unless (isset($restrictions['cards']['virtual']))
                                Для виртуальной Visa эти списки не подтверждены.
                            @endunless
                        </p>
                        <details class="consent-details">
                            <summary>Оплата на кассе недоступна · {{ count($restrictions['blocked_countries']) }}</summary>
                            <p>{{ implode(', ', $restrictions['blocked_countries']) }}.</p>
                        </details>
                        <details class="consent-details">
                            <summary>Возможна проверка на кассе · {{ count($restrictions['conditional_countries']) }}</summary>
                            <p>Банк может отклонить платёж или запросить документы, например вид на жительство.</p>
                            <p>{{ implode(', ', $restrictions['conditional_countries']) }}.</p>
                        </details>
                        <details class="consent-details">
                            <summary>Заблокированные категории продавцов (MCC) · {{ count($restrictions['blocked_mcc']) }}</summary>
                            @foreach ($restrictions['blocked_mcc'] as $category)
                                <p><strong>{{ $category['code'] }}</strong> · {{ $category['name'] }}</p>
                            @endforeach
                        </details>
                    @endif
                </section>
            @endisset

            @isset($service['gosuslugi_consent'])
                @php($consent = $service['gosuslugi_consent'])
                <section class="service-section" id="verification">
                    <h2>Подтверждение личности</h2>
                    <dl class="term-list">
                        @isset($service['verification']['methods'])
                            <div>
                                <dt>{{ ($service['verification']['required'] ?? false) ? 'Обязательная верификация' : 'Способы проверки' }}</dt>
                                <dd>{{ implode(' или ', $service['verification']['methods']) }}</dd>
                            </div>
                        @endisset
                        <div><dt>Кто запрашивает согласие на Госуслугах</dt><dd>{{ $consent['requester'] }}</dd></div>
                        <div><dt>Цель запроса</dt><dd>{{ $consent['purpose'] }}</dd></div>
                    </dl>
                    <p class="card-note">При проверке через Госуслуги банк запрашивает согласие на передачу и обработку данных. Здесь приведён пример за {{ $consent['observed'] }} года. Проверьте получателя, перечень данных и срок в своей форме.</p>
                    <details class="consent-details">
                        <summary>Какие данные запрашивает банк и кто их обрабатывает</summary>
                        <p>В примере перечислены ФИО, пол, дата и место рождения, регистрация, данные текущего и прежних документов, ИНН, СНИЛС, телефон и электронная почта.</p>
                        <p>В поле об обработке данных по поручению указано {{ $consent['processor'] }}. Это <a href="{{ $service['sources']['Смена названия банка (PDF)'] }}" target="_blank" rel="noopener noreferrer">прежнее название банка «Пэйджин» (PDF) ↗</a>.</p>
                    </details>
                </section>
            @endisset

            <section class="service-section">
                <h2>Банк и платёжный адрес</h2>
                <dl class="term-list">
                    <div><dt>Страна выпуска</dt><dd>{{ $service['country'] }}</dd></div>
                    <div><dt>{{ $service['slug'] === 'altyn' ? 'Эмитент карты USD' : 'Банк-эмитент карты' }}</dt><dd>{{ $service['bank'] }}</dd></div>
                    @isset($service['rub_card'])
                        <div><dt>Эмитент карты RUB</dt><dd>{{ $service['rub_card']['issuer'] }} {{ $service['rub_card']['network'] ? '· '.$service['rub_card']['network'] : '' }}</dd></div>
                    @endisset
                    @isset($service['wallet_bank'])
                        <div><dt>Банк кошелька</dt><dd>{{ $service['wallet_bank'] }}</dd></div>
                    @endisset
                    <div><dt>Платёжный адрес (Billing address)</dt><dd>{{ $service['billing'] }}</dd></div>
                    @isset($service['confirmation'])
                        <div><dt>Коды подтверждения</dt><dd>{{ $service['confirmation'] }}</dd></div>
                    @endisset
                </dl>
            </section>
        </div>

        <aside class="service-sidebar">
            <section class="rate-panel">
                <h2>Какой курс учтён</h2>
                <p>{{ $service['rate_note'] }}</p>
                <a class="button button-primary" href="{{ route('tools', ['verification' => $verification]) }}#topup">Сравнить пополнение</a>
            </section>
            <section class="source-panel">
                <h2>Источники</h2>
                @if ($service['slug'] === 'altyn')
                    <p>
                        @if ($service['compared'])
                            Тарифы на страницах карты и в FAQ совпали на обоих доменах. Правила проверяем отдельно.
                        @endif
                        Адрес банка и инструкции по привязке сверены вручную 19.12.2026.
                    </p>
                @elseif (isset($service['source_note']))
                    <p>{{ $service['source_note'] }}</p>
                @else
                    <p>{{ $service['checked'] }}. Автоматической проверки пока нет.</p>
                @endif
                @foreach ($service['sources'] as $title => $url)
                    <a href="{{ $url }}" rel="{{ str($url)->contains(['?altyn=', '&altyn=']) ? 'sponsored ' : '' }}noopener noreferrer" target="_blank">{{ $title }} <span aria-hidden="true">↗</span></a>
                @endforeach
            </section>
        </aside>
    </div>

    @endif

    @if (count($services) > 1)
        <nav class="other-services" aria-label="Другие сервисы">
            <h2>Другие сервисы</h2>
            @foreach ($services as $other)
                @if ($other['slug'] !== $service['slug'])
                    <a href="{{ route('cards.show', ['service' => $other['slug'], 'verification' => $verification]) }}">{{ $other['name'] }} →</a>
                @endif
            @endforeach
        </nav>
    @endif
</x-card-layout>
