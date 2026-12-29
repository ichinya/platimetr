<a href="{{ route('find') }}" @if(request()->routeIs('find', 'catalog.*', 'profiles.services', 'profiles.service')) aria-current="location" @endif>Подписки</a>
<a href="{{ route('cards.index') }}" @if(request()->routeIs('cards.*')) aria-current="location" @endif>Карты</a>
<a href="{{ route('intermediaries.index') }}" @if(request()->routeIs('intermediaries.*')) aria-current="location" @endif>Посредники</a>
<a href="{{ route('home') }}#how">Как это работает</a>
