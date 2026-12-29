<style>
    .seo-pages { --line:color-mix(in srgb,currentColor 18%,transparent); display:grid; gap:24px; grid-template-columns:minmax(230px,1fr) minmax(0,2fr) }
    .seo-pages :is(form, label, section) { display:grid; gap:8px; align-content:start; min-width:0 }
    .seo-pages form { gap:20px }
    .seo-pages h2 { font-size:20px; font-weight:700 }
    .seo-pages :is(input:not([type=checkbox]),textarea) { padding:10px; background:transparent; color:inherit; border:1px solid var(--line); border-radius:8px; width:100% }
    .seo-pages .list { overflow:auto; max-height:66vh; border:1px solid var(--line); border-radius:10px }
    .seo-pages .list :is(a,label) { display:block; padding:10px 12px; overflow-wrap:anywhere; border-bottom:1px solid var(--line) }
    .seo-pages .list :is(a,label):hover, .seo-pages [aria-current] { background:#467af32b }
    .seo-pages [hidden] { display:none !important }
    .seo-pages small { display:block; opacity:.78 }
    .seo-pages fieldset { display:grid; gap:8px; margin-block:6px; border-left:3px solid var(--line); padding-left:14px }
    .seo-pages button { justify-self:start; background:#3158f5; color:white; padding:10px 20px; border-radius:8px }
    .seo-pages button[type=button] { background:transparent; color:inherit; border:1px solid var(--line) }
    .seo-pages [role=alert] { color:#dc4747 }
    .seo-pages [role=status] { color:#129875 }
    @media(max-width:850px) { .seo-pages {grid-template-columns:1fr} .seo-pages .list {max-height:225px} }
</style>
<div class="seo-pages">
    <section>
        <h2>Страницы сайта · {{ count($pages) }}</h2>
        <input type="search" aria-label="Найти страницу" placeholder="Поиск по названию или адресу">
        <div class="list">
            @foreach ($pages as $url => $label)
                <a href="{{ route('moonshine.page', ['pageUri' => 'seo-pages', 'path' => $url]) }}" @if ($url === $path) aria-current="page" @endif>
                    {{ $label }}<small>{{ $url }} · {{ $saved->has($url) ? 'Настроено' : 'Авто' }}</small>
                </a>
            @endforeach
        </div>
    </section>
    <form method="post" action="{{ route('seo-pages.update') }}">
        @csrf
        <input type="hidden" name="path" value="{{ $path }}">
        <section>
            <h2>{{ $pages[$path] }}</h2>
            <a href="{{ $path }}" target="_blank" rel="noopener">Открыть {{ $path }} ↗</a>
            <p>Оставьте поле пустым, чтобы использовать шаблон страницы. Название сайта добавится в конец Title автоматически.</p>
            @if (session('seo_saved'))<p role="status">Изменения сохранены.</p>@endif
            @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
        </section>
        <label>Заголовок в поиске (Title)
            <input name="title" maxlength="255" value="{{ old('title', $content->title) }}" placeholder="Автоматически">
        </label>
        <label>Описание (Description)
            <textarea name="description" rows="3" maxlength="1000" placeholder="Автоматически">{{ old('description', $content->description) }}</textarea>
        </label>
        <label>Заголовок страницы (H1)
            <input name="heading" maxlength="255" value="{{ old('heading', $content->heading) }}" placeholder="Автоматически">
        </label>
        <section>
            <h2>Разделы под основным содержимым</h2>
            <p>Текст без HTML. Для удаления раздела очистите оба поля.</p>
            @php($blocks = old('blocks', $content->blocks) ?: [[]])
            @foreach ($blocks as $block)
                <fieldset>
                    <label>Подзаголовок (H2)<input name="blocks[{{ $loop->index }}][heading]" maxlength="255" value="{{ $block['heading'] ?? '' }}"></label>
                    <label>Текст<textarea name="blocks[{{ $loop->index }}][text]" maxlength="10000" rows="4">{{ $block['text'] ?? '' }}</textarea></label>
                </fieldset>
            @endforeach
            <button type="button" @if (count($blocks) >= 12) hidden @endif>Добавить раздел</button>
        </section>
        <section>
            <h2>Частые вопросы · {{ $content->faqs->count() }}</h2>
            <p>В разделе «Вопросы и ответы» выберите страницу «{{ $pages[$path] }}».</p>
            <a href="{{ route('moonshine.resource.page', ['resourceUri' => 'faq-resource', 'pageUri' => 'faq-index-page']) }}" target="_blank" rel="noopener">Вопросы и ответы ↗</a>
        </section>
        <section>
            <h2>Связанные страницы</h2>
            <input type="search" aria-label="Найти связанную страницу" placeholder="Выберите до 12 страниц">
            <div class="list" style="max-height:240px">
                @foreach ($pages as $url => $label)
                    @continue($path === $url)
                    <label><input type="checkbox" name="related[]" value="{{ $url }}" @checked(in_array($url, old('related', array_keys($content->related)), true))>
                        {{ $label }} <small>{{ $url }}</small>
                    </label>
                @endforeach
            </div>
        </section>
        <button type="submit">Сохранить</button>
    </form>
</div>
<script>
    document.querySelectorAll('.seo-pages input[type=search]').forEach(input => {
        input.addEventListener('input', () => {
            const query = input.value.toLowerCase().trim();
            for (const row of input.nextElementSibling.children) row.hidden = !row.textContent.toLowerCase().includes(query);
        });
    });
    document.querySelector('.seo-pages button[type=button]').addEventListener('click', event => {
        const button = event.currentTarget;
        const index = button.parentElement.querySelectorAll('fieldset').length;
        const block = button.previousElementSibling.cloneNode(true);
        for (const field of block.querySelectorAll('input, textarea')) {
            field.name = field.name.replace(/\[\d+\]/, '[' + index + ']');
            field.value = '';
        }
        button.before(block);
        button.hidden = index >= 11;
        block.querySelector('input').focus();
    });
</script>
