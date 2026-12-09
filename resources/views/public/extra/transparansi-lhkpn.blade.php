<nav class="lhkpn-report-tabs nav nav-pills gap-2 mb-4" aria-label="Pilih jenis laporan kekayaan">
    <a href="{{ request()->fullUrlWithQuery(['jenis' => 'lhkpn', 'page' => null]) }}" class="nav-link {{ $reportType === 'lhkpn' ? 'active' : '' }}" @if($reportType === 'lhkpn') aria-current="page" @endif>
        LHKPN
    </a>
    <a href="{{ request()->fullUrlWithQuery(['jenis' => 'lhkasn', 'page' => null]) }}" class="nav-link {{ $reportType === 'lhkasn' ? 'active' : '' }}" @if($reportType === 'lhkasn') aria-current="page" @endif>
        LHKASN
    </a>
</nav>

@if($reportType === 'lhkasn')
    <div class="lhkpn-empty-state" role="status">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <div>
            <h3 class="h6 fw-bold mb-1">Data LHKASN belum tersedia</h3>
            <p class="mb-0">Informasi LHKASN akan ditampilkan setelah datanya tersedia.</p>
        </div>
    </div>
@else
    @include('public.partials.list-filter', [
        'paginator' => $officials,
        'hiddenFilters' => ['jenis' => 'lhkpn'],
    ])

    <div class="table-responsive lhkpn-table-wrap" tabindex="0" aria-label="Tabel pelaporan LHKPN; geser secara horizontal untuk melihat semua kolom">
        <table class="table table-sm table-hover align-middle lhkpn-table">
            <caption class="visually-hidden">Daftar wajib lapor LHKPN dan ketersediaan ikhtisar kekayaan.</caption>
            <thead>
                <tr>
                    <th scope="col">Nama Wajib Lapor</th>
                    <th scope="col">Jabatan</th>
                    <th scope="col">Tahun Lapor</th>
                    <th scope="col">Ikhtisar Kekayaan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($officials as $official)
                    <tr>
                        <td class="fw-semibold">{{ $official->name }}</td>
                        <td>{{ $official->position }}</td>
                        <td>
                            @if($official->lhkpnReports->isNotEmpty())
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach($official->lhkpnReports as $report)
                                        <span class="badge rounded-pill lhkpn-year">{{ $report->year }}</span>
                                    @endforeach
                                </div>
                            @else
                                <span class="lhkpn-status">Belum tersedia</span>
                            @endif
                        </td>
                        <td>
                            @if($official->lhkpnReports->isNotEmpty())
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach($official->lhkpnReports as $report)
                                        @if($report->url)
                                            <a href="{{ $report->url }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-pa-primary">
                                                Ikhtisar {{ $report->year }} (PDF)
                                            </a>
                                        @else
                                            <span class="lhkpn-status">Dokumen {{ $report->year }} belum tersedia</span>
                                        @endif
                                    @endforeach
                                </div>
                            @else
                                <span class="lhkpn-status">Ikhtisar belum tersedia</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-secondary py-4">Data LHKPN tidak ditemukan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($officials->hasPages())
        <div class="official-pagination mt-4">{{ $officials->links() }}</div>
    @endif
@endif
