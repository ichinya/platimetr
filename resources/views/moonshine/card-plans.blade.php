<style>
    .card-plans { --line: color-mix(in srgb, currentColor 16%, transparent); display:grid; gap:16px; }
    .card-plans details { border:1px solid var(--line); border-radius:16px; padding:18px 22px; }
    .card-plans summary { font-size:17px; font-weight:650; cursor:pointer; }
    .card-plans summary small { margin-left:12px; font-size:13px; font-weight:500; opacity:.75; }
    .card-plans .fields { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(210px,100%),1fr)); gap:16px; margin:20px 0; }
    .card-plans .fields label { display:grid; gap:6px; align-content:end; font-size:13px; }
    .card-plans .fields input { width:100%; min-width:0; border-radius:8px; border:1px solid var(--line); padding:9px 12px; background:transparent; color:inherit; font-size:15px; }
    .card-plans footer { display:flex; align-items:center; flex-wrap:wrap; gap:20px; }
    .card-plans button { padding:10px 19px; background:#3158f5; color:white; border-radius:10px; font-weight:650; }
    .card-plans [role=alert] { color:#ce4545; }
    .card-plans [role=status] { color:#109266; }
</style>
<div class="card-plans">
    <p>Комиссии и лимиты обновляют парсеры. Если курс обновляется автоматически, его нельзя изменить вручную.</p>
    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    @forelse ($plans as $plan)
        @php
            $retry = old('editing') === (string) $plan->id;
            $saved = session('card_saved') === (string) $plan->id;
        @endphp
        <details @if ($saved || $retry) open @endif>
            <summary>
                {{ $plan->provider }} · {{ $plan->name }}
                <small>{{ $plan->is_published ? 'На сайте' : 'Скрыт' }} · {{ $plan->checked_at }}</small>
            </summary>
            @if ($saved)
                <p role="status">Изменения сохранены.</p>
            @endif
            <form method="post" action="{{ route('card-plans.update', $plan->id) }}">
                @csrf
                <input type="hidden" name="editing" value="{{ $plan->id }}">
                <div class="fields">
                    <label>Название тарифа
                        <input name="name" required maxlength="255" value="{{ $retry ? old('name') : $plan->name }}">
                    </label>
                    @if ($plan->manual_rate !== null)
                        <label>Курс, ₽ за 1 $
                            <input name="rate" type="number" step="0.0001" min="0.0001" max="1000000"
                                   placeholder="Оставить текущий курс"
                                   value="{{ $retry ? old('rate') : $plan->manual_rate / (10_000 * $plan->nominal) }}">
                        </label>
                    @endif
                </div>
                <footer>
                    <input type="hidden" name="is_published" value="0">
                    <label><input type="checkbox" name="is_published" value="1" @checked($retry ? old('is_published') : $plan->is_published)> На сайте</label>
                    <button type="submit">Сохранить тариф</button>
                </footer>
            </form>
        </details>
    @empty
        <p>Тарифов карт пока нет.</p>
    @endforelse
</div>
