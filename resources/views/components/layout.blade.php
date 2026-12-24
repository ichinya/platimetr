@props(['title', 'description', 'entry'])

<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <meta name="description" content="{{ $description }}">
    <title>{{ $title }} — {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @fonts
    @vite($entry)
</head>
<body>
    <x-yandex-metrika />
    <a class="skip-link" href="#main">К содержимому</a>
    <header class="site-header">
        <div class="wrap header-inner">
            <x-brand />
            <nav aria-label="Главная навигация"><x-navigation /></nav>
            <a class="nav-tools" href="{{ route('tools') }}#home" aria-label="Калькуляторы">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                    <rect x="4" y="2" width="16" height="20" rx="3"/>
                    <path d="M8 7h8M8 12h.2M12 12h.2M16 12h.2M8 16.5h.2M12 16.5h.2M16 16.5h.2"/>
                </svg>
                <span>Калькуляторы</span>
            </a>
            <button class="menu-button" popovertarget="site-menu" aria-label="Открыть меню">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            </button>
            <nav id="site-menu" popover aria-label="Меню">
                <x-navigation />
                <a href="{{ route('tools') }}#home">Калькуляторы</a>
            </nav>
        </div>
    </header>

    {{ $slot }}

    <footer class="site-footer">
        <div class="wrap">
            <div class="footer-main">
                <x-brand />
                <nav aria-label="Внизу страницы">
                    <x-navigation />
                    <a href="{{ route('tools') }}#home">Калькуляторы</a>
                </nav>
            </div>
            <p>Платиметр сравнивает способы оплаты и не принимает платежи. Перед покупкой проверьте итоговую сумму у продавца.
                Мы можем получить вознаграждение за покупку по партнёрской ссылке. Это не влияет на порядок предложений.</p>
        </div>
    </footer>
    <script>
        document.getElementById('site-menu').addEventListener('click', event => {
            if (event.target.closest('a')) event.currentTarget.hidePopover();
        });
    </script>
</body>
</html>
