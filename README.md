# Сайт-Помощник

Базовое приложение Laravel 13 для будущих конвертеров изображений и файлов.

## Локальный запуск

Требуется Docker Desktop с Docker Compose.

```bash
docker compose up -d --build
```

Открыть http://localhost:8000.

Исходный код доступен контейнеру через bind mount, PHP-файлы можно редактировать без пересборки. При первом запуске Composer установит зависимости, а Laravel автоматически создаст локальный .env и ключ приложения при необходимости.

## Команды

```bash
docker compose logs -f app
docker compose exec app php artisan test
docker compose exec app php artisan migrate
docker compose down
```

PHP 8.3, Apache, GD (PNG, JPEG, WebP), ZIP и SQLite. Сессии и кеш хранятся в файлах, очереди работают синхронно. Для выполнения миграций после клонирования сначала создайте файл database/database.sqlite.

Dockerfile также рассчитан на стандартный порт Render (10000). Настройки окружения для публичного размещения будут добавлены на этапе деплоя.

## Размещение на Render

Подключите репозиторий проекта к Render как Web Service с Runtime Docker и выберите доступный тариф Free. Для приложения не требуется отдельная база данных или постоянный диск.

Создайте уникальный ключ приложения:

```bash
docker compose exec app php artisan key:generate --show
```

В настройках Environment на Render укажите:

| Переменная | Значение |
|---|---|
| APP_ENV | production |
| APP_DEBUG | false |
| APP_KEY | Уникальный ключ, полученный командой выше |
| APP_URL | HTTPS-адрес веб-сервиса Render |
| LOG_CHANNEL | stderr |
| SESSION_SECURE_COOKIE | true |

Для включения поиска доменов Gitea задайте `GITEA_ENABLED=true`. Для защищённого подключения к Gitea добавьте в **Environment Variables** сервиса Render ещё две переменные:

| Переменная | Значение |
|---|---|
| GITEA_TOKEN | Токен Gitea с правом чтения репозиториев |
| GITEA_ACCESS_PASSWORD | Отдельный пароль доступа длиной не менее 12 символов |

После сохранения и деплоя раздел `/gitea` доступен по паролю. При локальном запуске вход не требуется.

Для публичного поиска по сохранённому списку сначала обновите локальный индекс Gitea, затем выполните:

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan gitea:export
```

Добавьте содержимое `storage/app/private/gitea-domains.json` в **Secret Files** Render под именем `gitea-domains.json`, установите `GITEA_ENABLED=true` и `GITEA_PUBLIC_INDEX=true` и выполните деплой. В публичном режиме прямые запросы к API Gitea отключены. Для обновления списка снова выполните экспорт и замените Secret File. Сам файл и локальная база исключены из Git.

Точка проверки состояния — /up. Dockerfile содержит PHP, GD, ZIP и librsvg для растеризации SVG; архивы создаются во временной директории и удаляются после отправки.

## Генератор фавиконок

Задайте домен сайта (название приложения определяется автоматически), затем загрузите SVG до 2 МБ. Нажмите «Сгенерировать архив», чтобы скачать ZIP с 12 файлами, включая preview.png (1200×630).

## Конвертация и сжатие изображений

Доступны инструменты PNG → WebP, JPG → WebP и сжатие изображений с сохранением формата. Поддерживаются PNG, JPEG, WebP, GIF, AVIF, HEIC/HEIF, TIFF, BMP, ICO и SVG. Можно выбрать до 20 изображений по 15 МБ, настроить качество и скачать результаты по отдельности или одним ZIP. Если сжатие не уменьшает размер, возвращается оригинал.

Для растровой обработки в Docker используются ImageMagick и pngquant. Для SVG применяется оптимизация XML без растеризации. Анимированные PNG при сжатии сохраняются в исходном виде.
