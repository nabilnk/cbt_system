export default function studentExamPortal(initial, pending, statusUrl) {
    let resultRequest, timer, disposed = false;
    return {
        available: initial, pending, refreshing: false, tokenAction: '', tokenError: '', tokenBusy: false,
        result: null, resultError: '', resultLoading: false,
        init() {
            if (pending.length) timer = setInterval(() => this.refreshResults(), 30000);
        },
        destroy() {
            disposed = true;
            clearInterval(timer);
            resultRequest?.abort();
        },
        async refreshResults() {
            if (document.hidden || this.refreshing) return;
            this.refreshing = true;
            try {
                const response = await fetch(statusUrl, {headers:{Accept:'application/json'}, cache:'no-store'});
                if (!response.ok || response.redirected) return;
                const data = await response.json();
                if (!disposed && Array.isArray(data.available)) {
                    this.available = data.available;
                    if (this.pending.every(id => this.available.includes(id))) clearInterval(timer);
                }
            } catch {
                // Retry on the next interval while there are pending results.
            } finally {
                this.refreshing = false;
            }
        },
        openToken(action) {
            this.tokenAction = action;
            this.tokenError = '';
            this.$refs.tokenDialog.showModal();
            this.$refs.tokenInput.focus();
        },
        async admit(event) {
            if (this.tokenBusy || !this.tokenAction) return;
            this.tokenBusy = true;
            this.tokenError = '';
            try {
                const response = await fetch(this.tokenAction, {method:'POST', body:new FormData(event.target),
                    headers:{Accept:'application/json','X-CBT-Dashboard':'1'}, cache:'no-store'});
                if (response.status === 422) {
                    const {errors} = await response.json();
                    this.tokenError = Object.values(errors ?? {}).flat()[0] ?? 'Periksa kembali token ujian.';
                } else if (response.status === 429) {
                    this.tokenError = 'Terlalu banyak percobaan. Tunggu sebentar sebelum mencoba lagi.';
                } else if (!response.ok || response.redirected) {
                    this.tokenError = 'Akses belum dapat diverifikasi. Periksa sesi masuk dan coba lagi.';
                } else {
                    const {next} = await response.json();
                    if (typeof next !== 'string') throw new Error('Missing preparation URL');
                    location.assign(next);
                    return;
                }
            } catch {
                this.tokenError = 'Verifikasi belum dapat dilakukan. Periksa koneksi dan coba lagi.';
            }
            this.$refs.tokenInput.value = '';
            this.tokenBusy = false;
            this.$refs.tokenInput.focus();
        },
        async openResult(url, id) {
            resultRequest?.abort();
            const request = new AbortController();
            resultRequest = request;
            this.result = null;
            this.resultError = '';
            this.resultLoading = true;
            this.$refs.resultDialog.showModal();
            try {
                const response = await fetch(url, {headers:{Accept:'application/json'}, cache:'no-store', signal:request.signal});
                if (request.signal.aborted) return;
                if (!response.ok || response.redirected) {
                    if (response.status === 404) this.available = this.available.filter(attempt => attempt !== id);
                    throw new Error('Result unavailable');
                }
                const result = await response.json();
                if (!request.signal.aborted) this.result = result;
            } catch {
                if (!request.signal.aborted) this.resultError = 'Hasil ujian belum dapat ditampilkan.';
            } finally {
                if (!request.signal.aborted) this.resultLoading = false;
            }
        },
        closeResult() {
            resultRequest?.abort();
            this.result = null;
            this.resultError = '';
        },
    };
}
