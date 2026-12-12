const interval = 5000;

export default function examMonitor(initial, url, deps = {}) {
    const fetcher = deps.fetcher ?? ((...args) => fetch(...args));
    const later = deps.later ?? ((fn, ms) => setTimeout(fn, ms));
    const cancel = deps.cancel ?? (id => clearTimeout(id));
    const hidden = deps.hidden ?? (() => document.hidden);
    let timer = null, controller = null, disposed = false;
    let session = initial.session.id, page = initial.page, generation = 0;
    let query = '', violations = false, failures = 0, changed = false;
    let detailController = null, detailUrl = null;

    return {
        snapshot: initial, busy: false, stale: false, denied: false,
        search: '', violations: false, detailHtml: '', detailError: '', detailLoading: false,
        unblockRow: null, unblockError: '', actionBusy: false, actionNotice: '',
        notice: 'Terhubung',
        init() { this.schedule(interval); },
        schedule(ms) {
            if (timer !== null) cancel(timer);
            timer = null;
            if (!disposed && !this.denied && !hidden()) timer = later(() => this.refresh(), ms);
        },
        visibilityChanged() {
            if (hidden()) {
                this.schedule(interval);
                controller?.abort();
            } else if (this.busy) {
                changed = true;
            } else {
                this.refresh();
            }
        },
        selectSession(nextUrl, id) {
            if (session === id) return;
            url = nextUrl;
            session = id;
            page = 1;
            this.reloadSelection();
        },
        applyFilters() {
            query = this.search.trim();
            violations = this.violations;
            page = 1;
            this.reloadSelection();
        },
        goToPage(next) {
            page = next;
            this.reloadSelection();
        },
        reloadSelection() {
            generation++;
            this.denied = false;
            this.snapshot = null;
            this.notice = 'Memuat peserta…';
            failures = 0;
            if (this.busy) {
                changed = true;
                controller?.abort();
            } else {
                this.refresh();
            }
        },
        async refresh() {
            if (disposed || this.denied || this.busy || hidden()) return;
            if (timer !== null) cancel(timer);
            timer = null;
            const request = generation;
            const params = new URLSearchParams({roster: '1', page: String(page), q: query, violations: violations ? '1' : '0'});
            this.busy = true;
            controller = new AbortController();
            const active = controller;
            const timeout = later(() => active.abort(), 12000);
            try {
                const r = await fetcher(url + (url.includes('?') ? '&' : '?') + params, {
                    headers:{Accept:'application/json'}, credentials:'same-origin', cache:'no-store', signal:active.signal,
                });
                if (disposed || active.signal.aborted || request !== generation) return;
                if (r.redirected || [401,403,404,419].includes(r.status)) {
                    this.denied = true;
                    this.snapshot = null;
                    this.notice = 'Akses tidak tersedia. Masuk kembali atau pilih sesi lain.';
                    return;
                }
                if (!r.ok) throw new Error('poll failed');
                const next = await r.json();
                if (disposed || active.signal.aborted || request !== generation) return;
                if (next.session?.id !== session || !Number.isInteger(next.page) ||
                    !Array.isArray(next.rows) || typeof next.server_now !== 'string') throw new Error('invalid snapshot');
                page = next.page;
                this.snapshot = next;
                this.stale = false;
                failures = 0;
                this.notice = 'Terhubung';
            } catch {
                if (!disposed && request === generation && !hidden()) {
                    failures++;
                    this.stale = true;
                    this.notice = 'Pembaruan gagal. Mencoba kembali…';
                }
            } finally {
                cancel(timeout);
                controller = null;
                this.busy = false;
                if (changed && !disposed) {
                    changed = false;
                    this.refresh();
                } else {
                    this.schedule(Math.min(60000, interval * 2 ** Math.min(failures, 4)));
                }
            }
        },
        async openDetail(href) {
            this.clearDetail();
            detailUrl = href;
            this.detailLoading = true;
            if (!this.$refs.detailDialog.open) this.$refs.detailDialog.showModal();
            const active = new AbortController();
            detailController = active;
            try {
                const r = await fetcher(href + '?panel=1', {cache:'no-store', signal:active.signal});
                if (!r.ok || r.redirected) throw new Error('detail failed');
                const html = await r.text();
                if (!active.signal.aborted) this.detailHtml = html;
            } catch {
                if (!active.signal.aborted) this.detailError = 'Detail tidak dapat dimuat. Tutup dan coba lagi.';
            } finally {
                if (!active.signal.aborted) this.detailLoading = false;
            }
        },
        clearDetail() {
            detailController?.abort();
            detailUrl = null;
            this.detailHtml = '';
            this.detailError = '';
        },
        openUnblock(row) {
            this.unblockRow = row;
            this.unblockError = '';
            this.$refs.unblockForm.reset();
            this.$refs.unblockDialog.showModal();
        },
        async submitAction(event, inDetail) {
            if (this.actionBusy) return;
            const form = event.target;
            const action = event.submitter?.getAttribute('formaction') || form.action;
            const data = new FormData(form);
            const buttons = [...form.querySelectorAll('button[type="submit"]')];
            const origin = detailUrl;
            const errorField = inDetail ? 'detailError' : 'unblockError';
            this.actionBusy = true;
            this.actionNotice = '';
            this[errorField] = '';
            buttons.forEach(button => button.disabled = true);
            try {
                const r = await fetcher(action, {method:'POST', body:data, headers:{Accept:'application/json','X-CBT-Monitoring':'1'}, credentials:'same-origin'});
                if (!r.ok || r.redirected) {
                    this[errorField] = r.status === 409
                        ? 'Tindakan tidak lagi berlaku. Periksa status peserta terbaru.'
                        : 'Tindakan gagal. Periksa alasan dan sesi masuk Anda.';
                    return;
                }
                this.actionNotice = (await r.json()).message;
                if (!inDetail) this.$refs.unblockDialog.close();
                if (inDetail && origin === detailUrl && this.$refs.detailDialog.open) this.openDetail(origin);
            } catch {
                this[errorField] = 'Tindakan belum dapat dikonfirmasi. Periksa koneksi dan status peserta.';
            } finally {
                this.actionBusy = false;
                buttons.forEach(button => button.disabled = false);
                if (this.busy) changed = true;
                else this.refresh();
            }
        },
        destroy() {
            disposed = true;
            if (timer !== null) cancel(timer);
            timer = null;
            controller?.abort();
            this.clearDetail();
        },
        clock(seconds) {
            if (seconds == null) return '—';
            const s = Math.max(0, Math.floor(seconds));
            return String(Math.floor(s / 60)).padStart(2,'0') + ':' + String(s % 60).padStart(2,'0');
        },
        localTime(iso) {
            if (!iso || !this.snapshot) return '—';
            return new Intl.DateTimeFormat('id-ID',{timeZone:this.snapshot.session.timezone,dateStyle:'short',timeStyle:'medium'}).format(new Date(iso));
        },
    };
}
