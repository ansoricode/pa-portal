@extends('admin.layout')
@section('title', 'Antrean Sidang')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div><h1 class="h3 fw-bold text-success mb-1">Antrean Sidang</h1><p class="text-secondary mb-0">Kelola pemanggilan berdasarkan ruang sidang.</p></div>
    <form method="GET" class="d-flex gap-2">
        <label class="visually-hidden" for="queue-date">Tanggal sidang</label>
        <input class="form-control" type="date" id="queue-date" name="date" value="{{ $date }}" required>
        <button class="btn btn-outline-success">Lihat</button>
    </form>
</div>
<div class="alert alert-warning">Kehadiran adalah klaim check-in, bukan identitas yang telah diverifikasi. Check-in dapat dilakukan dari luar pengadilan.</div>
<div id="queue-voice-status" class="alert alert-info" role="status">Suara pemanggilan menggunakan suara bahasa Indonesia yang tersedia pada perangkat ini.</div>
@forelse($queues as $room => $items)
    <section class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3"><h2 class="h5 fw-bold text-success mb-0"><i class="bi bi-door-open me-2" aria-hidden="true"></i>{{ $room }}</h2></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light"><tr><th>Antrean</th><th>Nomor perkara</th><th>Klaim kehadiran</th><th>Status</th><th>Tindakan</th></tr></thead>
                <tbody>
                @foreach($items as $queue)
                    <tr>
                        <td class="fw-bold text-success">@if($queue->queue_number) R{{ $queue->counter_id }}-{{ str_pad($queue->queue_number, 3, '0', STR_PAD_LEFT) }} @else — @endif</td>
                        <td>{{ $queue->case_number }}</td>
                        <td>
                            @forelse($queue->claims as $claim)
                                <div class="small">Pihak {{ $claim->claimed_party }}: {{ $claim->checked_in }}/{{ $claim->registered }} check-in</div>
                            @empty <span class="text-secondary">Belum ada</span> @endforelse
                        </td>
                        <td>
                            @if($queue->changed)
                                <span class="badge text-bg-warning">Jadwal berubah / tidak tersedia</span>
                                @if($queue->latest_schedule)
                                    <div class="small mt-1">Terbaru: {{ $queue->latest_schedule->hearing_date }} · {{ $queue->latest_schedule->courtroom ?: 'ruang belum tersedia' }} · {{ $queue->latest_schedule->case_number ?: 'nomor belum tersedia' }}</div>
                                @else
                                    <div class="small mt-1">Jadwal tidak ditemukan di salinan SIPP.</div>
                                @endif
                            @else<span class="badge text-bg-light border">{{ ['registered' => 'Belum check-in', 'waiting' => 'Menunggu', 'called' => 'Dipanggil', 'skipped' => 'Dilewati', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'][$queue->status] ?? $queue->status }}</span>@endif
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                @if($queue->changed && ! in_array($queue->status, ['done', 'cancelled']))
                                    <form method="POST" action="{{ route('admin.hearing-queue.update', $queue->id) }}">@csrf<input type="hidden" name="action" value="review"><button class="btn btn-sm btn-warning" type="submit">Terapkan jadwal terbaru &amp; minta check-in ulang</button></form>
                                    <form method="POST" action="{{ route('admin.hearing-queue.update', $queue->id) }}">@csrf<input type="hidden" name="action" value="cancel"><button class="btn btn-sm btn-outline-danger" type="submit">Batalkan</button></form>
                                @elseif($queue->hearing_date === \Carbon\CarbonImmutable::now('Asia/Jakarta')->toDateString())
                                    @if(in_array($queue->status, ['waiting', 'called', 'skipped']))
                                        <form class="queue-call-form" method="POST" action="{{ route('admin.hearing-queue.update', $queue->id) }}">@csrf<input type="hidden" name="action" value="call"><button class="btn btn-sm btn-pa" type="submit"><i class="bi bi-megaphone me-1" aria-hidden="true"></i>Panggil</button></form>
                                    @endif
                                    @if(in_array($queue->status, ['waiting', 'called']))
                                        <form method="POST" action="{{ route('admin.hearing-queue.update', $queue->id) }}">@csrf<input type="hidden" name="action" value="skip"><button class="btn btn-sm btn-outline-secondary" type="submit">Lewati</button></form>
                                    @endif
                                    @if($queue->status === 'called')
                                        <form method="POST" action="{{ route('admin.hearing-queue.update', $queue->id) }}">@csrf<input type="hidden" name="action" value="finish"><button class="btn btn-sm btn-outline-success" type="submit">Selesai</button></form>
                                    @endif
                                    @if($queue->status === 'skipped')
                                        <form method="POST" action="{{ route('admin.hearing-queue.update', $queue->id) }}">@csrf<input type="hidden" name="action" value="waiting"><button class="btn btn-sm btn-outline-secondary" type="submit">Kembalikan</button></form>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@empty
    <div class="card border-0 shadow-sm p-4 text-secondary">Belum ada pendaftaran antrean pada tanggal ini.</div>
@endforelse
@endsection
@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
    document.querySelectorAll('.queue-call-form').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        const status = document.getElementById('queue-voice-status');
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            const response = await fetch(form.getAttribute('action'), {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}});
            if (!response.ok) throw new Error('Pemanggilan gagal. Periksa status antrean dan muat ulang halaman.');
            const result = await response.json();
            status.textContent = result.announcement;
            if (!('speechSynthesis' in window) || !('SpeechSynthesisUtterance' in window)) {
                status.textContent += ' Suara tidak tersedia di perangkat ini; bacakan pesan secara manual, lalu muat ulang halaman.';
                return;
            }
            const utterance = new SpeechSynthesisUtterance(result.announcement);
            utterance.lang = 'id-ID';
            if (!speechSynthesis.getVoices().length) {
                await new Promise(resolve => {
                    speechSynthesis.addEventListener('voiceschanged', resolve, {once: true});
                    setTimeout(resolve, 1000);
                });
            }
            const voice = speechSynthesis.getVoices().find(item => item.lang.toLowerCase().startsWith('id'));
            if (!voice) {
                status.textContent += ' Suara bahasa Indonesia tidak ditemukan; bacakan pesan secara manual, lalu muat ulang halaman.';
                return;
            }
            utterance.voice = voice;
            utterance.onerror = () => { status.textContent += ' Suara gagal diputar; bacakan pesan secara manual, lalu muat ulang halaman.'; };
            utterance.onend = () => location.reload();
            speechSynthesis.cancel();
            speechSynthesis.speak(utterance);
        } catch (error) {
            status.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    }));
</script>
<noscript><div class="alert alert-warning">Aktifkan JavaScript untuk pemanggilan menggunakan suara; jika tidak tersedia, bacakan nomor antrean secara manual.</div></noscript>
@endpush
