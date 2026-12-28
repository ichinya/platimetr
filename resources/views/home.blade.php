<x-layout
    title="Сравнение цен на зарубежные подписки"
    description="Выберите сервис и сравните оплату картой и через посредников. Платиметр покажет стоимость в рублях с учётом курса, налогов и комиссий."
    entry="resources/js/app.js"
>
    <main id="main" tabindex="-1"
          data-exchange-rates="{{ json_encode($exchangeRates, JSON_THROW_ON_ERROR) }}"
          data-card-plans="{{ json_encode($cardPlans, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-tax-regions="{{ json_encode($taxRegions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}">
        <section class="sky" aria-labelledby="hero-title">
            <div class="sky-art" aria-hidden="true">
                @foreach (['chatgpt', 'claude', 'suno', 'gemini'] as $slug)
                    <x-service-icon :slug="$slug" />
                @endforeach
                <i></i><i></i><i></i><i></i>
            </div>
            <div class="hero-copy wrap">
                <h1 id="hero-title">Нужная подписка.<br><span>Понятная цена.</span></h1>
                <p>Сравните стоимость оплаты зарубежных сервисов<br> с учётом курса, налогов и комиссий.</p>
                <form id="search-form" role="search" class="catalog-search" action="{{ route('find') }}" method="get"
                      data-url="{{ route('catalog.suggestions', [], false) }}">
                    <label class="sr-only" for="product-search">Что хотите оплатить?</label>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/>
                    </svg>
                    <input id="product-search" name="q" maxlength="100" placeholder="Что хотите оплатить?" autocomplete="off"
                           role="combobox" aria-controls="suggestions" aria-expanded="false" aria-autocomplete="list">
                    <button class="button button-primary" type="submit">Найти
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 12h16m-7-7 7 7-7 7"/>
                        </svg>
                    </button>
                    <div class="suggestions" id="suggestions" role="listbox" aria-label="Сервисы" hidden></div>
                </form>
            </div>
        </section>

        @if ($products->isNotEmpty())
            <section class="popular wrap" aria-labelledby="popular-title">
                <h2 id="popular-title">Популярные сервисы</h2>
                <div class="popular-grid">
                    @foreach ($products as $product)
                        <a class="product-tile" href="{{ route('catalog.plan', ['service' => $product->slug, 'invoice' => $product->has_plans ? null : 1]) }}">
                            <x-service-icon :slug="$product->slug" :mark="$product->mark" />
                            <svg class="tile-link" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M5 19 19 5M6 5h13v13"/>
                            </svg>
                            <strong>{{ $product->name }}</strong>
                            <span class="product-from">
                                @if ($product->monthly_cents)
                                    от ${{ number_format($product->monthly_cents / 100, $product->monthly_cents % 100 ? 2 : 0, ',', ' ') }} / мес.
                                @elseif ($product->has_plans)
                                    Смотреть тарифы
                                @else
                                    Рассчитать по счёту
                                @endif
                            </span>
                        </a>
                    @endforeach
                </div>
                <a class="all-services" href="{{ route('find') }}">Все сервисы
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                </a>
            </section>
        @endif

        <section class="guide wrap" id="how" aria-labelledby="how-title">
            <div class="guide-copy">
                <h2 id="how-title">Как это работает</h2>
                <ol>
                    <li><h3>Выберите подписку</h3><p>Найдите сервис и выберите тариф или введите сумму из счёта.</p></li>
                    <li><h3>Сравните варианты в рублях</h3><p>Посмотрите, сколько стоит оплата картой и через посредников. Если карта уже есть, отключите стоимость выпуска.</p></li>
                    <li><h3>Проверьте расчёт</h3><p>Откройте «Из чего сумма», чтобы увидеть курс, налог и комиссии для выбранного способа оплаты.</p></li>
                </ol>
            </div>
            @if ($featuredPlan)
                <article class="example-card" data-amount="{{ $featuredPlan->price_usd }}"
                         data-prices="{{ json_encode($featuredPlan->regional_prices, JSON_THROW_ON_ERROR) }}">
                    <div class="example-top">
                        <x-service-icon slug="claude" />
                        <div>
                            <p>Сравнение карт</p>
                            <h3>Claude {{ $featuredPlan->name }}</h3>
                        </div>
                        <span>На месяц</span>
                    </div>
                    <div class="example-rows"></div>
                    <div class="example-bottom">
                        <span>С учётом выпуска карты</span>
                        <a href="{{ route('catalog.plan', ['service' => 'claude', 'tariff' => $featuredPlan->slug]) }}">Все варианты →</a>
                    </div>
                </article>
            @endif
        </section>

        <section class="utilities wrap" aria-label="Дополнительные расчёты">
            <a href="{{ route('cards.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 10h20m-16 5h4"/></svg>
                <h3>Сравнить карты</h3><p>Выпуск, ограничения и тарифы</p>
            </a>
            <a href="{{ route('tools') }}#topup">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="3"/><path d="M8 7h8M8 12h.2M12 12h.2M16 12h.2M8 16.5h.2M12 16.5h.2M16 16.5h.2"/></svg>
                <h3>Рассчитать пополнение</h3><p>Сколько перевести с учётом комиссий</p>
            </a>
            <a href="{{ route('tools') }}#travel">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 3-6 18-4-8-8-4L21 3ZM11 13 21 3"/></svg>
                <h3>Подобрать карту в поездку</h3><p>Страна, срок и оплата телефоном</p>
            </a>
        </section>

        @if ($faqs->isNotEmpty())
            <section class="faq wrap" aria-labelledby="faq-title">
                <h2 id="faq-title">Частые вопросы</h2>
                <div>
                    @foreach ($faqs as $faq)
                        <details>
                            <summary>{{ $faq->question }}</summary>
                            <p>{{ $faq->answer }}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif
    </main>
</x-layout>
