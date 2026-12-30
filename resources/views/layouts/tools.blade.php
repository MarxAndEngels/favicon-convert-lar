<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f6f7fb">
    <title>@yield('title') — Сайт-Помощник</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/favicon-studio.css?v={{ filemtime(public_path('favicon-studio.css')) }}">
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <div class="sidebar-header">
            <a class="brand" href="{{ route('favicon.index', absolute: false) }}" aria-label="Сайт-Помощник — главная">
                <span class="brand-icon" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                <span><span class="brand-prefix">Сайт-</span>Помощник</span>
            </a>
            <button type="button" class="mobile-menu-toggle" id="mobile-menu-toggle" aria-controls="tool-navigation" aria-expanded="false" aria-label="Открыть инструменты">
                <span class="menu-icon" aria-hidden="true"><i></i><i></i><i></i></span>
                <span>Меню</span>
            </button>
        </div>
        <div class="nav-caption">ИНСТРУМЕНТЫ</div>
        <nav class="tool-nav" id="tool-navigation" aria-label="Инструменты">
            @php($currentTool = $tool ?? 'favicon')
            <a class="nav-item {{ $currentTool === 'favicon' ? 'active' : '' }}" href="{{ route('favicon.index', absolute: false) }}" @if($currentTool === 'favicon') aria-current="page" @endif><span class="nav-icon">✦</span>Генератор фавиконок @if($currentTool === 'favicon')<span class="active-dot"></span>@endif</a>
            @if(app(\App\Services\GiteaAccess::class)->available())
                <a class="nav-item {{ $currentTool === 'gitea' ? 'active' : '' }}" href="{{ route('gitea.show', absolute: false) }}" @if($currentTool === 'gitea') aria-current="page" @endif><span class="nav-icon">⌘</span>Домены Gitea @if($currentTool === 'gitea')<span class="active-dot"></span>@endif</a>
            @endif
            @foreach (['png-to-webp' => ['▧', 'PNG в WebP'], 'jpg-to-webp' => ['◈', 'JPG в WebP'], 'compress-images' => ['↘', 'Сжатие изображений']] as $key => $navigation)
                <a class="nav-item {{ $currentTool === $key ? 'active' : '' }}" href="{{ route('images.show', ['tool' => $key], false) }}" @if($currentTool === $key) aria-current="page" @endif><span class="nav-icon">{{ $navigation[0] }}</span>{{ $navigation[1] }} @if($currentTool === $key)<span class="active-dot"></span>@endif</a>
            @endforeach
        </nav>
        <div class="sidebar-bottom"><span class="privacy-mark">✓</span><div><strong>Без хранения файлов</strong><small>Данные удаляются после обработки.</small></div></div>
    </aside>

    <main>
        <header class="topbar"><div class="breadcrumb">Инструменты <span>/</span> @yield('breadcrumb')</div><span class="top-label"><span></span> Бесплатный инструмент</span></header>
        <div class="content">
            @yield('content')
            <footer><span>Сайт-Помощник</span><span>Сделано для удобной работы с файлами и доменами.</span></footer>
        </div>
    </main>
</div>
<script src="/mobile-layout.js" defer></script>
@yield('scripts')
</body>
</html>
