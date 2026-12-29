@props(['parents', 'current'])

<nav class="wrap breadcrumbs" aria-label="Путь по сайту">
    <ol itemscope itemtype="https://schema.org/BreadcrumbList">
        @foreach ([route('home') => 'Главная'] + $parents as $url => $name)
            <li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                <a itemprop="item" href="{{ $url }}"><span itemprop="name">{{ $name }}</span></a>
                <meta itemprop="position" content="{{ $loop->iteration }}">
            </li>
        @endforeach
        <li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem" aria-current="page">
            <span itemprop="name">{{ $current }}</span>
            <meta itemprop="position" content="{{ count($parents) + 2 }}">
        </li>
    </ol>
</nav>
