<x-card-layout
    title="Карты для зарубежных платежей"
    description="Сравните карты Алтына, Kartli, Zarub и Пипла по стоимости выпуска, курсу доллара, способам пополнения и поддержке Apple Pay и Google Pay."
>
    <div class="card-intro">
        <p class="eyebrow">СПОСОБЫ ОПЛАТЫ</p>
        <h1>Карты для зарубежных платежей</h1>
        <p>Выберите сервис, чтобы сравнить комиссии, узнать, как пополнить карту и где найти платёжный адрес.</p>
    </div>

    <div class="service-grid">
        @forelse ($services as $service)
            <a href="{{ route('cards.show', $service['slug']) }}" class="service-tile">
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
            <p>Пока нет опубликованных карт.</p>
        @endforelse
    </div>
    <div class="card-cta">
        <div>
            <h2>Сколько перевести на карту?</h2>
            <p>Учтём выпуск, пополнение и комиссии за покупки.</p>
        </div>
        <a class="button button-primary" href="{{ route('tools') }}#topup">Рассчитать пополнение</a>
    </div>
</x-card-layout>
