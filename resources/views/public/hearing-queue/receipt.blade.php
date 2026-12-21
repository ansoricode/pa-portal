@extends('layouts.app')
@section('title', 'Bukti Pendaftaran Antrean Sidang')
@section('content')
<div class="container-lg py-5 hearing-queue-page">
    <div class="hearing-queue-card hearing-queue-receipt mx-auto">
        <div class="d-flex align-items-center gap-3 mb-4">
            <span class="hearing-queue-receipt-icon"><i class="bi bi-check2-circle" aria-hidden="true"></i></span>
            <div><h1 class="h4 fw-bold text-pa-primary mb-1">Bukti Pendaftaran</h1><p class="text-secondary mb-0">Antrean persidangan</p></div>
        </div>
        @if(session('ok'))<div class="alert alert-success">{{ session('ok') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
        @if($changed)<div class="alert alert-warning">Jadwal telah berubah atau tidak lagi tersedia. Silakan hubungi petugas sebelum check-in.</div>@endif
        @if($receipt->status === 'cancelled')<div class="alert alert-danger">Pendaftaran antrean dibatalkan. Silakan hubungi petugas.</div>@endif
        @if($localHost)<div class="alert alert-warning">QR ini menggunakan alamat localhost. Untuk memindai dengan HP lain, buka kembali bukti melalui alamat portal yang dapat diakses dari HP, lalu cetak ulang.</div>@endif
        <dl class="hearing-queue-details">
            <div><dt>Nomor perkara</dt><dd>{{ $receipt->case_number }}</dd></div>
            <div><dt>Tanggal sidang</dt><dd>{{ \Carbon\Carbon::parse($receipt->hearing_date)->translatedFormat('d F Y') }}</dd></div>
            <div><dt>Ruang sidang</dt><dd>{{ $receipt->courtroom }}</dd></div>
            <div><dt>Nomor antrean</dt><dd>@if($receipt->queue_number) R{{ $receipt->counter_id }}-{{ str_pad($receipt->queue_number, 3, '0', STR_PAD_LEFT) }} @else Belum check-in @endif</dd></div>
            <div><dt>Check-in</dt><dd>{{ $receipt->checked_in_at ? 'Sudah dilakukan' : 'Belum dilakukan' }}</dd></div>
            <div><dt>Status antrean</dt><dd>{{ ['registered' => 'Belum check-in', 'waiting' => 'Menunggu', 'called' => 'Dipanggil', 'skipped' => 'Dilewati', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'][$receipt->status] ?? $receipt->status }}</dd></div>
        </dl>
        <div class="text-center my-4">
            <img class="hearing-queue-qr" src="data:image/svg+xml;base64,{{ $qr }}" width="200" height="200" alt="QR untuk membuka halaman check-in">
            <p class="small text-secondary mt-2 mb-1">Simpan kode ini untuk melihat ulang bukti atau check-in.</p>
            <code class="hearing-queue-code">{{ $token }}</code>
        </div>
        <p class="small text-secondary">Kode dan QR bersifat pribadi. Pendaftaran dan check-in bukan bukti identitas atau jaminan urutan panggilan; ikuti arahan petugas.</p>
        <div class="d-flex flex-wrap gap-2 hearing-queue-actions">
            @if(! $changed && ! $receipt->checked_in_at && ! in_array($receipt->status, ['done', 'cancelled']))
                <form action="{{ route('hearing-queue.check-in') }}" method="POST">@csrf<input type="hidden" name="code" value="{{ $token }}"><button class="btn btn-pa-primary" type="submit">Check-in hari ini</button></form>
            @endif
            <button type="button" id="print-receipt" class="btn btn-outline-success">Cetak / Simpan PDF</button>
            <a href="{{ route('hearing-queue.index') }}" class="btn btn-outline-secondary">Kembali</a>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
    document.getElementById('print-receipt').addEventListener('click', () => window.print());
</script>
@endpush
