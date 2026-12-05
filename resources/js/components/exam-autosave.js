// No answer, token or browser identifier is persisted in localStorage/sessionStorage.
// A request remains immutable until its acknowledgement or a definite rejection.
export default function examAutosave() {
    return {
        ready: false, initial: 0, remaining: 0, anchor: 0, timer: null,
        attemptId: 0, revision: 0, position: 0, total: 0, answered: 0,
        endpoint: '', baseUrl: '', type: '', csrf: '', dirty: false,
        flight: null, busy: false, intent: null, fatal: false, invalid: false,
        leaving: false, offline: false, message: '', debounce: null, retry: null,
        retryDelay: 1000, controller: null, stopped: false,
        onOnline: null, onOffline: null, onUnload: null, onPageShow: null,

        init() {
            const d = this.$el.dataset;
            this.initial = this.remaining = Number(d.remaining);
            this.anchor = performance.now();
            this.attemptId = Number(d.attempt); this.revision = Number(d.revision);
            this.position = Number(d.position); this.total = Number(d.total);
            this.answered = Number(d.answered); this.endpoint = d.endpoint;
            this.baseUrl = d.baseUrl; this.type = d.questionType;
            this.offline = !navigator.onLine;
            this.message = d.saved === '1' ? 'Jawaban tersimpan.' : 'Belum ada jawaban tersimpan.';
            this.onOnline = () => { this.offline = false; if (!this.invalid && !this.fatal) this.pump(); };
            this.onOffline = () => { this.offline = true; if (this.pending()) this.message = 'Koneksi terputus. Jawaban menunggu pengiriman.'; };
            this.onUnload = e => { if (this.pending() && !this.leaving) { e.preventDefault(); e.returnValue = ''; } };
            // BFCache must not resurrect an old revision after moving to another question.
            this.onPageShow = e => { if (e.persisted) { this.fatal = true; this.message = 'Muat ulang halaman untuk mengambil jawaban terakhir dari server.'; } };
            window.addEventListener('online', this.onOnline);
            window.addEventListener('offline', this.onOffline);
            window.addEventListener('beforeunload', this.onUnload);
            window.addEventListener('pageshow', this.onPageShow);
            this.timer = setInterval(() => this.tick(), 250);
            // If crypto is unavailable, keep the manual form working rather than weak IDs.
            this.$nextTick(() => {
                this.csrf = this.$refs.answerForm?.querySelector('[name="_token"]')?.value ?? '';
                this.ready = !!(this.$refs.answerForm && this.csrf && globalThis.crypto?.getRandomValues && globalThis.fetch);
            });
        },
        destroy() {
            this.stopped = true;
            clearInterval(this.timer); clearTimeout(this.debounce); clearTimeout(this.retry);
            this.controller?.abort();
            window.removeEventListener('online', this.onOnline);
            window.removeEventListener('offline', this.onOffline);
            window.removeEventListener('beforeunload', this.onUnload);
            window.removeEventListener('pageshow', this.onPageShow);
        },
        tick() {
            this.remaining = Math.max(0, Math.ceil(this.initial - (performance.now() - this.anchor) / 1000));
            if (this.remaining === 0) {
                clearTimeout(this.debounce); clearTimeout(this.retry); clearInterval(this.timer);
                if (this.pending()) this.message = 'Waktu habis. Perubahan yang belum dikonfirmasi tidak dapat dijamin tersimpan.';
            }
        },
        display() { return String(Math.floor(this.remaining / 60)).padStart(2,'0') + ':' + String(this.remaining % 60).padStart(2,'0'); },
        pending() { return this.dirty || this.flight !== null || this.intent !== null; },
        locked() { return this.remaining === 0 || this.fatal || this.intent !== null || this.leaving; },
        uuid() {
            const bytes = crypto.getRandomValues(new Uint8Array(16));
            bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
            const h = Array.from(bytes, v => v.toString(16).padStart(2,'0')).join('');
            return `${h.slice(0,8)}-${h.slice(8,12)}-${h.slice(12,16)}-${h.slice(16,20)}-${h.slice(20)}`;
        },
        collect() {
            const form = this.$refs.answerForm;
            let answer = null;
            if (this.type === 'single_choice') answer = form.querySelector('[name="answer"]:checked')?.value || null;
            else if (this.type === 'multiple_choice') answer = Array.from(form.querySelectorAll('[name="answer[]"]:checked'), el => el.value);
            else if (['categorical','matching'].includes(this.type)) {
                answer = {};
                for (const el of form.querySelectorAll('select[name^="answer["]')) {
                    const key = el.name.slice(7,-1); if (el.value !== '') answer[key] = el.value;
                }
                if (Object.keys(answer).length === 0) answer = null;
            } else answer = form.querySelector('textarea[name="answer"]')?.value ?? null;
            return {answer, flagged: !!this.$refs.flag?.checked};
        },
        changed() {
            if (!this.ready || this.locked()) return;
            this.dirty = true; this.invalid = false;
            this.message = this.offline ? 'Koneksi terputus. Jawaban menunggu pengiriman.' : 'Perubahan belum tersimpan.';
            clearTimeout(this.debounce);
            this.debounce = setTimeout(() => this.pump(), 600);
        },
        submit(event) {
            if (!this.ready) return; // existing HTML POST fallback
            event.preventDefault();
            if (this.locked()) return;
            this.invalid = false; this.dirty = true;
            if (event.submitter?.value === 'next') this.intent = {action:'next', target:null};
            clearTimeout(this.debounce); this.pump();
        },
        go(event, target) {
            if (!this.ready) return; // existing GET fallback
            // Do not navigate away with unsaved edits, even on Ctrl+click.
            event.preventDefault();
            if (this.locked() || target === this.position) return;
            this.invalid = false; this.intent = {action:'go', target:Number(target)};
            clearTimeout(this.debounce); this.pump();
        },
        retryNow() {
            if (!this.ready || this.fatal || this.remaining === 0) return;
            this.invalid = false; clearTimeout(this.retry); this.pump();
        },
        stop(message) {
            this.fatal = true; this.message = message;
            clearTimeout(this.retry); clearTimeout(this.debounce);
        },
        scheduleRetry() {
            if (this.stopped || this.fatal || this.remaining === 0) return;
            clearTimeout(this.retry);
            if (!navigator.onLine) { this.offline = true; this.message = 'Koneksi terputus. Jawaban menunggu pengiriman.'; return; }
            this.message = 'Belum ada konfirmasi server. Mencoba kembali…';
            this.retry = setTimeout(() => this.pump(), this.retryDelay);
            this.retryDelay = Math.min(15000, this.retryDelay * 2);
        },
        async pump() {
            this.tick();
            if (!this.ready || this.stopped || this.busy || this.fatal || this.invalid || this.leaving || this.remaining === 0) return;
            if (!this.pending()) return;
            if (!navigator.onLine) { this.offline = true; this.message = 'Koneksi terputus. Jawaban menunggu pengiriman.'; return; }
            clearTimeout(this.retry); clearTimeout(this.debounce);
            if (!this.flight) {
                const move = this.intent ?? {action:'save',target:null};
                // Freeze body as a string; edits while sending must get a new request_id after ACK.
                const payload = {attempt_id:this.attemptId, revision:this.revision, request_id:this.uuid(),
                    ...this.collect(), action:move.action, target:move.target};
                this.flight = {body:JSON.stringify(payload), id:payload.request_id, revision:payload.revision,
                    destination:move.action === 'next' ? this.position+1 : move.action === 'go' ? move.target : this.position,
                    moves:move.action !== 'save'};
                this.dirty = false;
            }
            const sent = this.flight;
            this.busy = true; this.message = 'Menyimpan…';
            this.controller = new AbortController();
            const timeout = setTimeout(() => this.controller?.abort(), 12000);
            try {
                const response = await fetch(this.endpoint, {method:'POST', credentials:'same-origin',
                    headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':this.csrf},
                    body:sent.body, signal:this.controller.signal, cache:'no-store', redirect:'error'});
                if (this.stopped) return;
                if (response.status === 429 || response.status === 408 || response.status >= 500) { this.scheduleRetry(); return; }
                if (response.status === 422) {
                    this.flight = null; this.dirty = true; this.intent = null; this.invalid = true;
                    const data = await response.json().catch(() => ({}));
                    this.message = Object.values(data.errors ?? {}).flat()[0] ?? 'Jawaban belum dapat disimpan. Periksa isian.';
                    return;
                }
                if (!response.ok) {
                    this.stop(response.status === 409 ? 'Data atau waktu ujian telah berubah. Muat ulang halaman; perubahan belum dikonfirmasi.' : 'Akses tidak tersedia. Hubungi pengawas atau muat ulang halaman.');
                    return;
                }
                const ack = await response.json();
                if (ack.request_id !== sent.id || ack.attempt_id !== this.attemptId || ack.revision !== sent.revision+1 ||
                    ack.position !== sent.destination || ack.question_position !== this.position ||
                    typeof ack.question_answered !== 'boolean' || typeof ack.question_flagged !== 'boolean' ||
                    !Number.isInteger(ack.answered) || ack.answered < 0 || ack.answered > this.total) {
                    this.stop('Konfirmasi server tidak sesuai. Muat ulang halaman.'); return;
                }
                if (ack.current_revision !== ack.revision) {
                    this.stop('Data telah berubah di halaman lain. Muat ulang halaman.'); return;
                }
                this.revision = ack.revision; this.answered = ack.answered;
                const tile = this.$el.querySelector(`[data-question-position="${ack.question_position}"]`);
                if (tile) {
                    tile.dataset.answered = ack.question_answered ? '1' : '0';
                    tile.dataset.flagged = ack.question_flagged ? '1' : '0';
                    tile.setAttribute('aria-label', `Soal ${ack.question_position}${ack.question_answered ? ', terjawab' : ''}${ack.question_flagged ? ', ragu-ragu' : ''}`);
                    const label = tile.querySelector('[data-flag-label]'); if (label) label.hidden = !ack.question_flagged;
                }
                this.flight = null; this.retryDelay = 1000;
                if (sent.moves) {
                    this.intent = null; this.leaving = true;
                    this.message = 'Tersimpan. Membuka soal…';
                    window.location.assign(`${this.baseUrl.replace(/\/$/,'')}/${ack.position}`);
                    return;
                }
                this.message = this.pending() ? 'Perubahan menunggu pengiriman.' : 'Jawaban tersimpan.';
            } catch (error) {
                if (!this.stopped) this.scheduleRetry();
            } finally {
                clearTimeout(timeout); this.controller = null; this.busy = false;
                // A queued edit/navigation is sent after ACK, never using an old revision.
                if (!this.stopped && !this.flight && !this.invalid && !this.fatal && !this.leaving && this.pending()) {
                    clearTimeout(this.debounce); this.debounce = setTimeout(() => this.pump(), this.intent ? 0 : 600);
                }
            }
        },
    };
}