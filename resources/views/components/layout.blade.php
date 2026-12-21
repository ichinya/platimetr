@props(['title', 'description', 'entry'])

<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#3158f5">
    <meta name="description" content="{{ $description }}">
    <title>{{ $title }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @fonts
    @vite($entry)
</head>
<body>
    <a class="skip-link" href="#main">К содержимому</a>
    {{ $slot }}
</body>
</html>
