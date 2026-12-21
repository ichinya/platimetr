@props(['title', 'description', 'entry'])

<x-layout :title="$title" :description="$description" :entry="$entry">
    <header class="site-header">
        <x-brand />
        <nav class="find-nav" aria-label="Главная навигация">
            <a class="home-link" href="{{ route('cards.index') }}">Карты</a>
            <a class="home-link" href="{{ route('home') }}">На главную</a>
        </nav>
    </header>

    {{ $slot }}

    <footer class="site-footer">Интерактивный макет · сравнение по историческим условиям</footer>
</x-layout>
