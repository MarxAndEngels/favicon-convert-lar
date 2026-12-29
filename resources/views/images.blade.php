@extends('layouts.tools')

@section('title', $settings['title'])
@section('breadcrumb', $settings['title'])

@section('content')
<section class="intro">
    <div class="eyebrow"><span>✦</span> РАБОТА С ИЗОБРАЖЕНИЯМИ</div>
    <h1>{{ $settings['title'] }}<span>.</span></h1>
    <p>{{ $settings['description'] }}</p>
</section>
<form id="image-form" class="workspace image-workspace" action="{{ route('images.store', ['tool' => $tool], false) }}" method="post" enctype="multipart/form-data" data-tool="{{ $tool }}">
    @csrf
    <section class="card generator">
        <div class="card-heading"><div><span class="step">01</span><h2>Загрузите изображения</h2></div><span class="small-tag" id="file-count">0 / 10</span></div>
        <input type="file" id="image-input" class="file-input" accept="{{ $settings['accept'] }}" multiple aria-label="Загрузить изображения">
        <label id="image-dropzone" class="dropzone image-dropzone" for="image-input" tabindex="0">
            <span class="upload-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4m-5 5 5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>
            </span>
            <span class="drop-title"><span class="desktop-upload-copy">Перетащите изображения сюда</span><span class="mobile-upload-copy">Выберите изображения</span></span>
            <span class="drop-subtitle"><span class="desktop-upload-copy">или <b>выберите файлы</b> на компьютере</span><span class="mobile-upload-copy">Нажмите, чтобы открыть фото и файлы</span></span>
            <span class="file-limit">{{ $tool === 'compress-images' ? 'До 10 изображений' : $settings['source'] . ' · до 10 файлов' }} · 15 МБ каждый</span>
        </label>
        <div id="image-list-heading" class="image-list-heading" hidden><h3>Выбранные изображения</h3><button type="button" class="text-button" id="clear-images">Очистить список</button></div>
        <div id="image-list" class="image-list" aria-live="polite"></div>
        <template id="image-row-template">
            <article class="image-row">
                <div class="image-thumbnail"><img alt="" hidden><span>▧</span></div>
                <div class="image-row-info"><strong class="image-name"></strong><small class="image-meta"></small><small class="image-error" hidden></small></div>
                <span class="image-badge" hidden></span>
                <a class="image-download" hidden aria-label="Скачать изображение" download>↓</a>
                <button class="remove image-remove" type="button" aria-label="Удалить изображение">×</button>
            </article>
        </template>
        <div id="image-status" class="status" role="status" aria-live="polite" hidden></div>
        <button id="process-images" class="generate-button" type="submit" disabled><span id="process-label">{{ $settings['button'] }}</span><span class="button-arrow">→</span></button>
        <button type="button" id="download-all" class="download-all" hidden>Скачать все в ZIP ↓</button>
    </section>
    <div class="output">
        <section class="card output-card settings-card">
            <div class="card-heading"><div><span class="step">02</span><h2>Настройки</h2></div></div>
            <div class="format-flow">
                <div><span class="format-box source-format">{{ $settings['source'] }}</span><small>Исходный формат</small></div>
                <span class="flow-arrow">→</span>
                <div><span class="format-box target-format">{{ $tool === 'compress-images' ? 'Тот же' : 'WebP' }}</span><small>Результат</small></div>
            </div>
            <div class="quality-field">
                <label for="quality">Качество <output for="quality" id="quality-value">80%</output></label>
                <input type="range" min="20" max="100" step="1" value="80" name="quality" id="quality" style="--range-progress:75%">
                <div class="quality-labels"><span>Меньше размер</span><span>Выше качество</span></div>
            </div>
            <div class="quality-presets">
                <button type="button" data-quality="60">Компактно</button>
                <button type="button" data-quality="80" class="chosen">Баланс</button>
                <button type="button" data-quality="100">Максимум</button>
            </div>
            <p class="field-note">{{ $tool === 'compress-images' ? 'Для GIF, SVG и некоторых форматов используется оптимизация без изменения пикселей. Уже оптимизированные файлы сохраняются как есть.' : 'Размеры и пропорции изображений сохраняются, а прозрачность PNG остаётся прозрачной.' }}</p>
        </section>

        <section class="card output-card results-card">
            <div class="output-heading"><span class="output-symbol">↘</span><div><h2>Результаты</h2><p id="results-caption">Появятся после обработки</p></div></div>
            <div class="metrics">
                <div><small>До</small><strong id="total-before">—</strong></div>
                <div><small>После</small><strong id="total-after">—</strong></div>
            </div>
            <div class="savings-track"><div id="savings-bar"></div></div>
            <div class="savings-summary"><span>Экономия места</span><strong id="total-savings">—</strong></div>
        </section>
        @if($tool === 'compress-images')
            <section class="card output-card supported-card">
                <h2>Поддерживаемые форматы</h2>
                <div class="format-chips">@foreach(['PNG', 'JPG', 'WebP', 'GIF', 'AVIF', 'HEIC', 'TIFF', 'BMP', 'ICO', 'SVG'] as $format)<span>{{ $format }}</span>@endforeach</div>
            </section>
        @endif
    </div>
</form>
@endsection

@section('scripts')
<script src="/image-studio.js" defer></script>
@endsection
