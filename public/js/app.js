/* YTDownloader — front-end (vanilla JS) */
(function () {
    'use strict';

    const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    const STATUS_LABEL = {
        queued: 'Menunggu',
        downloading: 'Mengunduh',
        processing: 'Memproses',
        completed: 'Selesai',
        failed: 'Gagal',
        canceled: 'Dibatalkan',
    };

    const STATUS_ICON = {
        queued: 'fa-hourglass-half',
        downloading: 'fa-arrow-down',
        processing: 'fa-gears',
        completed: 'fa-circle-check',
        failed: 'fa-triangle-exclamation',
        canceled: 'fa-ban',
    };

    const KIND_ICON = { audio: 'fa-headphones', video: 'fa-film' };

    const ROUTES = {
        info: '/api/info',
        store: '/api/downloads',
        feed: '/api/downloads/feed',
        status: (id) => `/api/downloads/${id}/status`,
        file: (id) => `/downloads/${id}/file`,
    };

    /* ----------------------------- helpers ----------------------------- */

    async function api(url, options) {
        options = options || {};
        options.headers = Object.assign(
            { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            options.headers || {}
        );

        if (options.body && typeof options.body !== 'string') {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(options.body);
        }

        const res = await fetch(url, options);
        let data = null;
        try {
            data = await res.json();
        } catch (e) {
            /* body non-JSON diabaikan */
        }

        if (!res.ok) {
            throw new Error((data && data.message) || 'Terjadi kesalahan (HTTP ' + res.status + ').');
        }

        return data;
    }

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function statusKey(status) {
        return STATUS_LABEL[status] ? status : 'queued';
    }

    function pillHtml(status) {
        return `<i class="fa-solid ${STATUS_ICON[statusKey(status)]}"></i>${STATUS_LABEL[status] || status}`;
    }

    function fmtBytes(bytes) {
        bytes = Number(bytes) || 0;
        if (bytes <= 0) return '';
        const units = ['B', 'KB', 'MB', 'GB', 'TB'];
        let i = 0;
        while (bytes >= 1024 && i < units.length - 1) {
            bytes /= 1024;
            i++;
        }
        return bytes.toFixed(bytes >= 10 || i === 0 ? 0 : 1) + ' ' + units[i];
    }

    function fmtDuration(seconds) {
        seconds = Number(seconds) || 0;
        if (seconds <= 0) return '';
        const h = Math.floor(seconds / 3600);
        const m = Math.floor((seconds % 3600) / 60);
        const s = seconds % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return h > 0 ? `${h}:${pad(m)}:${pad(s)}` : `${m}:${pad(s)}`;
    }

    function emptyActive() {
        return `<div class="empty"><i class="fa-solid fa-inbox"></i><span>Belum ada unduhan aktif. Tempel tautan di atas untuk mulai.</span></div>`;
    }

    /* -------------------- kartu unduhan (dipakai bersama) -------------------- */

    function cardHtml(d) {
        return `
            <img class="mini-thumb" src="${esc(d.thumbnail || '')}" alt="" onerror="this.style.visibility='hidden'">
            <div>
                <div class="dl-title">${esc(d.title || d.url)}</div>
                <div class="bar"><span style="width:${Number(d.progress) || 0}%"></span></div>
                <div class="pm">
                    <span class="pm-left"></span>
                    <span class="pm-right"></span>
                </div>
            </div>
            <div class="dl-actions">
                <span class="status-pill"></span>
                <a class="btn btn-success btn-sm ${d.status === 'completed' ? '' : 'hidden'}" href="${ROUTES.file(d.id)}">
                    <i class="fa-solid fa-download"></i> Simpan
                </a>
            </div>`;
    }

    function updateCard(el, d) {
        if (!el) return;
        el.querySelector('.bar > span').style.width = (Number(d.progress) || 0) + '%';

        const left = el.querySelector('.pm-left');
        const right = el.querySelector('.pm-right');
        const kindIcon = KIND_ICON[d.kind] || 'fa-film';
        const kindLabel = d.kind === 'audio' ? 'MP3' : 'Video';

        let leftText = `<i class="fa-solid ${kindIcon}"></i> ${esc(d.quality || '')} · ${kindLabel}`;
        if (d.status === 'downloading' && d.speed) leftText += ` · ${esc(d.speed)}`;
        if (d.status === 'failed' && d.error) leftText = `<i class="fa-solid fa-triangle-exclamation"></i> ${esc(d.error)}`;
        left.innerHTML = leftText;

        right.textContent = d.status === 'downloading'
            ? (fmtBytes(d.downloaded_bytes) + (d.total_bytes ? ' / ' + fmtBytes(d.total_bytes) : ''))
            : (d.file_size_label || '');

        const pill = el.querySelector('.status-pill');
        pill.className = 'status-pill status-' + statusKey(d.status);
        pill.innerHTML = pillHtml(d.status);

        const btn = el.querySelector('.dl-actions a.btn');
        if (btn) {
            btn.classList.toggle('hidden', d.status !== 'completed');
            btn.setAttribute('href', ROUTES.file(d.id));
        }
    }

    function makeCard(d) {
        const el = document.createElement('div');
        el.className = 'dl-item';
        el.dataset.id = d.id;
        el.innerHTML = cardHtml(d);
        updateCard(el, d);
        return el;
    }

    /* ============================== HOME ============================== */

    function startHome() {
        const form = document.getElementById('info-form');
        if (!form) return;

        const urlInput = document.getElementById('url-input');
        const infoBtn = document.getElementById('info-btn');
        const infoError = document.getElementById('info-error');
        const resultSection = document.getElementById('result-section');
        const startBtn = document.getElementById('start-btn');
        const startError = document.getElementById('start-error');
        const activeList = document.getElementById('active-list');
        const recentList = document.getElementById('recent-list');

        let info = null;
        let kind = 'video';
        let selected = { video: null, audio: null };
        const activeIds = new Set();
        const cards = {};

        function setLoading(btn, on, label) {
            if (!btn) return;
            btn.disabled = on;
            const span = btn.querySelector('.btn-label');
            if (span) {
                if (on) {
                    span.dataset.orig = span.dataset.orig || span.textContent;
                    span.textContent = label || 'Memproses…';
                } else if (span.dataset.orig) {
                    span.textContent = span.dataset.orig;
                }
            }
            const icon = btn.querySelector('i.fa-solid, i.fa-brands');
            if (icon) {
                if (on) {
                    icon.dataset.orig = icon.dataset.orig || icon.className;
                    icon.className = 'fa-solid fa-circle-notch fa-spin';
                } else if (icon.dataset.orig) {
                    icon.className = icon.dataset.orig;
                }
            }
        }

        function showError(el, msg) {
            if (!el) return;
            el.innerHTML = `<i class="fa-solid fa-triangle-exclamation"></i><span>${esc(msg)}</span>`;
            el.classList.remove('hidden');
        }

        function hideError(el) {
            if (el) el.classList.add('hidden');
        }

        function renderOptions() {
            const vWrap = document.getElementById('video-options');
            const aWrap = document.getElementById('audio-options');
            vWrap.innerHTML = '';
            aWrap.innerHTML = '';

            (info.video_options || []).forEach((opt) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'qopt';
                b.dataset.value = opt.value;
                b.innerHTML = `
                    <i class="fa-solid fa-check q-check"></i>
                    <div class="qopt-label">${esc(opt.label)}</div>
                    <div class="qopt-sub">${opt.height ? 'MP4 · ' + opt.height + 'p' : 'Otomatis · MP4'}</div>`;
                b.addEventListener('click', () => selectOption('video', opt.value, b));
                vWrap.appendChild(b);
            });

            if (!info.video_options.length) {
                vWrap.innerHTML = '<div class="empty" style="grid-column:1/-1"><i class="fa-solid fa-film"></i><span>Tidak ada format video.</span></div>';
            }

            (info.audio_options || []).forEach((opt) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'qopt';
                b.dataset.value = opt.value;
                b.innerHTML = `
                    <i class="fa-solid fa-check q-check"></i>
                    <div class="qopt-label">${esc(opt.value)} kbps</div>
                    <div class="qopt-sub">MP3 · Audio</div>`;
                b.addEventListener('click', () => selectOption('audio', opt.value, b));
                aWrap.appendChild(b);
            });

            const firstVideo = vWrap.querySelector('.qopt');
            const audioDefault = aWrap.querySelector('[data-value="192"]') || aWrap.querySelector('.qopt');
            if (firstVideo) selectOption('video', firstVideo.dataset.value, firstVideo);
            if (audioDefault) selected.audio = { value: audioDefault.dataset.value, el: audioDefault };
        }

        function selectOption(k, value, el) {
            const wrap = el.parentElement;
            wrap.querySelectorAll('.qopt').forEach((n) => n.classList.remove('is-active'));
            el.classList.add('is-active');
            selected[k] = { value: value, el: el };
        }

        function switchTab(tab) {
            kind = tab;
            document.querySelectorAll('.tab').forEach((t) => t.classList.toggle('is-active', t.dataset.tab === tab));
            document.getElementById('pane-video').classList.toggle('hidden', tab !== 'video');
            document.getElementById('pane-audio').classList.toggle('hidden', tab !== 'audio');
        }

        document.querySelectorAll('.tab').forEach((t) => t.addEventListener('click', () => switchTab(t.dataset.tab)));

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            hideError(infoError);
            const url = urlInput.value.trim();
            if (!url) return;

            setLoading(infoBtn, true, 'Memeriksa…');
            try {
                const res = await api(ROUTES.info, { method: 'POST', body: { url } });
                info = res.data;

                document.getElementById('r-title').textContent = info.title || 'Tanpa judul';
                document.getElementById('r-thumb').src = info.thumbnail || '';
                document.getElementById('r-duration').innerHTML =
                    `<i class="fa-regular fa-clock"></i> ${info.duration ? fmtDuration(info.duration) : '—'}`;
                document.getElementById('r-uploader').innerHTML =
                    `<i class="fa-solid fa-user"></i> ${esc(info.uploader || '—')}`;

                const pIcon = { youtube: 'fa-brands fa-youtube', tiktok: 'fa-brands fa-tiktok', instagram: 'fa-brands fa-instagram' }[info.platform] || 'fa-solid fa-globe';
                const pTag = document.getElementById('r-platform');
                pTag.className = 'meta platform-' + info.platform;
                pTag.innerHTML = `<i class="${pIcon}"></i> ${esc(info.platform)}`;

                renderOptions();
                switchTab('video');
                resultSection.classList.remove('hidden');
                hideError(startError);
                resultSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } catch (err) {
                showError(infoError, err.message);
            } finally {
                setLoading(infoBtn, false);
            }
        });

        document.getElementById('reset-btn').addEventListener('click', () => {
            resultSection.classList.add('hidden');
            info = null;
            urlInput.value = '';
            urlInput.focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });

        startBtn.addEventListener('click', async () => {
            hideError(startError);
            if (!info) return;

            const choice = kind === 'audio' ? selected.audio : selected.video;
            if (!choice) {
                showError(startError, 'Silakan pilih kualitas terlebih dahulu.');
                return;
            }

            setLoading(startBtn, true, 'Menambahkan…');
            try {
                const res = await api(ROUTES.store, {
                    method: 'POST',
                    body: {
                        url: info.webpage_url || urlInput.value.trim(),
                        kind: kind,
                        quality: choice.value,
                        title: info.title,
                        thumbnail: info.thumbnail,
                        duration: info.duration,
                        uploader: info.uploader,
                        platform: info.platform,
                    },
                });

                addCard(res.data);
                resultSection.classList.add('hidden');
                urlInput.value = '';
                info = null;
                document.getElementById('active-section').scrollIntoView({ behavior: 'smooth', block: 'start' });
            } catch (err) {
                showError(startError, err.message);
            } finally {
                setLoading(startBtn, false);
            }
        });

        function addCard(d) {
            const empty = activeList.querySelector('.empty');
            if (empty) empty.remove();
            const el = makeCard(d);
            activeList.prepend(el);
            cards[d.id] = el;
            activeIds.add(d.id);
        }

        function moveToRecent(el, d) {
            if (!recentList) return;
            const empty = recentList.querySelector('.empty');
            if (empty) empty.remove();
            recentList.prepend(makeCard(d));
        }

        async function poll() {
            for (const id of Array.from(activeIds)) {
                try {
                    const res = await api(ROUTES.status(id));
                    const d = res.data;
                    updateCard(cards[id], d);

                    if (d.is_finished) {
                        activeIds.delete(id);
                        const el = cards[id];
                        if (el) {
                            el.remove();
                            moveToRecent(el, d);
                            delete cards[id];
                        }
                    }
                } catch (err) {
                    /* coba lagi pada siklus berikutnya */
                }
            }

            if (!activeList.children.length) {
                activeList.innerHTML = emptyActive();
            }
        }

        (async function seed() {
            try {
                const res = await api(ROUTES.feed);
                (res.data || [])
                    .filter((d) => !d.is_finished)
                    .reverse()
                    .forEach((d) => {
                        if (!cards[d.id]) addCard(d);
                    });
                poll();
            } catch (e) {
                /* abaikan */
            }
        })();

        setInterval(poll, 2000);
    }

    /* ============================ RIWAYAT ============================ */

    function startDownloads() {
        const table = document.getElementById('downloads-table');
        if (!table) return;

        const cards = {};
        const activeIds = new Set();

        table.querySelectorAll('tr[data-id]').forEach((tr) => {
            const id = tr.dataset.id;
            const status = tr.dataset.status;
            cards[id] = tr;
            if (['queued', 'downloading', 'processing'].includes(status)) {
                activeIds.add(id);
            }
        });

        function updateRow(tr, d) {
            const bar = tr.querySelector('.bar > span');
            if (bar) bar.style.width = (Number(d.progress) || 0) + '%';

            const meta = tr.querySelector('.row-meta');
            if (meta) {
                meta.textContent = d.status === 'downloading' && d.speed
                    ? `${d.progress}% · ${d.speed}`
                    : `${d.progress}%`;
            }

            const pill = tr.querySelector('.status-pill');
            if (pill) {
                pill.className = 'status-pill status-' + statusKey(d.status);
                pill.innerHTML = pillHtml(d.status);
            }
        }

        async function poll() {
            for (const id of Array.from(activeIds)) {
                try {
                    const res = await api(ROUTES.status(id));
                    const d = res.data;
                    if (cards[id]) updateRow(cards[id], d);
                    if (d.is_finished) {
                        activeIds.delete(id);
                        if (d.status === 'completed') {
                            location.reload();
                        }
                    }
                } catch (e) {
                    /* abaikan */
                }
            }
        }

        if (activeIds.size) {
            setInterval(poll, 2500);
        }
    }

    window.YTD = { startHome, startDownloads };
})();
