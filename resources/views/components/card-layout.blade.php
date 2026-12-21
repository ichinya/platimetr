@props(['title', 'description'])

<x-layout :title="$title.' — Сравни оплату'" :description="$description" entry="resources/css/cards.css">
    <header class="site-header wrap">
        <x-brand />
        <nav aria-label="Главная навигация">
            <a href="{{ route('find') }}">Подобрать подписку</a>
            <a class="nav-tools" href="{{ route('tools') }}#topup">Калькулятор</a>
        </nav>
    </header>

    <main class="card-directory wrap" id="main" tabindex="-1">
        {{ $slot }}
    </main>

    <footer class="site-footer wrap">
        <div class="footer-main">
            <x-brand />
            <a href="{{ route('find') }}">Подобрать оплату →</a>
        </div>
        <p>Проверьте курс, комиссии и лимиты в приложении перед оплатой. Сервис не принимает платежи.</p>
    </footer>
</x-layout>
