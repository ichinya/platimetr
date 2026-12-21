<x-layout
    title="Сравни оплату — нужная подписка, понятная цена"
    description="Найдите, где купить нужную подписку. Сравните магазины и оплату зарубежной картой с учётом комиссий и выпуска."
    entry="resources/js/app.js"
>
    <header class="site-header wrap">
        <x-brand />
        <nav aria-label="Главная навигация">
            <a href="#how">Как это работает</a>
            <a href="{{ route('cards.index') }}">Карты</a>
            <a class="nav-tools" href="{{ route('tools') }}#home" aria-label="Калькуляторы">
                <span>Калькуляторы</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <rect x="5" y="2" width="14" height="20" rx="3" />
                    <path d="M8 6h8M8 11h2m4 0h2m-8 4h2m4 0h2m-8 4h2m4 0h2" />
                </svg>
            </a>
        </nav>
    </header>

    <main id="main" tabindex="-1"
          data-exchange-rates="{{ json_encode($exchangeRates, JSON_THROW_ON_ERROR) }}"
          data-card-plans="{{ json_encode($cardPlans, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-altyn="{{ json_encode($altynCard, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-altyn-rules="{{ json_encode($altynRules, JSON_THROW_ON_ERROR) }}"
          data-altyn-rate="{{ json_encode($altynRate, JSON_THROW_ON_ERROR) }}">
        <section class="hero wrap" aria-labelledby="hero-title">
            <div class="hero-copy">
                <p class="eyebrow">ПОДПИСКИ И СПОСОБЫ ОПЛАТЫ</p>
                <h1 id="hero-title">
                    Нужная подписка.
                    <br />
                    <span>Понятная цена.</span>
                </h1>
                <p class="hero-description">
                    Найдите, где купить подписку и как её оплатить. Сравним магазины и зарубежные карты — с учётом
                    комиссий.
                </p>
                <form id="search-form" role="search" class="search-form" action="{{ route('find') }}" method="get">
                    <label for="product-search">Что хотите оплатить?</label>
                    <div class="search-control">
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            aria-hidden="true"
                        >
                            <circle cx="10.5" cy="10.5" r="6.5" />
                            <path d="m16 16 5 5" />
                        </svg>
                        <input
                            id="product-search"
                            name="q"
                            maxlength="100"
                            pattern=".*\S.*"
                            placeholder="Например, Suno"
                            autocomplete="off"
                            required
                        />
                        <button class="button button-primary" type="submit">Найти</button>
                    </div>
                </form>
                @if ($products->isNotEmpty())
                    <nav class="quick-products" aria-label="Быстрый выбор сервиса">
                        @foreach ($products as $product)
                            <a href="{{ route('catalog.plan', ['service' => $product->slug]) }}">
                                <span @class(['product-mark', 'suno' => $product->slug === 'suno', 'claude' => $product->slug === 'claude', 'gpt' => $product->slug === 'chatgpt']) aria-hidden="true">{{ $product->mark }}</span>
                                {{ $product->name }}
                            </a>
                        @endforeach
                        <a href="{{ route('find') }}">Все сервисы →</a>
                    </nav>
                @endif
            </div>
            @if ($featuredPlan)
                <div class="hero-example">
                    <div class="example-backdrop" aria-hidden="true"></div>
                    <article class="example-card" aria-label="Сравнение способов оплаты Claude Max"
                             data-amount="{{ $featuredPlan->price_usd }}"
                             data-prices="{{ json_encode($featuredPlan->regional_prices, JSON_THROW_ON_ERROR) }}">
                        <div class="example-top">
                            <span class="example-icon" aria-hidden="true">✳</span>
                            <div>
                                <p>Сравнение карт</p>
                                <h2>Claude {{ $featuredPlan->name }}</h2>
                            </div>
                            <span class="example-period">1 месяц</span>
                        </div>
                        <p class="example-context">Первый месяц, если карты ещё нет</p>
                        <div class="example-rows"></div>
                        <div class="example-bottom">
                            <span>
                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                    aria-hidden="true"
                                >
                                    <path d="m6 12 4 4 8-8" />
                                </svg>
                                С выпуском карты
                            </span>
                            <a href="{{ route('catalog.plan', ['service' => 'claude', 'tariff' => $featuredPlan->slug]) }}">Все варианты</a>
                        </div>
                    </article>
                    <p class="example-caption">
                        Суммы ориентировочные. Налог зависит от адреса в счёте.
                    </p>
                </div>
            @endif
        </section>

        <section class="how-section" id="how" aria-labelledby="how-title">
            <div class="wrap">
                <div class="section-heading">
                    <p class="eyebrow">ВСЁ НАЧИНАЕТСЯ С ВАШЕЙ ЗАДАЧИ</p>
                    <h2 id="how-title">
                        От нужной подписки
                        <br />
                        до понятного расчёта.
                    </h2>
                </div>
                <div class="how-steps">
                    <article>
                        <span class="step-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                <circle cx="10" cy="10" r="6" />
                                <path d="m15 15 6 6" />
                            </svg>
                        </span>
                        <h3>Назовите сервис</h3>
                        <p>Suno, Claude или другую подписку, которую хотите оплатить.</p>
                    </article>
                    <article>
                        <span class="step-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                <rect x="3" y="4" width="18" height="16" rx="3" />
                                <path d="M3 9h18M7 15h4" />
                            </svg>
                        </span>
                        <h3>Укажите сумму</h3>
                        <p>Введите итог из счёта сервиса. Выпуск карты и комиссии добавим в расчёт.</p>
                    </article>
                    <article>
                        <span class="step-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                <path d="M5 3h14v18l-3-2-4 2-4-2-3 2V3Zm4 5h6m-6 4h6m-6 4h3" />
                            </svg>
                        </span>
                        <h3>Сравните полную стоимость</h3>
                        <p>
                            Увидите, сколько нужно сейчас и сколько — в следующий месяц. Подробности можно открыть
                            отдельно.
                        </p>
                    </article>
                </div>
            </div>
        </section>

        <section class="tasks-section wrap" aria-labelledby="tasks-title">
            <div class="tasks-heading">
                <h2 id="tasks-title">С чего начнём?</h2>
                <p>Выберите то, что нужно сейчас.</p>
            </div>
            <div class="task-grid">
                <a class="task-card task-main" href="{{ route('find') }}">
                    <span class="task-symbol" aria-hidden="true">✳</span>
                    <h3>Купить подписку</h3>
                    <p>Найти магазин или способ самостоятельной оплаты.</p>
                    <span class="task-link">Найти подписку</span>
                </a>
                <a class="task-card" href="{{ route('tools') }}#topup">
                    <span class="task-symbol" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                            <rect x="5" y="2" width="14" height="20" rx="3" />
                            <path d="M8 6h8M8 11h2m4 0h2m-8 4h2m4 0h2m-8 4h2m4 0h2" />
                        </svg>
                    </span>
                    <h3>Пополнить карту</h3>
                    <p>Узнать, сколько внести, чтобы хватило на нужный платёж.</p>
                    <span class="task-link">Рассчитать сумму</span>
                </a>
                <a class="task-card" href="{{ route('tools') }}#travel">
                    <span class="task-symbol" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                            <path d="m21 3-6 18-4-8-8-4L21 3ZM11 13 21 3" />
                        </svg>
                    </span>
                    <h3>Взять карту в поездку</h3>
                    <p>Подобрать вариант под страну, срок и оплату телефоном.</p>
                    <span class="task-link">Подобрать карту</span>
                </a>
            </div>
        </section>

        @if ($faqs->isNotEmpty())
            <section class="clarity-section wrap">
                <div class="clarity-copy">
                    <p class="eyebrow">МОЖНО ПОСМОТРЕТЬ ПОДРОБНЕЕ</p>
                    <h2>
                        У каждой суммы
                        <br />
                        есть объяснение.
                    </h2>
                    <p>
                        Раскройте расчёт и посмотрите, сколько стоит подписка, выпуск и комиссии. Источник и
                        неизвестные условия будут рядом.
                    </p>
                </div>
                <div class="faq-list">
                    @foreach ($faqs as $faq)
                        <details>
                            <summary>
                                {{ $faq->question }}
                                <span aria-hidden="true">+</span>
                            </summary>
                            <p>{{ $faq->answer }}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif
    </main>

    <footer class="site-footer wrap">
        <div class="footer-main">
            <x-brand />
            <a href="{{ route('tools') }}#home">Все калькуляторы</a>
        </div>
        <p>Интерактивный макет. Цены в примерах — справочные. Сервис не принимает платежи.</p>
    </footer>
</x-layout>
