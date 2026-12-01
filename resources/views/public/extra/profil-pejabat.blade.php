@php
    $labels = config('portal.official_categories');
@endphp
<nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Filter kategori aparatur">
    <a href="{{ request()->fullUrlWithQuery(['category' => null, 'page' => null]) }}" class="btn btn-sm {{ $officialCategory === null ? 'btn-pa-primary' : 'btn-outline-success' }}" @if($officialCategory === null) aria-current="true" @endif>Semua</a>
    @foreach($labels as $key => $label)
        @if($availableOfficialCategories->contains($key))
            <a href="{{ request()->fullUrlWithQuery(['category' => $key, 'page' => null]) }}" class="btn btn-sm {{ $officialCategory === $key ? 'btn-pa-primary' : 'btn-outline-success' }}" @if($officialCategory === $key) aria-current="true" @endif>{{ $label }}</a>
        @endif
    @endforeach
</nav>
@include('public.partials.list-filter', [
    'paginator' => $officials,
    'hiddenFilters' => $officialCategory === null ? [] : ['category' => $officialCategory],
    'resetUrl' => request()->fullUrlWithQuery(['q' => null, 'page' => null]),
])
<h3 class="h5 fw-bold text-dark mt-4 mb-3">{{ $officialCategory === null ? 'Semua Pejabat & Pegawai' : $labels[$officialCategory] }}</h3>
@if($officials->isNotEmpty())
    <div class="row row-cols-1 row-cols-md-3 g-4 mt-1">
        @foreach($officials as $o)
            <div class="col">
                <div class="card h-100 text-center p-3 border-top border-3 border-pa-primary">
                    <img src="{{ $o->photo_url }}" alt="Foto {{ $o->name }}" class="rounded-circle mx-auto mb-3" style="width: 110px; height: 110px; object-fit: cover; object-position: center top;" loading="lazy">
                    <div class="mb-2"><span class="badge rounded-pill bg-pa-primary">{{ $labels[$o->category] ?? ucfirst($o->category) }}</span></div>
                    <h4 class="h6 fw-bold text-pa-primary mb-1">{{ $o->name }}</h4>
                    <p class="small text-pa-secondary fw-semibold mb-2">{{ $o->position }}</p>
                    @if($o->rank)<p class="small text-secondary mb-2">{{ $o->rank }}</p>@endif
                    @if($o->tmt)<p class="small text-secondary mb-2">TMT Jabatan: {{ $o->tmt->translatedFormat('d F Y') }}</p>@endif

                    @if($o->education || $o->career || $o->is_lhkpn)
                        <div class="d-grid gap-2 mt-auto pt-2">
                            @if($o->education || $o->career)
                                <button type="button" class="btn btn-outline-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#official-history-{{ $o->id }}" aria-label="Lihat riwayat {{ $o->name }}">
                                    <i class="bi bi-journal-text me-1" aria-hidden="true"></i> Lihat Riwayat
                                </button>
                            @endif
                            @if($o->is_lhkpn)
                                <a href="{{ route('page.show', ['transparansi', 'lhkpn']) }}" class="btn btn-sm btn-outline-success">Ikhtisar LHKPN</a>
                            @endif
                        </div>
                    @endif

                    @if($o->education || $o->career)
                        <div class="modal fade official-history-modal text-start" id="official-history-{{ $o->id }}" tabindex="-1" aria-labelledby="official-history-title-{{ $o->id }}" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
                                <div class="modal-content">
                                    <div class="modal-header bg-pa-primary text-white">
                                        <h2 class="modal-title fs-5 fw-bold" id="official-history-title-{{ $o->id }}">Riwayat Aparatur</h2>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup riwayat"></button>
                                    </div>
                                    <div class="modal-body p-4">
                                        <div class="official-history-person mb-4">
                                            <h3 class="h5 fw-bold text-pa-primary mb-1">{{ $o->name }}</h3>
                                            <p class="text-secondary mb-0">{{ $o->position }}</p>
                                        </div>
                                        @foreach([
                                            ['title' => 'Pendidikan', 'icon' => 'bi-mortarboard', 'content' => $o->education],
                                            ['title' => 'Riwayat Jabatan', 'icon' => 'bi-briefcase', 'content' => $o->career],
                                        ] as $history)
                                            @if($history['content'])
                                                <section class="official-history-section mb-4">
                                                    <h4 class="h6 fw-bold text-pa-primary mb-3"><i class="bi {{ $history['icon'] }} me-2" aria-hidden="true"></i>{{ $history['title'] }}</h4>
                                                    <ul class="official-history-list list-unstyled mb-0">
                                                        @foreach(preg_split('/\R/', $history['content']) as $line)
                                                            <li>{{ $line }}</li>
                                                        @endforeach
                                                    </ul>
                                                </section>
                                            @endif
                                        @endforeach
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-outline-success px-4" data-bs-dismiss="modal">Tutup</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                </div>
            </div>
        @endforeach
    </div>
@else
    <p class="text-secondary fst-italic">Data pejabat dan pegawai tidak ditemukan.</p>
@endif
<div class="official-pagination mt-4">{{ $officials->links() }}</div>
<p class="text-secondary small mt-4 mb-0">Data profil aparatur terintegrasi dengan <strong>SIMTEPA Badilag</strong>.</p>
