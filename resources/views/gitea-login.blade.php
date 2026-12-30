@extends('layouts.tools')

@section('title', 'Вход в Gitea')
@section('breadcrumb', 'Домены Gitea')

@section('content')
<section class="intro">
    <h1>Домены Gitea<span>.</span></h1>
    <p>Введите пароль доступа к поиску репозиториев.</p>
</section>
<form class="card generator gitea-login" method="post" action="{{ route('gitea.login.store', absolute: false) }}">
    @csrf
    <div class="card-heading"><h2>Вход в закрытый раздел</h2></div>
    <div class="fields">
        <label for="gitea-password">Пароль доступа</label>
        <input id="gitea-password" type="password" name="password" autocomplete="current-password" required maxlength="512" autofocus>
    </div>
    @error('password')
        <div class="status error" role="alert">{{ $message }}</div>
    @enderror
    <button class="generate-button" type="submit">Войти <span class="button-arrow">→</span></button>
</form>
@endsection
