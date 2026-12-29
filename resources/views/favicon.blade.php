@extends('layouts.tools')

@section('title', 'Генератор фавиконок')
@section('breadcrumb', 'Фавиконки')

@section('content')
            <section class="intro">
                <div class="eyebrow"><span>✦</span> ДЛЯ РАЗРАБОТЧИКОВ</div>
                <h1>Генератор<br class="mobile-break"> фавиконок<span>.</span></h1>
                <p>Один SVG — полный набор иконок для вашего сайта, приложения и социальных сетей.</p>
            </section>

            <div class="workspace">
                <form id="favicon-form" class="card generator" action="{{ route('favicon.store', absolute: false) }}" method="post" enctype="multipart/form-data">
                    @csrf
                    <div class="card-heading"><div><span class="step">01</span><h2>Настройки сайта</h2></div><span class="small-tag">MANIFEST.JSON</span></div>
                    <div class="fields">
                        <label>Домен сайта<div class="domain-input"><span aria-hidden="true">↗</span><input id="domain" name="domain" required inputmode="url" autocomplete="url" placeholder="example.com" maxlength="2048"></div></label>
                    </div>
                    <p class="field-note">Название приложения и стартовый адрес в manifest.json формируются из домена.</p>
                    <div class="divider"></div>
                    <div class="card-heading"><div><span class="step">02</span><h2>Загрузите логотип</h2></div><span class="small-tag">SVG</span></div>
                    <input type="file" id="logo" name="logo" accept=".svg,image/svg+xml" class="file-input" aria-label="Загрузить SVG">
                    <label class="dropzone" id="dropzone" for="logo" tabindex="0">
                        <span class="upload-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4m-5 5 5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>
                        </span>
                        <span class="drop-title"><span class="desktop-upload-copy">Перетащите SVG сюда</span><span class="mobile-upload-copy">Выберите SVG</span></span>
                        <span class="drop-subtitle"><span class="desktop-upload-copy">или <b>выберите файл</b> на компьютере</span><span class="mobile-upload-copy">Нажмите, чтобы открыть файлы устройства</span></span>
                        <span class="file-limit">SVG · до 2 МБ</span>
                    </label>
                    <div class="selected-file" id="selected-file" hidden>
                        <img id="logo-preview" alt="Предпросмотр SVG">
                        <div class="file-details"><strong id="file-name"></strong><small id="file-size"></small></div>
                        <button type="button" id="remove-file" class="remove" aria-label="Удалить файл">×</button>
                    </div>
                    <div class="status" id="status" role="status" aria-live="polite" hidden></div>
                    <button class="generate-button" id="generate" type="submit" disabled><span id="button-label">Сгенерировать архив</span><span class="button-arrow">↓</span></button>
                    <a class="download-again" id="download-again" hidden download="favicons.zip">Скачать архив ещё раз ↓</a>
                </form>

                <div class="output">
                    <section class="card output-card">
                        <div class="output-heading"><span class="output-symbol">▦</span><div><h2>Что будет в архиве</h2><p>12 файлов, готовых к использованию</p></div></div>
                        <div class="sample">
                            <div class="sample-browser"><i></i><i></i><i></i><div><span class="sample-logo">✦</span> Ваш сайт</div></div>
                            <div class="sample-icons"><div class="sample-app"><span>✦</span><small>512 px</small></div><div class="sample-app"><span>✦</span><small>192 px</small></div><div class="sample-app"><span>✦</span><small>180 px</small></div></div>
                        </div>
                        <ul class="output-list">
                            <li><span class="type-icon">SVG</span><div><strong>favicon.svg + mask-icon.svg</strong><small>Светлая и тёмная тема браузера</small></div><span class="check">✓</span></li>
                            <li><span class="type-icon">ICO</span><div><strong>favicon.ico</strong><small>32×32, 64×64</small></div><span class="check">✓</span></li>
                            <li><span class="type-icon">PNG</span><div><strong>Apple, Google и Maskable</strong><small>120, 180, 192, 512 px</small></div><span class="check">✓</span></li>
                            <li><span class="type-icon">JSON</span><div><strong>manifest.json</strong><small>Название и адрес приложения</small></div><span class="check">✓</span></li>
                        </ul>
                    </section>
                    <section class="card social-card">
                        <div class="social-heading"><h2>Для социальных сетей</h2><span class="social-size">1200×630</span></div>
                        <div class="social-sample"><div id="social-placeholder" class="social-placeholder"><span>✦</span><strong>Ваш логотип</strong></div><img id="social-logo" alt="Предпросмотр логотипа для социальных сетей" hidden></div>
                        <div class="social-caption"><span><strong>preview.png</strong><small>Центрированный логотип</small></span><span class="check">✓</span></div>
                    </section>
                </div>
            </div>
@endsection

@section('scripts')
<script src="/favicon-studio.js" defer></script>
@endsection
