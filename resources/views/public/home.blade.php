@extends('layouts.app')
@section('title', 'Beranda')
@section('content')

{{-- Hero slider (maks. 3-5 slide) --}}
@if($sliders->isNotEmpty())
<section id="hero-carousel" class="carousel slide" data-bs-ride="carousel" aria-label="Sorotan layanan">
    @if($sliders->count() > 1)
    <div class="carousel-indicators">
        @foreach($sliders as $i => $s)
            <button type="button" data-bs-target="#hero-carousel" data-bs-slide-to="{{ $i }}" class="{{ $i === 0 ? 'active' : '' }}" aria-label="Slide {{ $i + 1 }}"></button>
        @endforeach
    </div>
    @endif
    <div class="carousel-inner">
        @foreach($sliders as $i => $s)
            <div class="carousel-item {{ $i === 0 ? 'active' : '' }} {{ $s->image_url ? 'has-image' : '' }}" @if($s->image_url) style="background-image: url('{{ $s->image_url }}');" @endif>
                <div class="container-lg py-5 d-flex flex-column justify-content-center text-white hero-content">
                    @if($s->badge)<span class="badge bg-pa-secondary text-dark fw-bold align-self-start mb-3 px-3 py-2">{{ $s->badge }}</span>@endif
                    <h2 class="font-display display-5 fw-bold">{{ $s->title }}</h2>
                    @if($s->subtitle)<p class="mt-3 fs-5 text-white-50" style="max-width: 42rem;">{{ $s->subtitle }}</p>@endif
                    @if($s->link && $s->button_text)
                        <div class="mt-4">
                            <a href="{{ $s->link }}" class="btn btn-pa-secondary btn-lg px-4">{{ $s->button_text }} <i class="bi bi-arrow-right ms-1"></i></a>
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    @if($sliders->count() > 1)
    <button class="carousel-control-prev" type="button" data-bs-target="#hero-carousel" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Slide Sebelumnya</span></button>
    <button class="carousel-control-next" type="button" data-bs-target="#hero-carousel" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Slide Berikutnya</span></button>
    @endif
</section>
@endif

{{-- Pintasan layanan --}}
@if($shortcuts->isNotEmpty())
<section class="home-services py-5 bg-white">
    <div class="container-lg">
        <div class="text-center mb-5">
            <h2 class="font-display h2 fw-bold text-pa-primary">Portal Layanan & Informasi</h2>
            <p class="text-secondary mx-auto" style="max-width: 40rem;">Satu pintu untuk mengakses berbagai informasi dan layanan pengadilan.</p>
        </div>
        <div class="row g-4 row-cols-1 row-cols-sm-2 row-cols-lg-4">
            @foreach($shortcuts as $sc)
                <div class="col">
                    <a href="{{ $sc->link }}" @if($sc->is_external) target="_blank" rel="noopener noreferrer" @endif class="d-block bg-light p-4 rounded-3 text-center shadow-sm text-decoration-none h-100 card-shortcut">
                        <i class="bi {{ $sc->icon }} display-4"></i>
                        <h3 class="font-display fw-bold fs-5 mt-3 text-pa-primary">{{ $sc->title }}</h3>
                        @if($sc->description)<p class="text-secondary small mt-2 mb-0">{{ $sc->description }}</p>@endif
                    </a>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- Pengumuman & berita --}}
<section class="home-updates py-5">
    <div class="container-lg">
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="home-panel home-panel-announcements bg-white p-4 rounded-3 shadow-sm h-100 border-top border-4 border-pa-primary">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                        <h3 class="font-display fw-bold h5 text-pa-primary mb-0">Pengumuman</h3>
                        <a href="{{ route('announcements.index') }}" class="small text-pa-primary fw-semibold text-decoration-none">Semua &rarr;</a>
                    </div>
                    <div class="list-group list-group-flush">
                        @forelse($announcements as $a)
                            <a href="{{ $a->link }}" class="list-group-item list-group-item-action px-0 py-3">
                                <span class="badge bg-pa-secondary text-dark mb-1">{{ $a->badge }}</span>
                                <p class="fw-semibold mb-1 text-dark">{{ $a->title }}</p>
                                <small class="text-secondary"><i class="bi bi-calendar3 me-1"></i>{{ $a->label ?: $a->published_at?->translatedFormat('d F Y') }}</small>
                            </a>
                        @empty
                            <p class="text-secondary small mb-0">Belum ada pengumuman.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="home-panel home-panel-news bg-white p-4 rounded-3 shadow-sm h-100 border-top border-4 border-pa-secondary">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                        <h3 class="font-display fw-bold h5 text-pa-primary mb-0">Berita</h3>
                        <a href="{{ route('news.index') }}" class="small text-pa-primary fw-semibold text-decoration-none">Indeks Berita &rarr;</a>
                    </div>
                    <div class="row g-3">
                        @forelse($latestNews as $n)
                            <div class="col-md-6">
                                @include('public.partials.news-card', ['n' => $n, 'small' => true])
                            </div>
                        @empty
                            <p class="text-secondary small mb-0">Belum ada berita.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- Indeks survei --}}
@include('public.partials.survey-section')
@endsection
