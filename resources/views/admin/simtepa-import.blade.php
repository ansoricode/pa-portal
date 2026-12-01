@extends('admin.layout')
@section('title', 'Impor SIMTEPA')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 fw-bold mb-0">Impor Profil dari SIMTEPA</h1>
    <a href="{{ route('admin.resource.index', 'officials') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
</div>

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.officials.simtepa.preview') }}">
            @csrf
            <label for="simtepa-url" class="form-label fw-semibold">Tautan JSON SIMTEPA</label>
            <div class="input-group">
                <input type="url" id="simtepa-url" name="url" value="{{ old('url') }}" class="form-control" placeholder="https://simtepa.mahkamahagung.go.id/share/profil_.../json/..." required>
                <button class="btn btn-pa">Tampilkan pratinjau</button>
            </div>
            <div class="form-text">Mendukung profil ketua, wakil, hakim, kepaniteraan, kesekretariatan, dan pelaksana. Ambil satu tautan setiap kali.</div>
        </form>
    </div>
</div>

@if($preview)
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <h2 class="h5 fw-bold mb-1">Pratinjau {{ count($preview['rows']) }} profil</h2>
            <p class="text-secondary small mb-0">Pilih tindakan dan kategori untuk setiap profil yang ingin diimpor. Periksa kecocokan sebelum memperbarui data.</p>
        </div>
    </div>
    <div class="alert alert-info small">
        Foto diunggah manual. Saat memperbarui, foto, NIP, status tampil, urutan, dan status LHKPN yang ada tidak diubah. Kolom SIMTEPA yang kosong juga tidak menghapus isian lama.
    </div>
    <form method="POST" action="{{ route('admin.officials.simtepa.store') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $preview['token'] }}">
        @foreach($preview['rows'] as $index => $row)
            @php
                $fields = $row['fields'];
                $normalizedName = isset($fields['name']) ? preg_replace('/[^\pL\pN]/u', '', mb_strtolower($fields['name'])) : '';
                $matches = $officials->filter(function ($official) use ($normalizedName) {
                    if ($normalizedName === '') return false;
                    $existingName = preg_replace('/[^\pL\pN]/u', '', mb_strtolower($official->name));
                    similar_text($normalizedName, $existingName, $similarity);
                    return $similarity >= 80;
                });
            @endphp
            <section class="card border-0 shadow-sm mb-3">
                <div class="card-body">
                    <h3 class="h6 fw-bold">{{ $fields['name'] ?? 'Profil '.($index + 1) }}</h3>
                    @if($row['error'])
                        <p class="text-danger mb-0">{{ $row['error'] }} Profil ini tidak dapat diimpor.</p>
                    @else
                        <p class="small text-secondary mb-2">
                            {{ $fields['position'] }}
                            @if(isset($fields['rank'])) &middot; {{ $fields['rank'] }} @endif
                            @if(isset($fields['tmt'])) &middot; TMT {{ $fields['tmt'] }} @endif
                        </p>
                        @if($matches->isNotEmpty())
                            <p class="small text-warning-emphasis mb-2">Kemungkinan sudah ada: {{ $matches->pluck('name')->join(', ') }}. Periksa sebelum memilih tindakan.</p>
                        @endif
                        @if(isset($fields['education']) || isset($fields['career']))
                            <details class="small mb-3">
                                <summary class="text-success">Lihat riwayat yang akan diimpor</summary>
                                @if(isset($fields['education']))<div class="mt-2"><strong>Pendidikan</strong><div style="white-space: pre-line">{{ $fields['education'] }}</div></div>@endif
                                @if(isset($fields['career']))<div class="mt-2"><strong>Jabatan</strong><div style="white-space: pre-line">{{ $fields['career'] }}</div></div>@endif
                            </details>
                        @endif
                        <div class="row g-2">
                            <div class="col-md-8">
                                <label for="action-{{ $index }}" class="form-label small fw-semibold">Tindakan untuk {{ $fields['name'] }}</label>
                                <select id="action-{{ $index }}" name="rows[{{ $index }}][action]" class="form-select form-select-sm">
                                    <option value="skip" @selected(old("rows.$index.action", 'skip') === 'skip')>Lewati</option>
                                    <option value="new" @selected(old("rows.$index.action") === 'new')>Tambah profil baru</option>
                                    @if($officials->isNotEmpty())
                                        <optgroup label="Perbarui profil yang sudah ada">
                                            @foreach($officials as $official)
                                                <option value="{{ $official->id }}" @selected((string) old("rows.$index.action") === (string) $official->id)>{{ $official->name }} — {{ $official->position }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="category-{{ $index }}" class="form-label small fw-semibold">Kategori</label>
                                <select id="category-{{ $index }}" name="rows[{{ $index }}][category]" class="form-select form-select-sm">
                                    <option value="">Pilih kategori</option>
                                    @foreach($categories as $key => $label)
                                        <option value="{{ $key }}" @selected(old("rows.$index.category") === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endif
                </div>
            </section>
        @endforeach
        <button class="btn btn-pa px-4">Konfirmasi dan simpan pilihan</button>
    </form>
@endif
@endsection
