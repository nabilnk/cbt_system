export default function richEditor() {
    return {
        wrap(before, after, fallback) {
            const input = this.$refs.source;
            const start = input.selectionStart;
            const end = input.selectionEnd;
            const selected = input.value.slice(start, end) || fallback;
            input.setRangeText(before + selected + after, start, end, 'end');
            input.focus();
        },

        insertBlock(block) {
            const input = this.$refs.source;
            const start = input.selectionStart;
            const end = input.selectionEnd;
            const before = start > 0 && input.value[start - 1] !== '\n' ? '\n' : '';
            const after = end < input.value.length && input.value[end] !== '\n' ? '\n' : '';
            input.setRangeText(before + block + after, start, end, 'end');
            input.focus();
        },

        insertImage(id) {
            if (!/^[1-9][0-9]{0,14}$/.test(String(id))) return;
            this.insertBlock(`::image ${id} Deskripsi gambar`);
        },
    };
}