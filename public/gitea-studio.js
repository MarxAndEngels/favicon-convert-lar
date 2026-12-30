(() => {
    const form = document.getElementById('gitea-form');
    const status = document.getElementById('gitea-status');
    const filter = document.getElementById('gitea-filter');
    const rows = document.getElementById('gitea-rows');
    const table = document.getElementById('gitea-table-wrap');
    const empty = document.getElementById('gitea-empty');
    const count = document.getElementById('gitea-count');
    const pagination = document.getElementById('gitea-pagination');
    const pageRange = document.getElementById('gitea-page-range');
    const pageNavigation = document.getElementById('gitea-page-navigation');
    const pageNumbers = document.getElementById('gitea-page-numbers');
    const previousPage = document.getElementById('gitea-prev-page');
    const nextPage = document.getElementById('gitea-next-page');
    const progressTrack = document.getElementById('gitea-progress-track');
    const progressBar = document.getElementById('gitea-progress-bar');
    const repositories = new Map();
    const pageSize = 50;
    let currentPage = 1;
    let pageCount = 1;
    let loading = false;

    function setStatus(message, type = '') {
        status.textContent = message;
        status.className = `gitea-progress ${type}`;
    }

    async function request(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': form.elements._token.value,
            },
            body: JSON.stringify(body),
            cache: 'no-store',
        });
        const data = await response.json().catch(() => ({}));
        if (response.status === 401) {
            window.location.assign(form.dataset.loginUrl);
        }
        if (!response.ok) {
            throw new Error(data.message || `Ошибка HTTP ${response.status}`);
        }
        return data;
    }

    function externalLink(url, text, className) {
        const link = document.createElement('a');
        link.href = url;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.className = className;
        link.append(document.createTextNode(text));
        const arrow = document.createElement('span');
        arrow.setAttribute('aria-hidden', 'true');
        arrow.textContent = '↗';
        link.append(arrow);
        return link;
    }

    function searchTerms(value) {
        const text = value.trim().toLowerCase().replace(/^https?:\/\//, '').replace(/\/$/, '');
        if (!text) return [''];
        const terms = [text];
        if (/^https?:\/\//i.test(value.trim()) || text.includes('.')) {
            try {
                terms.push(new URL(`https://${text}`).hostname.replace(/\.$/, ''));
            } catch (_) {
                // Partial domains can be matched against the displayed text directly.
            }
        }
        return [...new Set(terms)];
    }

    function changePage(page) {
        if (page < 1 || page > pageCount || page === currentPage) return;
        currentPage = page;
        render();
        document.getElementById('gitea-results-title').scrollIntoView({block: 'start'});
        pageNumbers.querySelector('[aria-current="page"]')?.focus({preventScroll: true});
    }

    function renderPagination(total) {
        pageCount = Math.max(1, Math.ceil(total / pageSize));
        currentPage = Math.min(currentPage, pageCount);
        const start = (currentPage - 1) * pageSize;
        pagination.hidden = total === 0;
        pageNavigation.hidden = pageCount === 1;
        pageRange.textContent = total ? `Показано ${start + 1}–${Math.min(start + pageSize, total)} из ${total}` : '';
        previousPage.disabled = currentPage === 1;
        nextPage.disabled = currentPage === pageCount;
        const visiblePages = pageCount <= 7
            ? Array.from({length: pageCount}, (_, index) => index + 1)
            : [...new Set([1, currentPage - 1, currentPage, currentPage + 1, pageCount])]
                .filter(page => page >= 1 && page <= pageCount).sort((a, b) => a - b);
        const buttons = document.createDocumentFragment();
        let lastPage = 0;
        for (const page of visiblePages) {
            if (page - lastPage > 1) {
                const ellipsis = document.createElement('span');
                ellipsis.className = 'gitea-page-ellipsis';
                ellipsis.textContent = '…';
                buttons.append(ellipsis);
            }
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'gitea-page-button';
            button.textContent = page;
            button.setAttribute('aria-label', `Страница ${page}`);
            if (page === currentPage) button.setAttribute('aria-current', 'page');
            button.addEventListener('click', () => changePage(page));
            buttons.append(button);
            lastPage = page;
        }
        pageNumbers.replaceChildren(buttons);
        return start;
    }

    function latestDomainMatches() {
        const byDomain = new Map();
        for (const repository of repositories.values()) {
            for (const domain of repository.domains) {
                const key = domain.toLowerCase();
                const match = {domain, label: repository.domain_labels?.[domain] || domain, repository};
                const existing = byDomain.get(key);
                if (!existing || Number(repository.version) > Number(existing[0].repository.version)) {
                    byDomain.set(key, [match]);
                } else if (Number(repository.version) === Number(existing[0].repository.version)) {
                    existing.push(match);
                }
            }
        }
        return [...byDomain.values()].flat();
    }

    function render() {
        const terms = searchTerms(filter.value);
        const query = terms[0];
        const normalizedRepoQuery = query.replace(/nuxt-([234])/g, 'nuxt$1');
        const matches = latestDomainMatches().filter(({domain, label, repository}) =>
            repository.name.toLowerCase().replace(/nuxt-([234])/g, 'nuxt$1').includes(normalizedRepoQuery)
            || terms.some(term => domain.toLowerCase().includes(term) || label.toLowerCase().includes(term))
        );
        matches.sort((a, b) => {
            const aExact = terms.includes(a.domain) || terms.includes(a.label.toLowerCase());
            const bExact = terms.includes(b.domain) || terms.includes(b.label.toLowerCase());
            if (query && aExact !== bExact) return aExact ? -1 : 1;
            return a.label.localeCompare(b.label, 'ru') || a.repository.name.localeCompare(b.repository.name);
        });
        const start = renderPagination(matches.length);
        const fragment = document.createDocumentFragment();
        for (const {domain, label, repository} of matches.slice(start, start + pageSize)) {
            const row = document.createElement('tr');
            const domainCell = row.insertCell();
            const domainLink = externalLink(`https://${domain}`, `https://${label}`, 'gitea-domain-link');
            if (label !== domain) domainLink.title = domain;
            domainCell.append(domainLink);
            const repoCell = row.insertCell();
            repoCell.append(externalLink(repository.url, repository.name, 'gitea-repo-link'));
            const badge = document.createElement('span');
            badge.className = `gitea-nuxt-badge nuxt-${repository.version}`;
            badge.textContent = `Nuxt ${repository.version}`;
            row.insertCell().append(badge);
            fragment.append(row);
        }
        rows.replaceChildren(fragment);
        table.hidden = matches.length === 0;
        empty.hidden = !table.hidden;
        empty.textContent = loading ? 'Идёт проверка репозиториев…' : query ? 'Совпадений не найдено.' : 'Домены не найдены.';
        count.textContent = `${matches.length} результатов`;
    }

    async function scan() {
        if (loading) return;
        loading = true;
        progressTrack.hidden = true;
        render();
        setStatus(repositories.size ? 'Обновляем список репозиториев…' : 'Получаем список репозиториев…');
        try {
            const markers = ['nuxt-2', 'nuxt2', 'nuxt-3', 'nuxt3', 'nuxt-4', 'nuxt4'];
            const groups = await Promise.all(markers.map(async marker => {
                const group = [];
                let page = 1;
                while (page !== null) {
                    const data = await request(form.action, {page, marker});
                    group.push(...data.repositories);
                    page = data.next;
                }
                return group;
            }));
            const discovered = new Map();
            for (const repo of groups.flat()) {
                discovered.set(repo.name, {...(repositories.get(repo.name) || {domains: []}), ...repo});
            }
            repositories.clear();
            for (const repo of discovered.values()) repositories.set(repo.name, repo);
            render();
            const queue = [...repositories.values()];
            let completed = 0;
            let failed = 0;
            progressTrack.hidden = !queue.length;
            progressBar.style.width = '0%';
            async function worker() {
                while (queue.length) {
                    const repository = queue.shift();
                    try {
                        Object.assign(repository, await request(form.dataset.inspectUrl, {repository: repository.name}));
                    } catch (error) {
                        repository.status = error.message;
                        failed++;
                    }
                    completed++;
                    render();
                    progressBar.style.width = `${100 * completed / repositories.size}%`;
                    setStatus(`Проверено ${completed} из ${repositories.size}`);
                }
            }
            await Promise.all(Array.from({length: Math.min(6, queue.length)}, worker));
            if (!failed) {
                // Assemble the finished index on the server for fast subsequent page loads.
                await request(form.dataset.indexUrl, {}).catch(() => {});
            }
            setStatus(failed ? `Проверено ${completed} репозиториев. Ошибок: ${failed}.` : 'Список готов к поиску', failed ? 'error' : 'success');
        } catch (error) {
            setStatus(repositories.size ? `Доступен сохранённый список. ${error.message}` : error.message, 'error');
        } finally {
            loading = false;
            progressTrack.hidden = true;
            render();
        }
    }

    async function initialize() {
        setStatus('Загружаем список доменов…');
        try {
            const index = await request(form.dataset.indexUrl, {});
            for (const repo of index.repositories) repositories.set(repo.name, repo);
            if (index.fresh) {
                render();
                if (index.source === 'secret_file') {
                    const date = new Date(index.updated_at).toLocaleDateString('ru-RU');
                    setStatus(`Список готов к поиску · данные от ${date}`, 'success');
                } else {
                    setStatus(index.source === 'local_database' ? 'Список из локальной базы готов к поиску' : 'Список готов к поиску', 'success');
                }
                return;
            }
        } catch (error) {
            setStatus(error.message, 'error');
            empty.textContent = 'Список доменов недоступен.';
            return;
        }
        await scan();
    }

    filter.addEventListener('input', () => {
        currentPage = 1;
        render();
    });
    previousPage.addEventListener('click', () => changePage(currentPage - 1));
    nextPage.addEventListener('click', () => changePage(currentPage + 1));
    form.addEventListener('submit', event => event.preventDefault());
    initialize();
})();
