const form = document.querySelector('#image-form');
const input = document.querySelector('#image-input');
const dropzone = document.querySelector('#image-dropzone');
const list = document.querySelector('#image-list');
const listHeading = document.querySelector('#image-list-heading');
const rowTemplate = document.querySelector('#image-row-template');
const quality = document.querySelector('#quality');
const status = document.querySelector('#image-status');
const processButton = document.querySelector('#process-images');
const processLabel = document.querySelector('#process-label');
const initialLabel = processLabel.textContent;
const downloadAll = document.querySelector('#download-all');
const clearImages = document.querySelector('#clear-images');
const tool = form.dataset.tool;
const items = [];
let busy = false;

function formatBytes(bytes) {
    if (bytes < 1024) return bytes + ' Б';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' КБ';
    return (bytes / 1024 / 1024).toFixed(2) + ' МБ';
}

function showStatus(message, type = '') {
    status.textContent = message;
    status.className = 'status ' + type;
    status.hidden = !message;
}

function updateQuality() {
    document.querySelector('#quality-value').textContent = quality.value + '%';
    quality.style.setProperty('--range-progress', ((quality.value - 20) / 80 * 100) + '%');
    document.querySelectorAll('[data-quality]').forEach(button => {
        button.classList.toggle('chosen', button.dataset.quality === quality.value);
    });
}

function updateSummary() {
    const completed = items.filter(item => item.result);
    const before = completed.reduce((sum, item) => sum + item.file.size, 0);
    const after = completed.reduce((sum, item) => sum + item.result.size, 0);
    const allOriginal = items.reduce((sum, item) => sum + item.file.size, 0);
    const savings = before ? Math.round((before - after) / before * 100) : 0;

    document.querySelector('#file-count').textContent = items.length + ' / 10';
    document.querySelector('#total-before').textContent = items.length ? formatBytes(completed.length ? before : allOriginal) : '—';
    document.querySelector('#total-after').textContent = completed.length ? formatBytes(after) : '—';
    document.querySelector('#total-savings').textContent = completed.length ? (savings < 0 ? '+' + Math.abs(savings) + '% размер' : savings + '%') : '—';
    document.querySelector('#savings-bar').style.width = Math.max(0, savings) + '%';
    document.querySelector('#results-caption').textContent = completed.length
        ? 'Обработано ' + completed.length + ' из ' + items.length
        : items.length ? 'Готово к обработке' : 'Появятся после обработки';

    listHeading.hidden = items.length === 0;
    processButton.disabled = busy || items.length === 0;
    downloadAll.hidden = completed.length < 2;
    downloadAll.disabled = busy;
}

function clearResult(item) {
    if (item.resultUrl) URL.revokeObjectURL(item.resultUrl);
    item.result = null;
    item.resultUrl = null;
    item.row.querySelector('.image-download').hidden = true;
    item.row.querySelector('.image-download').removeAttribute('href');
    item.row.querySelector('.image-badge').hidden = true;
    item.row.querySelector('.image-error').hidden = true;
    item.row.querySelector('.image-meta').textContent = formatBytes(item.file.size);
}

function removeItem(item) {
    if (busy) return;

    clearResult(item);
    URL.revokeObjectURL(item.previewUrl);
    item.row.remove();
    items.splice(items.indexOf(item), 1);
    updateSummary();
    showStatus('');
}

function validFile(file) {
    const name = file.name.toLowerCase();
    if (file.size > 15 * 1024 * 1024) return file.name + ': размер превышает 15 МБ.';

    if (tool === 'png-to-webp' && !name.endsWith('.png') && file.type !== 'image/png') {
        return file.name + ': требуется PNG.';
    }
    if (tool === 'jpg-to-webp' && !/\.jpe?g$/.test(name) && file.type !== 'image/jpeg') {
        return file.name + ': требуется JPG или JPEG.';
    }
    if (tool === 'compress-images' && !/\.(jpe?g|png|webp|gif|avif|heic|heif|tiff?|bmp|ico|svg)$/.test(name)) {
        return file.name + ': формат не поддерживается.';
    }

    return null;
}

function addFiles(files) {
    if (busy) return;
    const errors = [];

    for (const file of files) {
        const error = validFile(file);
        if (error) {
            errors.push(error);
            continue;
        }

        if (items.length >= 10) {
            errors.push('Можно добавить не более 10 файлов.');
            break;
        }

        const row = rowTemplate.content.firstElementChild.cloneNode(true);
        const item = { file, row, previewUrl: URL.createObjectURL(file), result: null, resultUrl: null, filename: null };
        row.querySelector('.image-name').textContent = file.name;
        row.querySelector('.image-meta').textContent = formatBytes(file.size);
        const preview = row.querySelector('img');
        preview.onload = () => { preview.hidden = false; };
        preview.onerror = () => { preview.hidden = true; };
        preview.src = item.previewUrl;
        row.querySelector('.image-remove').addEventListener('click', () => removeItem(item));
        items.push(item);
        list.append(row);
    }

    input.value = '';
    updateSummary();
    showStatus(errors.join(' '), errors.length ? 'error' : '');
}

function setBusy(next) {
    busy = next;
    input.disabled = busy;
    quality.disabled = busy;
    clearImages.disabled = busy;
    document.querySelectorAll('[data-quality], .image-remove').forEach(button => { button.disabled = busy; });
    processLabel.textContent = busy ? 'Обрабатываем изображения…' : initialLabel;
    updateSummary();
}

async function processItem(item) {
    const data = new FormData();
    data.set('_token', form.querySelector('[name="_token"]').value);
    data.set('quality', quality.value);
    data.set('image', item.file);
    item.row.querySelector('.image-meta').textContent = formatBytes(item.file.size) + ' · Обработка…';

    const response = await fetch(form.action, {method: 'POST', body: data, headers: {Accept: 'application/json'}});

    if (!response.ok) {
        const error = await response.json().catch(() => ({}));
        throw new Error(Object.values(error.errors || {}).flat()[0] || (response.status === 419
            ? 'Сессия истекла. Обновите страницу.'
            : 'Не удалось обработать файл.'));
    }

    const extension = response.headers.get('X-Output-Extension');
    if (!extension || !response.headers.get('Content-Type')?.startsWith('image/')) {
        throw new Error('Сервер не вернул изображение.');
    }

    item.result = await response.blob();
    item.resultUrl = URL.createObjectURL(item.result);
    item.filename = (item.file.name.replace(/\.[^.]+$/, '') || 'image') + '.' + extension;
    const download = item.row.querySelector('.image-download');
    download.href = item.resultUrl;
    download.download = item.filename;
    download.hidden = false;

    const saved = Math.round((item.file.size - item.result.size) / item.file.size * 100);
    const badge = item.row.querySelector('.image-badge');
    badge.textContent = saved > 0 ? '−' + saved + '%' : saved < 0 ? '+' + Math.abs(saved) + '%' : '0%';
    badge.classList.toggle('neutral', saved <= 0);
    badge.hidden = false;
    item.row.querySelector('.image-meta').textContent = formatBytes(item.file.size) + ' → ' + formatBytes(item.result.size);
}

form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !items.length) return;

    items.forEach(clearResult);
    setBusy(true);
    let completed = 0;

    for (let index = 0; index < items.length; index++) {
        const item = items[index];
        showStatus('Обработка ' + (index + 1) + ' из ' + items.length + '…');

        try {
            await processItem(item);
            completed++;
        } catch (error) {
            const message = item.row.querySelector('.image-error');
            message.textContent = error.message || 'Ошибка обработки.';
            message.hidden = false;
            item.row.querySelector('.image-meta').textContent = formatBytes(item.file.size);
        }

        updateSummary();
    }

    setBusy(false);
    showStatus(completed === items.length
        ? 'Готово! Скачайте обработанные изображения.'
        : completed ? 'Готово ' + completed + ' из ' + items.length + '. Проверьте файлы с ошибками.'
        : 'Не удалось обработать изображения.', completed === items.length ? 'success' : 'error');
});

input.addEventListener('change', () => addFiles(input.files));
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
    addFiles(event.dataTransfer.files);
});
clearImages.addEventListener('click', () => {
    if (!busy) [...items].forEach(removeItem);
});
quality.addEventListener('input', updateQuality);
document.querySelectorAll('[data-quality]').forEach(button => button.addEventListener('click', () => {
    quality.value = button.dataset.quality;
    updateQuality();
}));

// Build a ZIP with stored entries because the images are already compressed.
const crcTable = Array.from({length: 256}, (_, index) => {
    let value = index;
    for (let bit = 0; bit < 8; bit++) value = (value & 1) ? (0xedb88320 ^ (value >>> 1)) : (value >>> 1);
    return value >>> 0;
});

function crc32(bytes) {
    let crc = 0xffffffff;
    for (const value of bytes) crc = crcTable[(crc ^ value) & 255] ^ (crc >>> 8);
    return (crc ^ 0xffffffff) >>> 0;
}

function zipHeader(size, fields) {
    const bytes = new Uint8Array(size);
    const view = new DataView(bytes.buffer);
    for (const [offset, width, value] of fields) {
        if (width === 2) view.setUint16(offset, value, true);
        else view.setUint32(offset, value, true);
    }
    return bytes;
}

async function createZip(results) {
    const entries = [];
    const directory = [];
    const names = new Set();
    const encoder = new TextEncoder();
    let offset = 0;
    let directorySize = 0;

    for (const item of results) {
        const filename = item.filename.replace(/[\\/\x00-\x1f]/g, '_');
        const base = filename.replace(/\.[^.]+$/, '');
        const extension = filename.slice(base.length);
        let unique = filename;
        for (let suffix = 2; names.has(unique.toLowerCase()); suffix++) unique = base + '-' + suffix + extension;
        names.add(unique.toLowerCase());
        const name = encoder.encode(unique);
        const bytes = new Uint8Array(await item.result.arrayBuffer());
        const checksum = crc32(bytes);

        const local = zipHeader(30, [
            [0,4,0x04034b50], [4,2,20], [6,2,0x800], [12,2,33], [14,4,checksum],
            [18,4,bytes.length], [22,4,bytes.length], [26,2,name.length],
        ]);
        const central = zipHeader(46, [
            [0,4,0x02014b50], [4,2,20], [6,2,20], [8,2,0x800], [14,2,33],
            [16,4,checksum], [20,4,bytes.length], [24,4,bytes.length], [28,2,name.length], [42,4,offset],
        ]);
        entries.push(local, name, bytes);
        directory.push(central, name);
        offset += local.length + name.length + bytes.length;
        directorySize += central.length + name.length;
    }

    const end = zipHeader(22, [
        [0,4,0x06054b50], [8,2,results.length], [10,2,results.length],
        [12,4,directorySize], [16,4,offset],
    ]);

    return new Blob([...entries, ...directory, end], {type:'application/zip'});
}

downloadAll.addEventListener('click', async () => {
    const completed = items.filter(item => item.result);
    if (busy || completed.length < 2) return;

    downloadAll.disabled = true;
    try {
        const archive = await createZip(completed);
        const url = URL.createObjectURL(archive);
        const link = document.createElement('a');
        link.href = url;
        link.download = tool === 'compress-images' ? 'compressed-images.zip' : 'webp-images.zip';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch {
        showStatus('Не удалось создать ZIP. Скачайте изображения по отдельности.', 'error');
    } finally {
        downloadAll.disabled = false;
    }
});

updateQuality();
updateSummary();
