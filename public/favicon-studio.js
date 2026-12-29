const form = document.querySelector('#favicon-form');
const input = document.querySelector('#logo');
const domain = document.querySelector('#domain');
const dropzone = document.querySelector('#dropzone');
const selectedFile = document.querySelector('#selected-file');
const status = document.querySelector('#status');
const generate = document.querySelector('#generate');
const buttonLabel = document.querySelector('#button-label');
const remove = document.querySelector('#remove-file');
const downloadAgain = document.querySelector('#download-again');
const preview = document.querySelector('#logo-preview');
const socialLogo = document.querySelector('#social-logo');
const socialPlaceholder = document.querySelector('#social-placeholder');
const socialSample = socialLogo.closest('.social-sample');
const socialCaption = document.querySelector('.social-caption small');
const initialSocialCaption = socialCaption.textContent;

let file = null;
let previewUrl = null;
let archiveUrl = null;
let busy = false;
let resolvedPreviewTheme = null;

function showStatus(message, type = '') {
    status.textContent = message;
    status.className = 'status ' + type;
    status.hidden = !message;
}

function clearArchive() {
    if (archiveUrl) URL.revokeObjectURL(archiveUrl);
    archiveUrl = null;
    downloadAgain.hidden = true;
    downloadAgain.removeAttribute('href');
}

function applyPreviewTheme(theme) {
    const dark = theme === 'dark';
    socialSample.classList.toggle('dark-preview', dark);
    preview.classList.toggle('dark-preview', dark);
    socialCaption.textContent = theme
        ? initialSocialCaption + ' · ' + (dark ? 'тёмный фон' : 'белый фон')
        : initialSocialCaption;
}

function linearColor(channel) {
    const value = channel / 255;
    return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
}

function detectPreviewTheme(image) {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 96;
    const context = canvas.getContext('2d', {willReadFrequently: true});
    if (!context || !image.naturalWidth || !image.naturalHeight) return 'light';

    const scale = 96 / Math.max(image.naturalWidth, image.naturalHeight);
    const width = Math.max(1, Math.round(image.naturalWidth * scale));
    const height = Math.max(1, Math.round(image.naturalHeight * scale));
    context.drawImage(image, (96 - width) / 2, (96 - height) / 2, width, height);

    const data = context.getImageData(0, 0, 96, 96).data;
    let visibleWeight = 0;
    let lightWeight = 0;
    let darkWeight = 0;

    for (let index = 0; index < data.length; index += 4) {
        const opacity = data[index + 3] / 255;
        if (opacity < 0.1) continue;

        const luminance = 0.2126 * linearColor(data[index])
            + 0.7152 * linearColor(data[index + 1])
            + 0.0722 * linearColor(data[index + 2]);

        visibleWeight += opacity;

        if (luminance > 0.30) lightWeight += opacity;
        else if (luminance < 0.14) darkWeight += opacity;
    }

    return lightWeight > visibleWeight * 0.25 && lightWeight > darkWeight * 1.15 ? 'dark' : 'light';
}

socialLogo.addEventListener('load', () => {
    if (!file || resolvedPreviewTheme) return;
    try {
        applyPreviewTheme(detectPreviewTheme(socialLogo));
    } catch {
        applyPreviewTheme(null);
    }
});

function setFile(newFile) {
    if (busy || !newFile) return;

    if (!/\.svg$/i.test(newFile.name) && newFile.type !== 'image/svg+xml') {
        showStatus('Выберите файл в формате SVG.', 'error');
        return;
    }
    if (newFile.size > 2 * 1024 * 1024) {
        showStatus('Размер SVG превышает 2 МБ.', 'error');
        return;
    }

    clearArchive();
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    file = newFile;
    resolvedPreviewTheme = null;
    applyPreviewTheme(null);
    previewUrl = URL.createObjectURL(file);
    preview.src = previewUrl;
    socialLogo.src = previewUrl;
    socialLogo.hidden = false;
    socialPlaceholder.hidden = true;
    document.querySelector('#file-name').textContent = file.name;
    document.querySelector('#file-size').textContent = (file.size / 1024).toFixed(1) + ' КБ · SVG';
    selectedFile.hidden = false;
    generate.disabled = false;
    showStatus('Файл готов. Нажмите «Сгенерировать архив».');
}

function validSettings() {
    if (!domain.value.trim()) return false;
    try {
        const url = new URL(/^https?:\/\//i.test(domain.value.trim()) ? domain.value.trim() : 'https://' + domain.value.trim());
        return ['http:', 'https:'].includes(url.protocol) && Boolean(url.hostname);
    } catch {
        return false;
    }
}

function setBusy(value) {
    busy = value;
    generate.disabled = value || !file;
    input.disabled = value;
    remove.disabled = value;
    domain.disabled = value;
    buttonLabel.textContent = value ? 'Генерируем файлы…' : 'Сгенерировать архив';
}

async function generateArchive() {
    if (!file || busy) return;
    if (!validSettings()) {
        showStatus('Укажите корректный домен сайта.', 'error');
        form.reportValidity();
        return;
    }

    clearArchive();
    const data = new FormData(form);
    data.set('logo', file);
    setBusy(true);
    showStatus('Подготавливаем иконки, manifest.json и изображение для соцсетей…');

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: data,
            headers: { Accept: 'application/json' }
        });

        if (!response.ok) {
            const error = await response.json().catch(() => ({}));
            const messages = Object.values(error.errors || {}).flat();
            throw new Error(messages[0] || (response.status === 419
                ? 'Сессия истекла. Обновите страницу.'
                : 'Не удалось создать архив. Попробуйте ещё раз.'));
        }
        if (!response.headers.get('Content-Type')?.includes('zip')) {
            throw new Error('Сервер не вернул архив. Попробуйте ещё раз.');
        }

        const previewTheme = response.headers.get('X-Preview-Theme');
        if (previewTheme === 'dark' || previewTheme === 'light') {
            resolvedPreviewTheme = previewTheme;
            applyPreviewTheme(previewTheme);
        }

        archiveUrl = URL.createObjectURL(await response.blob());
        downloadAgain.href = archiveUrl;
        downloadAgain.hidden = false;
        downloadAgain.click();
        showStatus('Готово! Архив с 12 файлами скачивается.', 'success');
    } catch (error) {
        showStatus(error.message || 'Ошибка при создании архива.', 'error');
    } finally {
        setBusy(false);
    }
}

input.addEventListener('change', () => setFile(input.files[0]));
dropzone.addEventListener('keydown', event => {
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        if (!busy) input.click();
    }
});
dropzone.addEventListener('dragover', event => {
    event.preventDefault();
    if (!busy) dropzone.classList.add('drag-over');
});
dropzone.addEventListener('dragleave', () => dropzone.classList.remove('drag-over'));
dropzone.addEventListener('drop', event => {
    event.preventDefault();
    dropzone.classList.remove('drag-over');
    setFile(event.dataTransfer.files[0]);
});
remove.addEventListener('click', () => {
    if (busy) return;
    file = null;
    resolvedPreviewTheme = null;
    applyPreviewTheme(null);
    input.value = '';
    selectedFile.hidden = true;
    preview.removeAttribute('src');
    socialLogo.removeAttribute('src');
    socialLogo.hidden = true;
    socialPlaceholder.hidden = false;
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = null;
    clearArchive();
    showStatus('');
    generate.disabled = true;
});
domain.addEventListener('input', () => {
    clearArchive();
    if (file) showStatus('Файл готов. Нажмите «Сгенерировать архив».');
});
form.addEventListener('submit', event => {
    event.preventDefault();
    generateArchive();
});
