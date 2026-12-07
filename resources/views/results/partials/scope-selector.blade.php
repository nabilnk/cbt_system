@php
    $selected = [];
    foreach (['period','package','version'] as $key) {
        $value = isset($scopeRoute) ? ($scope[$key] ?? '') : old($key, $scope[$key] ?? '');
        $selected[$key] = is_scalar($value) ? (string) $value : '';
    }
    // A successful preview must always use its actual server-validated scope.
    if (!empty($preview)) {
        foreach (['period','package','version'] as $key) $selected[$key] = (string) $scope[$key];
    }
    $rows = collect($options);
    $periods = $rows->unique('period');
    $packages = $rows->filter(fn ($r) => (string)$r['period'] === $selected['period'])->unique('package');
    $versions = $packages->isEmpty() ? collect() : $rows->filter(fn ($r) => (string)$r['period'] === $selected['period'] && (string)$r['package'] === $selected['package']);
    $chosen = $versions->first(fn ($r) => (string)$r['version'] === $selected['version']);
@endphp
<x-ui.card title="Pilih ujian">
    <p class="cbt-muted text-sm mb-4">Pilih periode, paket, lalu versi paket yang telah diterbitkan.</p>
    <form method="GET" action="{{ route($scopeRoute ?? 'results.publication.form') }}" class="space-y-4">
        <div class="cbt-field">
            <label class="cbt-field-label" for="result-period">Periode ujian</label>
            <select class="cbt-input" id="result-period" name="period" required>
                <option value="">Pilih periode</option>
                @foreach($periods as $r)
                    <option value="{{ $r['period'] }}" @selected((string)$r['period'] === $selected['period'])>{{ $r['period_name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="cbt-field">
            <label class="cbt-field-label" for="result-package">Paket ujian</label>
            <select class="cbt-input" id="result-package" name="package" @disabled($packages->isEmpty())>
                <option value="">Pilih paket</option>
                @foreach($packages as $r)
                    <option value="{{ $r['package'] }}" @selected((string)$r['package'] === $selected['package'])>{{ $r['package_name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="cbt-field">
            <label class="cbt-field-label" for="result-version">Versi paket</label>
            <select class="cbt-input" id="result-version" name="version" @disabled($versions->isEmpty())>
                <option value="">Pilih versi</option>
                @foreach($versions as $r)
                    <option value="{{ $r['version'] }}" @selected((string)$r['version'] === $selected['version'])>Versi {{ $r['version_number'] }} — {{ $r['version_name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-wrap gap-2">
            <button class="cbt-button cbt-button-primary" type="submit">Terapkan pilihan</button>
            <a class="cbt-button cbt-button-secondary" href="{{ route($scopeRoute ?? 'results.publication.form') }}">Reset</a>
        </div>
        <p class="cbt-muted text-xs">Klik Terapkan pilihan setelah memilih atau mengganti periode, paket, atau versi.</p>
    </form>
    @if($rows->isEmpty())
        <p class="cbt-muted mt-4">Belum ada paket ujian yang diterbitkan.</p>
    @endif
</x-ui.card>