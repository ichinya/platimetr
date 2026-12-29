@props(['content'])
@if ($content->hasSections())
    <div class="page-content wrap">
        @foreach ($content->blocks as $block)
            <section>
                <h2>{{ $block['heading'] }}</h2>
                <p>{{ $block['text'] }}</p>
            </section>
        @endforeach
        @if ($content->faqs->isNotEmpty())
            <section class="{{ request()->routeIs('home') ? 'faq' : 'page-questions' }}">
                <h2>Частые вопросы</h2>
                <div>
                    @foreach ($content->faqs as $faq)
                        <details>
                            <summary>{{ $faq->question }}</summary>
                            <p>{{ $faq->answer }}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif
        @if ($content->related)
            <nav aria-label="Связанные страницы">
                <h2>Смотрите также</h2>
                @foreach ($content->related as $url => $label)
                    <a class="profile-link" href="{{ $url }}">{{ $label }} →</a>
                @endforeach
            </nav>
        @endif
    </div>
@endif
