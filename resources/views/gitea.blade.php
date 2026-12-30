@extends('layouts.tools')

@section('title', 'Домены Gitea')
@section('breadcrumb', 'Домены Gitea')

@section('content')
<section class="intro gitea-intro">
    <div>
        <h1>Домены Gitea<span>.</span></h1>
        <p>Найдите нужный репозиторий Nuxt 2, 3 или 4 по адресу сайта.</p>
    </div>
    <div class="gitea-access-actions">
    <a class="gitea-host-link" href="https://git.ri-advance.ru" target="_blank" rel="noopener noreferrer"><span class="gitea-host-dot"></span>git.ri-advance.ru <span aria-hidden="true">↗</span></a>
        @if(! app()->isLocal() && app(\App\Services\GiteaAccess::class)->privateAccessAvailable())
            <form method="post" action="{{ route('gitea.logout', absolute: false) }}">
                @csrf
                <button class="gitea-logout" type="submit">Выйти</button>
            </form>
        @endif
    </div>
</section>
<form id="gitea-form" class="card generator gitea-search" method="post" action="{{ route('gitea.repositories', absolute: false) }}" data-inspect-url="{{ route('gitea.inspect', absolute: false) }}" data-index-url="{{ route('gitea.index', absolute: false) }}" data-login-url="{{ route('gitea.login', absolute: false) }}">
    @csrf
    <div class="gitea-search-heading">
        <label for="gitea-filter">Поиск по домену или репозиторию</label>
    </div>
    <div class="gitea-search-field">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4 4"/></svg>
        <input id="gitea-filter" type="search" placeholder="Например, https://newauto-krs.ru" autocomplete="off" autocapitalize="none" spellcheck="false">
    </div>
    <div id="gitea-status" class="gitea-progress" role="status" aria-live="polite">Подключаемся к Gitea…</div>
    <div id="gitea-progress-track" class="gitea-progress-track" hidden><span id="gitea-progress-bar"></span></div>
</form>
<section class="card gitea-results" aria-labelledby="gitea-results-title">
    <div class="gitea-results-heading"><h2 id="gitea-results-title">Репозитории и домены</h2><span id="gitea-count" class="gitea-count">0 результатов</span></div>
    <div class="gitea-table-wrap" id="gitea-table-wrap" hidden>
        <table class="gitea-table">
            <thead><tr><th>Домен сайта</th><th>Репозиторий Gitea</th><th>Версия</th></tr></thead>
            <tbody id="gitea-rows"></tbody>
        </table>
    </div>
    <div class="gitea-empty" id="gitea-empty">Получаем список доменов…</div>
    <div class="gitea-pagination" id="gitea-pagination" hidden>
        <p id="gitea-page-range" class="gitea-page-range" aria-live="polite"></p>
        <nav id="gitea-page-navigation" class="gitea-page-navigation" aria-label="Страницы доменов">
            <button type="button" class="gitea-page-button gitea-page-arrow" id="gitea-prev-page" aria-label="Предыдущая страница">←</button>
            <div class="gitea-page-numbers" id="gitea-page-numbers"></div>
            <button type="button" class="gitea-page-button gitea-page-arrow" id="gitea-next-page" aria-label="Следующая страница">→</button>
        </nav>
    </div>
</section>
@endsection

@section('scripts')
<script src="/gitea-studio.js?v={{ filemtime(public_path('gitea-studio.js')) }}" defer></script>
@endsection
