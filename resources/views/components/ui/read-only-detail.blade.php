@props(['title'])
<div x-data="readOnlyDetail" @click="openReadOnlyDetail($event)">
    {{ $slot }}
    <x-ui.overlay-dialog :title="$title" label-id="read-only-detail-title" x-ref="readOnlyDialog" @close="closeReadOnlyDetail()">
        <p role="status" x-show="readOnlyLoading">Memuat detail…</p>
        <p role="alert" x-show="readOnlyError">Detail tidak dapat dimuat. Tutup dan coba lagi.</p>
        <div x-ref="readOnlyContent" x-html="readOnlyHtml"></div>
    </x-ui.overlay-dialog>
</div>
