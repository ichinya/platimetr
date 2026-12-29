<x-card-layout :seo="$seo"
    title="Карты для зарубежных платежей"
    description="Сравните карты Алтына, Kartli, Zarub и Пипла по стоимости выпуска, курсу доллара, способам пополнения и поддержке Apple Pay и Google Pay."
>
    <div class="card-intro">
        <p class="eyebrow">СПОСОБЫ ОПЛАТЫ</p>
        <h1>{{ $seo->heading ?? 'Карты для зарубежных платежей' }}</h1>
        <p>Выберите сервис, чтобы сравнить комиссии, узнать, как пополнить карту и где найти платёжный адрес.</p>
        <a class="profile-link" href="{{ route('profiles.providers') }}">Обзоры поставщиков →</a>
    </div>

    <x-card-verification-filter :verification="$verification" />
    <div class="service-grid">
        @forelse ($services as $service)
            <a href="{{ route('cards.show', ['service' => $service['slug'], 'verification' => $verification]) }}" class="service-tile">
                <div class="tile-heading">
                    <div class="tile-art"><x-card-art :service="$service" /></div>
                    <div>
                        <h2>{{ $service['name'] }}</h2>
                        <span>{{ $service['country'] === 'Не указана' ? 'Страна выпуска не указана' : $service['country'] }}</span>
                    </div>
                    <span class="tile-arrow" aria-hidden="true">→</span>
                </div>
                <div class="tile-numbers">
                    <div>
                        <span>{{ $service['rate_heading'] ?? 'Курс доллара' }}</span>
                        <strong>{{ $service['rate'] }}</strong>
                        <small>{{ $service['rate_label'] }}</small>
                    </div>
                    <div>
                        <span>Оплата телефоном</span>
                        <strong>{{ count($service['plans']) > 1 ? 'По тарифу' : $service['plans'][0]['rows']['Apple Pay и Google Pay'] }}</strong>
                        <small>Apple Pay и Google Pay</small>
                    </div>
                </div>
                @isset($service['verification_label'])
                    <div class="card-verification">
                        <span>Верификация</span>
                        <strong>{{ $service['verification_label'] }}</strong>
                    </div>
                @endisset
                <div class="tile-tariffs">
                    <div><span>Тариф</span><span>Выпуск</span><span>За покупку</span></div>
                    @foreach ($service['plans'] as $plan)
                        <div>
                            <b>{{ $plan['name'] }}</b><b>{{ $plan['issue'] }}</b><b>{{ $plan['purchase'] }}</b>
                        </div>
                    @endforeach
                </div>
                <div class="tile-foot">
                    <small>{{ $service['checked'] }}</small>
                    <b>Условия карты →</b>
                </div>
            </a>
        @empty
            <p>{{ $verification === null ? 'Пока нет опубликованных карт.' : 'Нет карт с выбранным условием.' }}</p>
        @endforelse
    </div>
    <div class="card-cta">
        <div>
            <h2>Сколько перевести на карту?</h2>
            <p>Учтём выпуск, пополнение и комиссии за покупки.</p>
        </div>
        <a class="button button-primary" href="{{ route('tools', ['verification' => $verification]) }}#topup">Рассчитать пополнение</a>
    </div>
</x-card-layout>
