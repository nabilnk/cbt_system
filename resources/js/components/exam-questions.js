export default function examQuestions(seed) {
    return {
        selected: seed.selected.map(row => ({ ...row })),
        endpoint: seed.endpoint,
        limit: seed.limit,
        q: '',
        type: '',
        randomCount: 5,
        items: [],
        page: 1,
        lastPage: 1,
        total: 0,
        busy: false,
        message: '',
        get selectionJson() {
            return JSON.stringify(this.selected.map(row => ({
                version_id: row.version_id,
                weight_points: row.weight_points,
            })));
        },
        get totalPoints() {
            return this.selected.reduce((sum, row) => sum + (Number(row.weight_points) || 0), 0);
        },
        init() { this.load(1); },
        has(row) { return this.selected.some(item => item.question_id === row.question_id); },
        add(row) {
            if (this.has(row) || this.selected.length >= this.limit) return false;
            this.selected.push({ ...row, weight_points: 1 });
            return true;
        },
        addPage() {
            this.message = '';
            let added = 0;
            for (const row of this.items) if (this.add(row)) added++;
            this.message = `${added} soal ditambahkan dari halaman ini.`;
        },
        remove(index) {
            if (Number.isInteger(index) && index >= 0 && index < this.selected.length) this.selected.splice(index, 1);
        },
        move(index, direction) {
            if (!Number.isInteger(index) || ![-1, 1].includes(direction)) return;
            const next = index + direction;
            if (index < 0 || index >= this.selected.length || next < 0 || next >= this.selected.length) return;
            const row = this.selected[index];
            this.selected.splice(index, 1);
            this.selected.splice(next, 0, row);
        },
        async request(params) {
            const url = new URL(this.endpoint, window.location.origin);
            url.searchParams.set('q', this.q);
            url.searchParams.set('type', this.type);
            for (const [key, value] of Object.entries(params)) {
                if (Array.isArray(value)) value.forEach(id => url.searchParams.append(`${key}[]`, id));
                else url.searchParams.set(key, String(value));
            }
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (!response.ok) throw new Error('Request gagal');
            const data = await response.json();
            if (!Array.isArray(data.items)) throw new Error('Respons tidak valid');
            return data;
        },
        async load(page = 1) {
            if (this.busy) return;
            this.busy = true;
            this.message = '';
            // Clear stale results if filters change and the request fails.
            this.items = [];
            try {
                const result = await this.request({ page });
                this.items = result.items;
                this.page = result.page;
                this.lastPage = result.last_page;
                this.total = result.total;
            } catch (_) {
                this.page = 1; this.lastPage = 1; this.total = 0;
                this.message = 'Daftar soal gagal dimuat. Periksa koneksi atau muat ulang halaman.';
            } finally { this.busy = false; }
        },
        async random() {
            if (this.busy) return;
            const count = Number(this.randomCount);
            if (!Number.isInteger(count) || count < 1 || count > this.limit - this.selected.length) {
                this.message = 'Jumlah soal acak tidak sesuai dengan kapasitas yang tersisa.';
                return;
            }
            this.busy = true;
            this.message = '';
            try {
                const result = await this.request({ random_count: count, exclude: this.selected.map(row => row.question_id) });
                let added = 0;
                for (const row of result.items) if (this.add(row)) added++;
                this.message = added === count ? `${added} soal acak ditambahkan.` : `Hanya ${added} soal yang tersedia dari ${count} yang diminta.`;
            } catch (_) {
                this.message = 'Pemilihan acak gagal. Coba lagi.';
            } finally { this.busy = false; }
        },
    };
}