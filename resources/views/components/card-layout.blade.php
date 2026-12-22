@props(['title', 'description'])

<x-layout :title="$title" :description="$description" entry="resources/css/cards.css">
    <main class="card-directory wrap" id="main" tabindex="-1">
        {{ $slot }}
    </main>
</x-layout>
