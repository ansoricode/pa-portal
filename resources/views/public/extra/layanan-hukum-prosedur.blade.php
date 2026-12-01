@include('public.partials.list-filter', ['paginator' => $documents])
@if($documents->isEmpty())
    <p class="text-secondary fst-italic">Tidak ada prosedur yang cocok / belum dipublikasikan.</p>
@else
    <div class="row g-3 mb-3">
        @foreach($documents as $d)
            <div class="col-md-6">
                <article class="procedure-card bg-white h-100 d-flex flex-column">
                    <span class="procedure-card-number" aria-hidden="true">{{ str_pad($documents->firstItem() + $loop->index, 2, '0', STR_PAD_LEFT) }}</span>
                    <h3 class="h5 fw-bold text-pa-primary mt-3 mb-2">{{ $d->title }}</h3>
                    @if($d->description)<p class="text-secondary small mb-3">{{ $d->description }}</p>@endif
                    @if(!$d->guide_content)<p class="small text-secondary mb-3">Panduan sedang disiapkan.</p>@endif
                    <a href="{{ route('procedures.show', $d->id) }}" class="procedure-card-link mt-auto align-self-start">
                        Lihat Panduan <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                        <span class="visually-hidden"> {{ $d->title }}</span>
                    </a>
                </article>
            </div>
        @endforeach
    </div>
    {{ $documents->links() }}
@endif
