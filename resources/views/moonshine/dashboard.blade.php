<style>
    .overview { --accent: #3158f5; --line: color-mix(in srgb, currentColor 12%, transparent); }
    .overview .summary-links { display:grid; grid-template-columns: repeat(auto-fit, minmax(min(180px, 100%), 1fr)); gap: 16px; }
    .overview .summary-links a { display: grid; gap: 18px; font-size: 15px; color: inherit; border: 1px solid var(--line); border-radius: 16px; padding: 22px; background: color-mix(in srgb, var(--accent) 4%, transparent); }
    .overview .summary-links a:hover { border-color: var(--accent); }
    .overview .summary-links a:first-child, .overview .new-plan { background:var(--accent); color:white; }
    .overview .summary-links strong { font-size: 32px; line-height: 1; }
    .overview .summary-links span { display:flex; justify-content:space-between; }
    .overview section { margin-top: 32px; }
    .overview .recent { display:flex; gap: 16px; flex-wrap:wrap; align-items:center; justify-content:space-between; margin-bottom: 16px; }
    .overview h2 { font-weight: 650; font-size: 20px; }
    .overview .new-plan { font-weight: 600; padding: 11px 16px; border-radius: 10px; }
    .overview .plan-list { overflow-x:auto; }
    .overview table { width:100%; min-width:630px; text-align:left; }
    .overview td, .overview th { border-bottom:1px solid var(--line); padding:16px 10px; }
    .overview th { opacity:.75; font-size:13px; font-weight:500; }
    .overview td a { font-weight: 600; text-decoration: underline; text-underline-offset: 4px; }
    @media (max-width: 700px) {
        .overview .summary-links { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        .overview .summary-links a { padding: 14px; gap: 10px; font-size: 13px; }
        .overview .summary-links strong { font-size: 26px; }
        .overview .recent h2 { font-size: 17px; }
        .overview table, .overview tbody, .overview tr { display: block; min-width: 0; }
        .overview thead { position: absolute; clip-path: inset(50%); height: 1px; width: 1px; overflow: hidden; }
        .overview tr { border-top: 1px solid var(--line); padding-block: 10px; }
        .overview td { display: flex; gap: 14px; justify-content: space-between; border: 0; padding: 4px 0; text-align: right; overflow-wrap: anywhere; }
        .overview td:first-child { font-size: 16px; text-align: left; margin-bottom: 5px; }
        .overview td[data-label]::before { content: attr(data-label); opacity: .75; flex: none; }
    }
</style>
<div class="overview">
    <nav class="summary-links" aria-label="Разделы каталога">
        @foreach ($sections as [$label, $count, $url])
            <a href="{{ $url }}">
                <span>{{ $label }} <b aria-hidden="true">↗</b></span>
                <strong>{{ $count }}</strong>
            </a>
        @endforeach
    </nav>
    <section>
        <div class="recent">
            <h2>Последние изменения тарифов</h2>
            <a class="new-plan" href="{{ $planResource->getFormPageUrl() }}">+ Добавить тариф</a>
        </div>
        <div class="plan-list">
            <table>
                <thead>
                    <tr><th>Тариф</th><th>Цена, USD</th><th>Источник</th><th>Проверено</th><th>На сайте</th></tr>
                </thead>
                <tbody>
                    @forelse ($plans as $plan)
                        <tr>
                            <td><a href="{{ $planResource->getFormPageUrl($plan->id) }}">{{ $plan->product->name }} {{ $plan->name }}</a></td>
                            <td data-label="Цена, USD">{{ $plan->price_usd === null ? 'По счёту' : str_replace('.', ',', $plan->price_usd) }}</td>
                            <td data-label="Источник">{{ $plan->usdPrice()?->source->name }}</td>
                            <td data-label="Проверено">{{ $plan->usdPrice()?->verified_on?->format('d.m.Y') ?? 'Нет даты' }}</td>
                            <td data-label="На сайте">{{ $plan->is_published && $plan->product->is_published ? 'Да' : 'Нет' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">Сначала добавьте подписку и источник, затем создайте тариф.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
