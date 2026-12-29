@props(['title', 'description', 'seo', 'crumb' => 'Карты'])

<x-layout :seo="$seo" :title="$title" :description="$description" entry="resources/css/cards.css"
    :indexable="!request()->has('verification')" :crumb="$crumb"
    :parents="request()->routeIs('cards.show') ? [route('cards.index') => 'Карты'] : []">
    <main class="card-directory wrap" id="main" tabindex="-1">
        {{ $slot }}
    </main>
</x-layout>
