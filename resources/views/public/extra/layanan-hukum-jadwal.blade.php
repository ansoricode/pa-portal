<div class="hearing-schedule">
    @if(config('services.sipp_queue.enabled'))
        <a href="{{ route('hearing-queue.index') }}" class="btn btn-pa-primary mb-3"><i class="bi bi-ticket-perforated me-1" aria-hidden="true"></i> Daftar Antrean Sidang</a>
    @endif
    <div class="hearing-schedule-filter">
        <div class="hearing-schedule-filter-heading">
            <span class="hearing-schedule-icon"><i class="bi bi-calendar2-week" aria-hidden="true"></i></span>
            <div>
                <h3 class="h6 fw-bold mb-1">Cari jadwal persidangan</h3>
                <p class="mb-0">Gunakan kata kunci atau pilih tanggal sidang.</p>
            </div>
        </div>
        @include('public.partials.list-filter', ['paginator' => $schedules, 'showDate' => true])
    </div>

    @if($sippSyncedAt)
        <p class="hearing-schedule-updated">
            <i class="bi bi-clock-history" aria-hidden="true"></i>
            <span>Data SIPP terakhir diperbarui: <strong>{{ \Carbon\Carbon::parse($sippSyncedAt)->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB</strong>.</span>
        </p>
    @endif
    @if($sippSyncStatus === 'failed')
        <div class="hearing-schedule-warning" role="status">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <span>Sinkronisasi SIPP sedang bermasalah. Data terakhir yang tersedia tetap ditampilkan.</span>
        </div>
    @endif

    <div class="hearing-schedule-list-heading">
        <div>
            <h3 class="h6 fw-bold mb-1">Daftar jadwal sidang</h3>
            <p class="mb-0">@if(request()->filled('tanggal'))Menampilkan jadwal pada tanggal terpilih.@else Menampilkan jadwal hari ini dan mendatang.@endif</p>
        </div>
        <span class="hearing-schedule-scroll-hint"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Geser tabel</span>
    </div>

    <div class="table-responsive hearing-schedule-table-wrap" tabindex="0" aria-label="Tabel jadwal sidang; geser secara horizontal untuk melihat semua kolom">
        <table class="table table-hover align-middle hearing-schedule-table">
            <caption class="visually-hidden">Daftar jadwal persidangan.</caption>
            <thead>
                <tr>
                    <th scope="col">No</th>
                    <th scope="col">Tanggal Sidang</th>
                    <th scope="col">Nomor Perkara</th>
                    <th scope="col">Agenda Sidang</th>
                    <th scope="col">Ruang Sidang</th>
                </tr>
            </thead>
            <tbody>
            @forelse($schedules as $s)
                <tr>
                    <td class="hearing-schedule-number">{{ $schedules->firstItem() + $loop->index }}</td>
                    <td class="hearing-schedule-date">{{ $s->hearing_date->translatedFormat('d F Y') }}</td>
                    <td class="hearing-schedule-case">{{ $s->case_number }}</td>
                    <td>{{ $s->agenda }}</td>
                    <td>{{ $s->courtroom }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-secondary py-4">Tidak ada jadwal sidang yang cocok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if($schedules->hasPages())
        <div class="official-pagination mt-4">{{ $schedules->links() }}</div>
    @endif
    @if($setting('sipp_url'))
        <div class="hearing-schedule-footer">
            <a href="{{ $setting('sipp_url') }}" target="_blank" rel="noopener noreferrer" class="btn btn-pa-primary">
                Buka Jadwal Lengkap di SIPP Satker <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
            </a>
        </div>
    @endif
</div>
