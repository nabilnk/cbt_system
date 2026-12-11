// No answer, token or browser identifier is persisted in localStorage/sessionStorage.
// A request remains immutable until its acknowledgement or a definite rejection.
export default function examAutosave() {
    return {
        ready: false, initial: 0, remaining: 0, anchor: 0, timer: null,
        attemptId: 0, revision: 0, position: 0, total: 0, answered: 0,
        endpoint: '', baseUrl: '', type: '', csrf: '', dirty: false,
        fragmentUrl: '', navigationMode: 'free', destination: null, navigationController: null,
        contentZoom: 100, fontSize: 100,
        flight: null, busy: false, intent: null, fatal: false, invalid: false,
        leaving: false, offline: false, message: '', debounce: null, retry: null,
        retryDelay: 1000, controller: null, stopped: false,
        onOnline: null, onOffline: null, onUnload: null, onPageShow: null,
        securityRequired: false, securityBlocked: false, securityEpoch: 0, violationTotal: 0, violationCycle: 0, tolerance: 0,
        securityEndpoint: '', securityMessage: '', securityArmed: false, securityFullscreen: false, securityVisible: true,
        securityIncident: false, securityPending: null, securityBusy: false, securityError: false, securityLeaving: false,
        securityTimer: null, securityController: null, onFullscreen: null, onVisibility: null, onPageHide: null,
        finishEndpoint: '', completionUrl: '', submitThreshold: -1, finishing: false, finishUncertain: false,
        finishDone: false, finishMessage: '', finishController: null, finishTimeoutTried: false, serverDeadline: 0,

        init() {
            const d = this.$el.dataset;
            this.initial = this.remaining = Number(d.remaining);
            this.anchor = performance.now();
            this.serverDeadline = Date.parse(d.deadlineAt);
            this.attemptId = Number(d.attempt); this.revision = Number(d.revision);
            this.position = Number(d.position); this.total = Number(d.total);
            this.answered = Number(d.answered); this.endpoint = d.endpoint;
            this.baseUrl = d.baseUrl; this.type = d.questionType;
            this.fragmentUrl = d.fragmentUrl; this.navigationMode = d.navigationMode;
            this.finishEndpoint = d.finishEndpoint || ''; this.completionUrl = d.completionUrl || '';
            this.submitThreshold = Number(d.submitThreshold ?? -1);
            this.offline = !navigator.onLine;
            this.initSecurity(d);
            this.message = d.saved === '1' ? 'Jawaban tersimpan.' : 'Belum ada jawaban tersimpan.';
            this.onOnline = () => { this.offline = false; if (this.remaining === 0) { this.finishTimeoutTried = false; this.maybeTimeout(); return; } this.sendSecurity(); if (!this.invalid && !this.fatal) this.retryNow(); };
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
                this.csrf = this.$refs.answerForm?.querySelector('[name="_token"]')?.value ?? this.$refs.finishCsrf?.value ?? '';
                this.ready = !!(this.$refs.answerForm && this.csrf && globalThis.crypto?.getRandomValues && globalThis.fetch);
                this.maybeTimeout();
            });
        },
        destroy() {
            this.stopped = true;
            clearInterval(this.timer); clearTimeout(this.debounce); clearTimeout(this.retry);
            this.controller?.abort(); this.finishController?.abort(); this.navigationController?.abort();
            clearTimeout(this.securityTimer); this.securityController?.abort();
            if (this.onFullscreen) document.removeEventListener('fullscreenchange', this.onFullscreen);
            if (this.onVisibility) document.removeEventListener('visibilitychange', this.onVisibility);
            if (this.onPageHide) window.removeEventListener('pagehide', this.onPageHide);
            window.removeEventListener('online', this.onOnline);
            window.removeEventListener('offline', this.onOffline);
            window.removeEventListener('beforeunload', this.onUnload);
            window.removeEventListener('pageshow', this.onPageShow);
        },
        applyHeartbeat(a) {
            if (this.stopped || this.leaving || this.finishDone || a.attempt_id !== this.attemptId || a.status !== 'in_progress') return;
            // Block/unblock changes access; do not silently adopt a newer revision or epoch.
            if (a.epoch !== this.securityEpoch || a.blocked !== this.securityBlocked) {
                this.securityBlocked = a.blocked; this.securityError = true;
                this.stop(a.blocked ? 'Akses ujian diblokir. Hubungi pengawas.' : 'Akses telah berubah. Muat ulang dari server.');
            }
            const deadline = Date.parse(a.deadline_at);
            if (Number.isFinite(deadline) && deadline > this.serverDeadline) {
                this.serverDeadline = deadline; this.submitThreshold = a.submit_threshold;
                this.initial = this.remaining = a.remaining_seconds; this.anchor = performance.now();
                clearInterval(this.timer); this.timer = setInterval(() => this.tick(), 250);
                // Never resume editing automatically when a submission is uncertain.
                if (!this.fatal && !this.finishUncertain && !this.finishing) { this.finishTimeoutTried = false; this.finishMessage = 'Tambahan waktu diterima.'; this.pump(); }
            }
        },
        heartbeatDenied() {
            if (!this.leaving && !this.finishDone && this.remaining > 0) this.stop('Akses atau waktu telah berubah. Muat ulang dari server.');
        },
        tick() {
            this.remaining = Math.max(0, Math.ceil(this.initial - (performance.now() - this.anchor) / 1000));
            if (this.remaining === 0) {
                clearTimeout(this.debounce); clearTimeout(this.retry); clearInterval(this.timer);
                this.navigationController?.abort();
                const dialog = this.$refs?.submitDialog;
                if (dialog?.open) dialog.close();
                if (this.pending()) this.message = 'Waktu habis. Perubahan yang belum dikonfirmasi tidak dapat dijamin tersimpan.';
                this.maybeTimeout();
            }
        },
        display() { return String(Math.floor(this.remaining / 60)).padStart(2, '0') + ':' + String(this.remaining % 60).padStart(2, '0'); },
        pending() { return this.dirty || this.flight !== null || this.intent !== null; },
        locked() { return this.finishing || this.finishUncertain || this.securityLocked() || this.remaining === 0 || this.fatal || this.intent !== null || this.destination !== null || this.leaving; },
        canFinish() {
            return !!(this.finishEndpoint && this.ready && !this.locked() && !this.pending() && !this.busy &&
                navigator.onLine && this.submitThreshold >= 0 && this.remaining <= this.submitThreshold);
        },
        maybeTimeout() {
            if (!this.finishEndpoint || !this.csrf || this.remaining !== 0 || this.finishDone || this.finishing ||
                this.finishTimeoutTried || this.stopped || this.leaving || !navigator.onLine) return;
            this.finishTimeoutTried = true;
            void this.finishExam(true);
        },
        openFinish() {
            if (this.canFinish()) this.$refs.submitDialog.showModal();
        },
        async finishExam(automatic = false) {
            if (!this.finishEndpoint || !this.csrf || this.finishing || this.finishDone || this.leaving || this.stopped || !navigator.onLine) return;
            if (automatic) { if (this.remaining !== 0) return; }
            else if (!this.canFinish()) return;
            this.finishing = true; this.finishMessage = 'Memeriksa pengumpulan…';
            this.finishController = new AbortController();
            const timer = setTimeout(() => this.finishController?.abort(), 12000);
            try {
                const response = await fetch(this.finishEndpoint, {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    body: JSON.stringify({ attempt_id: this.attemptId, revision: this.revision, intent: automatic ? 'timeout' : 'manual', confirm: 1 }),
                    signal: this.finishController.signal
                });
                if (this.stopped) return;
                if (!response.ok) {
                    this.finishMessage = 'Pengumpulan belum dikonfirmasi. Periksa status dari server.';
                    // Even a rejected response can race with the scheduler. Do not blindly resume editing.
                    this.finishUncertain = true; return;
                }
                const ack = await response.json();
                if (ack.attempt_id !== this.attemptId || !['submitted', 'auto_submitted'].includes(ack.status) || ack.redirect_url !== this.completionUrl) throw new Error('invalid ACK');
                this.finishDone = true; this.leaving = true; this.securityLeaving = true;
                this.finishMessage = 'Ujian telah dikumpulkan.';
                window.location.assign(this.completionUrl);
            } catch (_) {
                if (!this.stopped) { this.finishUncertain = true; this.finishMessage = 'Konfirmasi pengumpulan belum diterima. Periksa status dari server.'; }
            } finally { clearTimeout(timer); this.finishController = null; this.finishing = false; }
        },
        // Browser observations are signals, not trusted proof of the student's intent.
        initSecurity(d) {
            this.securityRequired = d.securityRequired === '1';
            if (!this.securityRequired) return;
            this.securityBlocked = d.blocked === '1';
            this.securityEpoch = Number(d.securityEpoch);
            this.violationTotal = Number(d.violationTotal);
            this.violationCycle = Number(d.violationCycle);
            this.tolerance = Number(d.tolerance);
            this.securityEndpoint = d.securityEndpoint;
            this.securityMessage = this.securityBlocked ? 'Akses ujian diblokir. Hubungi pengawas.' : 'Masuk fullscreen untuk melanjutkan.';
            if (this.securityBlocked || this.remaining === 0) return;
            this.onFullscreen = () => this.observeSecurity();
            this.onVisibility = () => this.observeSecurity();
            this.onPageHide = () => { this.securityLeaving = true; clearTimeout(this.securityTimer); };
            document.addEventListener('fullscreenchange', this.onFullscreen);
            document.addEventListener('visibilitychange', this.onVisibility);
            window.addEventListener('pagehide', this.onPageHide);
        },
        securityLocked() {
            return this.securityRequired && (this.securityBlocked || this.securityError || !this.securityArmed || !this.securityFullscreen || !this.securityVisible || this.securityPending !== null);
        },
        async enterFullscreen() {
            if (!this.securityRequired || this.securityBlocked || this.securityError || this.remaining === 0) return;
            if (!this.ready || !document.fullscreenEnabled || !document.documentElement.requestFullscreen) {
                this.securityMessage = 'Browser tidak mendukung persyaratan ujian. Gunakan browser yang didukung dan hubungi pengawas.';
                return;
            }
            try {
                if (!document.fullscreenElement) await document.documentElement.requestFullscreen();
                this.observeSecurity();
            } catch (_) { this.securityMessage = 'Fullscreen belum aktif. Coba lagi atau hubungi pengawas.'; }
        },
        observeSecurity() {
            if (!this.securityRequired || this.securityBlocked || this.securityError || this.remaining === 0 || this.leaving || this.securityLeaving || this.stopped) return;
            this.securityFullscreen = !!document.fullscreenElement;
            this.securityVisible = document.visibilityState === 'visible';
            if (this.securityFullscreen && this.securityVisible) {
                this.securityArmed = true;
                if (!this.securityPending) {
                    this.securityIncident = false;
                    this.securityMessage = 'Fullscreen aktif.';
                    if (this.destination === null) this.pump();
                    else if (!this.busy) this.retryNavigation();
                }
                return;
            }
            // Do not punish initial loading or a denied fullscreen permission.
            if (!this.securityArmed) return;
            if (!this.securityIncident) {
                this.securityIncident = true;
                this.securityPending = {
                    attempt_id: this.attemptId, epoch: this.securityEpoch, event_id: this.uuid(),
                    kind: this.securityVisible ? 'fullscreen_exit' : 'visibility_hidden'
                };
                this.securityMessage = 'Aktivitas terdeteksi. Tunggu konfirmasi dan kembali ke fullscreen.';
                // Full-page navigation in 5.5 may cause fullscreen/visibility events.
                // Short grace lets a deliberate acknowledged navigation or pagehide cancel a false report.
                this.securityTimer = setTimeout(() => this.sendSecurity(), 300);
            }
        },
        async sendSecurity() {
            if (!this.securityPending || this.securityBusy || this.securityBlocked || this.securityError || this.leaving || this.securityLeaving || this.stopped || this.remaining === 0) return;
            if (!navigator.onLine) { this.securityMessage = 'Koneksi terputus. Laporan menunggu pengiriman.'; return; }
            clearTimeout(this.securityTimer);
            const event = this.securityPending;
            this.securityBusy = true;
            this.securityController = new AbortController();
            const timer = setTimeout(() => this.securityController?.abort(), 8000);
            try {
                const r = await fetch(this.securityEndpoint, {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    body: JSON.stringify(event), signal: this.securityController.signal
                });
                if (this.stopped || this.securityLeaving) return;
                if (r.status === 429 || r.status === 408 || r.status >= 500) throw new Error('retry');
                if (!r.ok) { this.securityError = true; this.stop('Akses telah berubah. Muat ulang halaman atau hubungi pengawas.'); return; }
                const ack = await r.json();
                if (ack.event_id !== event.event_id || ack.epoch !== event.epoch || typeof ack.blocked !== 'boolean' ||
                    !Number.isInteger(ack.total) || !Number.isInteger(ack.cycle) || !Number.isInteger(ack.tolerance)) {
                    this.securityError = true; this.stop('Konfirmasi pengawasan tidak sesuai. Muat ulang halaman.'); return;
                }
                this.violationTotal = ack.total; this.violationCycle = ack.cycle; this.tolerance = ack.tolerance;
                this.securityPending = null; this.securityBlocked = ack.blocked;
                if (ack.blocked) { this.securityMessage = 'Akses ujian diblokir. Hubungi pengawas.'; this.stop(this.securityMessage); return; }
                this.securityMessage = ack.counted ? 'Peringatan tercatat. Kembali ke fullscreen untuk melanjutkan.' : 'Laporan digabung. Kembali ke fullscreen untuk melanjutkan.';
                if (this.securityFullscreen && this.securityVisible) { this.securityIncident = false; this.pump(); }
            } catch (_) {
                if (!this.stopped && !this.securityLeaving && this.remaining > 0) {
                    this.securityMessage = 'Konfirmasi belum diterima. Laporan akan dikirim kembali.';
                    this.securityTimer = setTimeout(() => this.sendSecurity(), 2000);
                }
            } finally { clearTimeout(timer); this.securityController = null; this.securityBusy = false; }
        },
        uuid() {
            const bytes = crypto.getRandomValues(new Uint8Array(16));
            bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
            const h = Array.from(bytes, v => v.toString(16).padStart(2, '0')).join('');
            return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
        },
        collect() {
            const form = this.$refs.answerForm;
            let answer = null;
            if (this.type === 'single_choice') answer = form.querySelector('[name="answer"]:checked')?.value || null;
            else if (this.type === 'multiple_choice') answer = Array.from(form.querySelectorAll('[name="answer[]"]:checked'), el => el.value);
            else if (['categorical', 'matching'].includes(this.type)) {
                answer = {};
                for (const el of form.querySelectorAll('select[name^="answer["]')) {
                    const key = el.name.slice(7, -1); if (el.value !== '') answer[key] = el.value;
                }
                if (Object.keys(answer).length === 0) answer = null;
            } else answer = form.querySelector('textarea[name="answer"]')?.value ?? null;
            return { answer, flagged: !!this.$refs.flag?.checked };
        },
        changed() {
            if (!this.ready || this.locked()) return;
            this.dirty = true; this.invalid = false;
            this.message = this.offline ? 'Koneksi terputus. Jawaban menunggu pengiriman.' : 'Perubahan belum tersimpan.';
            clearTimeout(this.debounce);
            this.debounce = setTimeout(() => this.pump(), 600);
        },
        submit(event) {
            if (this.securityLocked()) { event.preventDefault(); return; }
            if (!this.ready) return; // existing HTML POST fallback
            event.preventDefault();
            if (this.locked()) return;
            this.invalid = false; this.dirty = true;
            if (event.submitter?.value === 'next') this.intent = { action: 'next', target: null };
            clearTimeout(this.debounce); this.pump();
        },
        go(event, target) {
            if (this.securityLocked()) { event.preventDefault(); return; }
            if (!this.ready) return; // existing GET fallback
            // Do not navigate away with unsaved edits, even on Ctrl+click.
            event.preventDefault();
            if (this.locked() || target === this.position) return;
            this.invalid = false; this.intent = { action: 'go', target: Number(target) };
            clearTimeout(this.debounce); this.pump();
        },
        next() {
            if (!this.ready || this.locked() || this.position >= this.total) return;
            this.invalid = false; this.intent = { action: 'next', target: null };
            clearTimeout(this.debounce); this.pump();
        },
        retryNow() {
            if (!this.ready || this.fatal || this.remaining === 0) return;
            if (this.destination !== null) { if (!this.busy) this.retryNavigation(); return; }
            this.invalid = false; clearTimeout(this.retry); this.pump();
        },
        async retryNavigation() {
            if (this.destination === null || this.navigationController || this.securityLocked() ||
                this.stopped || this.fatal || this.remaining === 0 || !navigator.onLine) return;
            const destination = this.destination;
            const controller = new AbortController();
            this.navigationController = controller;
            const timer = setTimeout(() => controller.abort(), 12000);
            try {
                const response = await fetch(`${this.fragmentUrl.replace(/\/$/, '')}/${destination}`, {
                    credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal,
                    headers: { Accept: 'application/json' }
                });
                if ([401,403,404,409,423].includes(response.status)) {
                    this.stop('Soal tidak dapat dibuka karena akses, posisi, atau waktu telah berubah. Periksa akses dari server.');
                    return;
                }
                if (!response.ok) throw new Error('Content unavailable');
                const data = await response.json();
                if (this.stopped || this.finishDone || this.fatal || this.remaining === 0 || this.securityLocked()) return;
                if (data.attempt_id !== this.attemptId || data.position !== destination || data.revision !== this.revision ||
                    data.epoch !== this.securityEpoch || typeof data.html !== 'string' || !data.endpoint || !data.type) {
                    this.stop('Isi soal tidak sesuai dengan konfirmasi terakhir. Periksa akses dari server.');
                    return;
                }
                this.replaceQuestion(data);
                this.destination = null;
                this.message = 'Soal siap dikerjakan.';
            } catch (_) {
                if (!this.stopped && this.remaining > 0) this.message = 'Jawaban tersimpan. Soal belum dapat dibuka. Coba buka kembali.';
            } finally {
                clearTimeout(timer);
                this.navigationController = null;
            }
        },
        replaceQuestion(data) {
            const root = this.$refs.questionContent;
            this.position = data.position; this.endpoint = data.endpoint; this.type = data.type;
            window.Alpine.mutateDom(() => {
                Array.from(root.children).forEach(element => window.Alpine.destroyTree(element));
                root.innerHTML = data.html;
                Array.from(root.children).forEach(element => window.Alpine.initTree(element));
            });
            window.history.replaceState(null, '', `${this.baseUrl.replace(/\/$/, '')}/${this.position}`);
            root.dispatchEvent(new CustomEvent('exam-question-rendered', { bubbles: true }));
            root.focus({ preventScroll: true });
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
            if (this.destination !== null || this.finishing || this.finishUncertain || this.securityLocked() || !this.ready || this.stopped || this.busy || this.fatal || this.invalid || this.leaving || this.remaining === 0) return;
            if (!this.pending()) return;
            if (!navigator.onLine) { this.offline = true; this.message = 'Koneksi terputus. Jawaban menunggu pengiriman.'; return; }
            clearTimeout(this.retry); clearTimeout(this.debounce);
            if (!this.flight) {
                const move = this.intent ?? { action: 'save', target: null };
                // Freeze body as a string; edits while sending must get a new request_id after ACK.
                const payload = {
                    attempt_id: this.attemptId, revision: this.revision, request_id: this.uuid(),
                    ...this.collect(), action: move.action, target: move.target
                };
                this.flight = {
                    body: JSON.stringify(payload), id: payload.request_id, revision: payload.revision,
                    destination: move.action === 'next' ? this.position + 1 : move.action === 'go' ? move.target : this.position,
                    moves: move.action !== 'save'
                };
                this.dirty = false;
            }
            const sent = this.flight;
            this.busy = true; this.message = 'Menyimpan…';
            this.controller = new AbortController();
            const timeout = setTimeout(() => this.controller?.abort(), 12000);
            try {
                const response = await fetch(this.endpoint, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    body: sent.body, signal: this.controller.signal, cache: 'no-store', redirect: 'error'
                });
                if (this.stopped || this.finishDone || (this.finishing && this.remaining === 0)) return;
                if (response.status === 429 || response.status === 408 || response.status >= 500) { this.scheduleRetry(); return; }
                if (response.status === 422) {
                    this.flight = null; this.dirty = true; this.intent = null; this.invalid = true;
                    const data = await response.json().catch(() => ({}));
                    this.message = Object.values(data.errors ?? {}).flat()[0] ?? 'Jawaban belum dapat disimpan. Periksa isian.';
                    return;
                }
                if (!response.ok) {
                    if (response.status === 423) { this.securityBlocked = true; this.securityMessage = 'Akses ujian diblokir. Hubungi pengawas.'; }
                    this.stop(response.status === 409 ? 'Data atau waktu ujian telah berubah. Muat ulang halaman; perubahan belum dikonfirmasi.' : 'Akses tidak tersedia. Hubungi pengawas atau muat ulang halaman.');
                    return;
                }
                const ack = await response.json();
                if (ack.request_id !== sent.id || ack.attempt_id !== this.attemptId || ack.revision !== sent.revision + 1 ||
                    ack.position !== sent.destination || ack.question_position !== this.position ||
                    typeof ack.question_answered !== 'boolean' || typeof ack.question_flagged !== 'boolean' ||
                    !Number.isInteger(ack.answered) || ack.answered < 0 || ack.answered > this.total) {
                    this.stop('Konfirmasi server tidak sesuai. Muat ulang halaman.'); return;
                }
                if (ack.current_revision !== ack.revision) {
                    this.stop('Data telah berubah di halaman lain. Muat ulang halaman.'); return;
                }
                this.revision = ack.revision; this.answered = ack.answered;
                const tile = this.$root.querySelector(`[data-question-position="${ack.question_position}"]`);
                if (tile) {
                    tile.dataset.answered = ack.question_answered ? '1' : '0';
                    tile.dataset.flagged = ack.question_flagged ? '1' : '0';
                    tile.setAttribute('aria-label', `Soal ${ack.question_position}${ack.question_answered ? ', terjawab' : ''}${ack.question_flagged ? ', ragu-ragu' : ''}`);
                    const label = tile.querySelector('[data-flag-label]'); if (label) label.hidden = !ack.question_flagged;
                }
                this.flight = null; this.retryDelay = 1000;
                if (sent.moves) {
                    this.intent = null;
                    this.destination = ack.position;
                    this.message = 'Jawaban tersimpan. Membuka soal…';
                    await this.retryNavigation();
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
