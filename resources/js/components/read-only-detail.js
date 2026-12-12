import { renderRichMath } from './rich-math';

export default function readOnlyDetail() {
    let request;
    return {
        readOnlyHtml: '', readOnlyLoading: false, readOnlyError: false,
        async openReadOnlyDetail(event) {
            const link = event.target.closest('a[data-read-only-detail]');
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            const url = new URL(link.href);
            if (url.origin !== location.origin) return;
            url.searchParams.set('panel','1');
            const active = new AbortController();
            request?.abort();
            request = active;
            this.readOnlyHtml = '';
            this.readOnlyError = false;
            this.readOnlyLoading = true;
            this.$refs.readOnlyDialog.showModal();
            try {
                const response = await fetch(url, {cache:'no-store', signal:active.signal});
                if (!response.ok || response.redirected) throw new Error('Detail unavailable');
                const html = await response.text();
                if (!active.signal.aborted) {
                    this.readOnlyHtml = html;
                    this.$nextTick(() => renderRichMath(this.$refs.readOnlyContent));
                }
            } catch {
                if (!active.signal.aborted) this.readOnlyError = true;
            } finally {
                if (!active.signal.aborted) this.readOnlyLoading = false;
            }
        },
        closeReadOnlyDetail() {
            request?.abort();
            this.readOnlyHtml = '';
        },
        destroy() {
            this.closeReadOnlyDetail();
        },
    };
}
