@extends('layouts.app')
@section('title', 'Pendaftaran Antrean Sidang')
@section('content')
<div class="container-lg py-5 hearing-queue-page">
    <div class="hearing-queue-heading">
        <span class="hearing-queue-eyebrow"><i class="bi bi-calendar-check" aria-hidden="true"></i> Layanan persidangan</span>
        <h1 class="font-display fw-bold text-pa-primary mt-2">Pendaftaran Antrean Sidang</h1>
        <p>Daftar mulai dua hari sebelum sidang, simpan bukti, lalu lakukan check-in pada hari sidang.</p>
    </div>
    <div class="hearing-queue-steps">
        <div><strong>1</strong><span>Isi data perkara</span></div>
        <div><strong>2</strong><span>Simpan bukti pendaftaran</span></div>
        <div><strong>3</strong><span>Check-in pada hari sidang</span></div>
    </div>
    <div class="alert alert-warning mt-4" role="note">
        Pencocokan umur hanya memeriksa data SIPP, bukan bukti identitas. Check-in melalui HP dapat dilakukan dari luar pengadilan. Jika data tidak cocok atau butuh bantuan, hubungi petugas.
    </div>
    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <strong>Permintaan belum dapat diproses.</strong>
            <ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <div class="row g-4 mt-1">
        <div class="col-lg-7">
            <section class="hearing-queue-card h-100">
                <h2 class="h5 fw-bold text-pa-primary">Daftar antrean</h2>
                <p class="text-secondary small">Masukkan data sesuai perkara dan data pihak yang tercatat di SIPP.</p>
                <form action="{{ route('hearing-queue.register') }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-12">
                        <label class="form-label fw-semibold" for="case_number">Nomor perkara</label>
                        <input class="form-control" id="case_number" name="case_number" value="{{ old('case_number') }}" maxlength="250" required placeholder="Contoh: 123/Pdt.G/2026/PA.Kdr">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="hearing_date">Tanggal sidang</label>
                        <input class="form-control" type="date" id="hearing_date" name="hearing_date" value="{{ old('hearing_date') }}" min="{{ now('Asia/Jakarta')->toDateString() }}" max="{{ now('Asia/Jakarta')->addDays(2)->toDateString() }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="party">Kedudukan pihak</label>
                        <select class="form-select" id="party" name="party" required>
                            <option value="">Pilih pihak</option>
                            @foreach([1 => 'Pihak pertama', 2 => 'Pihak kedua', 3 => 'Pihak ketiga', 4 => 'Pihak keempat'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('party') == $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="age">Umur tercatat di SIPP</label>
                        <input class="form-control" type="number" id="age" name="age" min="1" max="120" inputmode="numeric" autocomplete="off" required>
                    </div>
                    <div class="col-12"><button class="btn btn-pa-primary px-4" type="submit">Daftar dan dapatkan bukti <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></button></div>
                </form>
            </section>
        </div>
        <div class="col-lg-5">
            <section class="hearing-queue-card h-100">
                <h2 class="h5 fw-bold text-pa-primary">Sudah mendaftar?</h2>
                <p class="text-secondary small">Masukkan kode untuk melihat bukti, atau pindai QR pada bukti untuk check-in pada hari sidang.</p>
                <form action="{{ route('hearing-queue.lookup') }}" method="POST" class="mb-4">
                    @csrf
                    <label class="form-label fw-semibold" for="receipt_code">Kode bukti</label>
                    <input class="form-control mb-3" id="receipt_code" name="code" minlength="48" maxlength="48" autocomplete="off" required>
                    <button class="btn btn-outline-success w-100" type="submit">Lihat bukti</button>
                </form>
                <form action="{{ route('hearing-queue.check-in') }}" method="POST">
                    @csrf
                    <label class="form-label fw-semibold" for="checkin_code">Kode untuk check-in</label>
                    <input class="form-control mb-3" id="checkin_code" name="code" minlength="48" maxlength="48" autocomplete="off" required>
                    <button class="btn btn-outline-success w-100 mb-3" id="start-queue-scanner" type="button"><i class="bi bi-qr-code-scan me-1" aria-hidden="true"></i> Scan QR dengan kamera</button>
                    <div id="queue-scanner" class="mb-3" hidden>
                        <video id="queue-scanner-video" class="hearing-queue-scanner-video" autoplay muted playsinline aria-label="Pratinjau kamera pemindai QR"></video>
                        <p class="small text-secondary mt-2 mb-2">Arahkan kamera ke QR pada bukti pendaftaran.</p>
                        <button class="btn btn-sm btn-outline-secondary" id="stop-queue-scanner" type="button">Tutup kamera</button>
                    </div>
                    <p id="queue-scanner-status" class="small text-secondary" role="status" aria-live="polite"></p>
                    <button class="btn btn-pa-primary w-100" type="submit">Check-in hari ini</button>
                </form>
                <p class="small text-secondary mt-3 mb-0">Kode dan QR bersifat pribadi. Jangan membagikannya kepada orang lain.</p>
            </section>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/vendor/jsQR-1.4.0.js') }}"></script>
<script src="{{ asset('js/hearing-queue.js') }}?v={{ filemtime(public_path('js/hearing-queue.js')) }}"></script>
@endpush
