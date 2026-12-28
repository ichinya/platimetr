<style>
    .parser-list { --border:color-mix(in srgb, currentColor 14%, transparent); --accent:#3158f5; --muted:color-mix(in srgb, currentColor 74%, transparent); }
    .parser-list .intro, .parser-list .head, .parser-list .actions, .parser-list form, .parser-list nav { display:flex; flex-wrap:wrap; align-items:center; gap:12px; }
    .parser-list .intro, .parser-list .head, .parser-list nav { justify-content:space-between; }
    .parser-list .intro, .parser-list small, .parser-list .hint { color:var(--muted); font-size:13px; }
    .parser-list article, .parser-list .log { border:1px solid var(--border); border-radius:16px; margin-top:18px; padding:22px; }
    .parser-list article { scroll-margin-top:90px; }
    .parser-list h2 { font-size:19px; line-height:1.35; font-weight:650; }
    .parser-list h3 { font-size:16px; line-height:1.4; font-weight:650; }
    .parser-list .group-heading ~ .parser-source { margin-top:20px; padding-top:18px; border-top:1px solid var(--border); }
    .parser-list .group-heading ~ .parser-source > dl { margin:16px 0; }
    .parser-list .group-heading ~ .parser-source .actions { padding-top:0; border-top:0; gap:12px 16px; }
    .parser-list .group-heading ~ .parser-source button { min-width:0; padding:8px 12px; color:inherit; border:1px solid var(--border); background:transparent; }
    .parser-list .group-heading ~ .parser-source button:hover { border-color:var(--accent); }
    .parser-list a { text-decoration:underline; text-underline-offset:3px; }
    .parser-list .head small { display:block; margin-top:4px; overflow-wrap:anywhere; }
    .parser-list .badge-status { display:inline-flex; align-items:center; background:color-mix(in srgb, var(--tone) 10%, transparent); border-radius:20px; font-size:13px; padding:6px 12px; gap:8px; width:max-content; --tone:#8792a6; }
    .parser-list .badge-status::before { content:''; width:8px; height:8px; border-radius:100%; background:var(--tone); }
    .parser-list .baseline, .parser-list .unchanged { --tone:#109266; }
    .parser-list .changed { --tone:var(--accent); }
    .parser-list .failed { --tone:#d14747; }
    .parser-list dl { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(185px,100%),1fr)); margin:22px 0; gap:15px; }
    .parser-list dt { font-size:13px; color:var(--muted); }
    .parser-list dd { font-weight:630; font-size:15px; font-variant-numeric:tabular-nums; margin-top:5px; }
    .parser-list dd small { display:block; font-size:12px; font-weight:400; }
    .parser-list .actions { padding-top:16px; border-top:1px solid var(--border); gap:18px; font-size:14px; }
    .parser-list .actions form:first-of-type { margin-left:auto; }
    .parser-list button.sync { background:transparent; color:inherit; border:1px solid var(--border); }
    .parser-list .sync-result { margin:0 0 16px; font-size:14px; }
    .parser-list button { background:var(--accent); color:#fff; font-weight:600; padding:10px 15px; border-radius:10px; cursor:pointer; min-width:170px; }
    .parser-list button:disabled { opacity:.75; cursor:progress; }
    .parser-list .hint, .parser-list nav { margin-top:12px; }
    .parser-list .source-note { margin:0 0 16px; }
    .parser-list .source-note a { white-space:nowrap; }
    .parser-list .sources a { display:block; }
    .parser-list .card-terms { margin:0 0 18px; }
    .parser-list .card-terms summary { cursor:pointer; font-weight:600; }
    .parser-list .issue { margin:12px 0; padding:12px; border-radius:10px; background:color-mix(in srgb, #d14747 9%, transparent); overflow-wrap:anywhere; }
    .parser-list table { width:100%; margin-top:14px; font-size:14px; }
    .parser-list th, .parser-list td { border-bottom:1px solid var(--border); padding:14px 8px; text-align:left; overflow-wrap:anywhere; }
    .parser-list th { color:var(--muted); font-weight:500; font-size:13px; }
    @media (max-width:760px) {
        .parser-list article, .parser-list .log { padding:16px; }
        .parser-list dl { grid-template-columns:1fr; }
        .parser-list .actions form, .parser-list .group-heading form, .parser-list button { width:100%; }
        .parser-list table, .parser-list tbody, .parser-list tr, .parser-list td { display:block; }
        .parser-list thead { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); }
        .parser-list tr { padding:10px 0; border-top:1px solid var(--border); }
        .parser-list td { display:flex; gap:10px; align-items:center; justify-content:space-between; padding:5px 0; border:none; text-align:right; }
        .parser-list td::before { content:attr(data-label); flex-shrink:0; color:var(--muted); font-size:13px; }
        .parser-list td:last-child { flex-wrap:wrap; }
    }
</style>
<div class="parser-list">
    <div class="intro">
        <p>Цены подписок обновляются в разделе <a href="{{ $plansUrl }}">«Тарифы»</a>. Новые тарифы публикуются сразу. Скрытые вручную остаются скрытыми. Условия карт поступают в калькулятор.</p>
        <span>Ежедневно в 08:00 · Екатеринбург (UTC+5)</span>
    </div>

    @foreach ($warnings as $warning)
        <p class="issue" role="alert">{{ $warning }}</p>
    @endforeach
    @if (session('parser_busy'))
        <p class="issue" role="status">{{ session('parser_busy') }}</p>
    @endif

    @forelse ($groups as $slug => $parsers)
        @php
            $service = $products->get($slug);
            $grouped = count($parsers) > 1;
            $groupTitle = $slug === 'altyn' ? 'Алтын' : ($service?->name ?? $slug);
            $groupResult = session('parser_group', [])[$slug] ?? null;
        @endphp
        <article id="parsers-{{ $slug }}">
            @if ($grouped)
                <div class="head group-heading">
                    <div>
                        <h2>{{ $groupTitle }}</h2>
                        @if ($slug === 'altyn')
                            <small>Виртуальная карта USD</small>
                        @elseif ($service)
                            <small><a href="{{ $productResource->getFormPageUrl($service->id) }}">Открыть в каталоге</a></small>
                        @else
                            <small>Не найден в каталоге</small>
                        @endif
                    </div>
                    <form action="{{ route('parsers.check-group', ['service' => $slug]) }}" method="POST"
                          onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Проверяем…'">
                        @csrf
                        <button type="submit">Проверить всё</button>
                    </form>
                </div>
            @endif
            @if ($groupResult)
                <p class="{{ $groupResult['failed'] || $groupResult['busy'] ? 'issue' : 'hint' }}" role="status">
                    Успешно проверено {{ $groupResult['successful'] }} из {{ count($parsers) }}.
                    @if ($groupResult['failed']) С ошибками — {{ $groupResult['failed'] }}. @endif
                    @if ($groupResult['busy']) Уже выполняются — {{ count($groupResult['busy']) }}. @endif
                </p>
            @endif
            @foreach ($parsers as $key => $parser)
                <section class="parser-source" id="source-{{ $key }}">
                    @include('moonshine.parser-source')
                </section>
            @endforeach
        </article>
    @empty
        <p class="hint">Парсеров пока нет. Добавьте класс с интерфейсом App\Parsers\Contracts\Parser в подходящую папку внутри app/Parsers.</p>
    @endforelse

    @if ($selected)
        <section class="log" id="parser-history">
            <div class="head">
                <h2>Журнал · {{ $selected->name() }}</h2>
                <a href="{{ route('moonshine.page', ['pageUri' => 'parsers']) }}">Скрыть журнал</a>
            </div>
            @if ($history->isEmpty())
                <p class="hint">Этот парсер ещё не запускали.</p>
            @else
                <table>
                    <thead>
                        <tr><th>Дата и время</th><th>Запуск</th><th>Источник</th><th>Результат</th><th>Записей</th><th>Подробности</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($history as $entry)
                            <tr>
                                <td data-label="Проверка">{{ $time($entry->checked_at) }}
                                    @if ($entry->snapshot_on)
                                        <small>Снимок от {{ \Illuminate\Support\Carbon::parse($entry->snapshot_on)->format('d.m.Y') }}</small>
                                    @endif
                                </td>
                                <td data-label="Запуск">{{ match ($entry->origin) { 'admin' => 'Админка', 'schedule' => 'По расписанию', default => 'Консоль' } }}</td>
                                <td data-label="Источник">
                                    @if ($entry->source_url)
                                        <div class="sources">
                                            <a href="{{ $entry->source_url }}" target="_blank" rel="noopener noreferrer">{{ parse_url($entry->source_url, PHP_URL_HOST) }}{{ $selected instanceof \App\Parsers\Cards\Altyn ? '/card/' : '' }}</a>
                                            @if ($entry->reference_url)
                                                <a href="{{ $entry->reference_url }}" target="_blank" rel="noopener noreferrer">{{ parse_url($entry->reference_url, PHP_URL_HOST) }}{{ $selected instanceof \App\Parsers\Cards\Altyn ? '/faq/' : '' }}</a>
                                            @endif
                                            @if ($selected instanceof \App\Parsers\Cards\Altyn && $entry->source_url === $selected::SOURCE && $entry->status !== 'failed')
                                                <a href="{{ $selected::SECONDARY_SOURCE }}" target="_blank" rel="noopener noreferrer">Сверка с altyn.in</a>
                                            @endif
                                        </div>
                                    @elseif ($selected instanceof \App\Parsers\Merchants\BolotoStore)
                                        Кнопки · локально
                                    @elseif ($selected instanceof \App\Parsers\Support\ManualPricing)
                                        {{ $entry->origin === 'cli' ? 'Локальная проверка' : 'Встроенные тарифы' }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td data-label="Результат"><span class="badge-status {{ $entry->status }}">{{ $statuses[$entry->status] }}</span></td>
                                <td data-label="Записей">{{ $entry->record_count ?? '—' }}</td>
                                <td data-label="Подробности">
                                    <div>
                                        @if ($entry->fallback_reason)
                                            <small>{{ $entry->fallback_reason }}</small>
                                        @endif
                                        @if ($entry->error)
                                            <div>{{ $entry->error }}</div>
                                        @elseif ($entry->changed_keys)
                                            <div>{{ implode(', ', json_decode($entry->changed_keys, true)) }}</div>
                                        @elseif (! $entry->fallback_reason && ! $entry->catalog_sync)
                                            —
                                        @endif
                                        @if ($entry->catalog_sync)
                                            <div>{{ json_decode($entry->catalog_sync, true)['message'] }}</div>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($history->hasPages())
                    <nav>
                        @if ($history->previousPageUrl())
                            <a href="{{ $history->previousPageUrl() }}#parser-history">← Новее</a>
                        @endif
                        @if ($history->nextPageUrl())
                            <a href="{{ $history->nextPageUrl() }}#parser-history">Старее →</a>
                        @endif
                    </nav>
                @endif
            @endif
        </section>
    @endif
</div>
