// Read-only staff polling. No student-side heartbeat, no exam mutations.
export default function examMonitor(initial, url, deps = {}) {
    const fetcher = deps.fetcher ?? ((...args) => fetch(...args));
    const later = deps.later ?? ((fn, ms) => setTimeout(fn, ms));
    const cancel = deps.cancel ?? (id => clearTimeout(id));
    const hidden = deps.hidden ?? (() => document.hidden);
    let timer = null, controller = null, disposed = false;
    return {
        snapshot: initial, busy: false, stale: false, denied: false,
        notice: 'Data dari server',
        init() { this.schedule(15000); },
        schedule(ms) {
            if (timer !== null) cancel(timer);
            timer = null;
            if (!disposed && !this.denied) timer = later(() => this.refresh(), ms);
        },
        async refresh() {
            if (disposed || this.denied || this.busy) return;
            if (timer !== null) cancel(timer);
            timer = null;
            if (hidden()) { this.schedule(15000); return; }
            this.busy = true;
            controller = new AbortController();
            const signal = controller.signal;
            const timeout = later(() => controller?.abort(), 12000);
            try {
                const r = await fetcher(url, {headers:{Accept:'application/json'}, credentials:'same-origin', cache:'no-store', signal});
                if (disposed) return;
                if (r.redirected || [401,403,404,419].includes(r.status)) {
                    this.denied = true;
                    this.snapshot = null;
                    this.notice = 'Akses tidak tersedia. Muat ulang halaman atau masuk kembali.';
                    return;
                }
                if (!r.ok) throw new Error('poll failed');
                const next = await r.json();
                if (disposed) return;
                if (next.session?.id !== this.snapshot.session.id || next.page !== this.snapshot.page ||
                    !Array.isArray(next.rows) || !next.summary || typeof next.server_now !== 'string') throw new Error('invalid snapshot');
                this.snapshot = next;
                this.stale = false;
                this.notice = 'Data diperbarui dari server';
            } catch {
                if (!disposed) {
                    this.stale = true;
                    this.notice = 'Pembaruan gagal. Data terakhir mungkin sudah berubah.';
                }
            } finally {
                cancel(timeout);
                controller = null;
                this.busy = false;
                if (!disposed && !this.denied) this.schedule(this.stale ? 30000 : 15000);
            }
        },
        destroy() {
            disposed = true;
            if (timer !== null) cancel(timer);
            timer = null;
            controller?.abort();
        },
        clock(seconds) {
            if (seconds === null || seconds === undefined) return '—';
            const s = Math.max(0, Math.floor(seconds));
            return `${String(Math.floor(s / 60)).padStart(2,'0')}:${String(s % 60).padStart(2,'0')}`;
        },
        localTime(iso) {
            if (!iso || !this.snapshot) return '—';
            return new Intl.DateTimeFormat('id-ID',{timeZone:this.snapshot.session.timezone,dateStyle:'short',timeStyle:'medium'}).format(new Date(iso));
        },
        windowLabel(value) {
            return ({upcoming:'Belum dibuka',open:'Berlangsung',ended:'Berakhir'})[value] ?? '—';
        },
    };
}