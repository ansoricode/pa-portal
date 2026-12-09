<section class="document-library" aria-labelledby="document-library-heading">
    <div class="document-library-intro">
        <div>
            <span class="document-library-eyebrow"><i class="bi bi-folder2-open" aria-hidden="true"></i> {{ $eyebrow }}</span>
            <h3 id="document-library-heading">{{ $heading }}</h3>
            <p>{{ $description }}</p>
        </div>
    </div>

    @include('public.partials.list-filter', [
        'categories' => $documentCategories ?? collect(),
        'showCategory' => $showCategoryFilter ?? false,
        'categoryLabel' => $groupLabel,
    ])

    @if($documentGroups->isEmpty())
        <div class="document-library-empty">
            <i class="bi bi-search" aria-hidden="true"></i>
            <p>Tidak ada dokumen yang cocok / belum dipublikasikan.</p>
        </div>
    @else
        <p class="document-library-result-count">{{ number_format($documentGroups->total(), 0, ',', '.') }} {{ $groupLabel }}</p>
        <div class="document-library-groups">
            @foreach($documentGroups as $group)
                <details class="document-library-group" @if($loop->first && $documentGroups->currentPage() === 1) open @endif>
                    <summary class="document-library-group-heading">
                        <span class="document-library-group-icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span>
                        <span class="document-library-group-info">
                            <span class="document-library-group-title">{{ $group['title'] }}</span>
                            <span class="document-library-group-count">{{ $group['documents']->count() }} dokumen</span>
                        </span>
                        <i class="bi bi-chevron-down document-library-chevron" aria-hidden="true"></i>
                    </summary>
                    <ul class="document-library-periods">
                        @foreach($group['documents'] as $doc)
                            <li class="document-library-period">
                                <span class="document-library-period-info">
                                    @if(($showDocumentTitle ?? false) && trim($doc->title) !== $group['title'])
                                        <span class="document-library-period-label">Dokumen</span>
                                        <span class="document-library-period-value">{{ $doc->title }}</span>
                                    @endif
                                    @if($doc->period || $doc->year)
                                        <span class="document-library-period-label">Periode</span>
                                        <span class="document-library-period-value">{{ $doc->period ?: $doc->year }}</span>
                                    @endif
                                    @if($doc->description)<span class="document-library-period-description">{{ $doc->description }}</span>@endif
                                </span>
                                @if($doc->url)
                                    <a href="{{ $doc->url }}" target="_blank" rel="noopener noreferrer" class="document-library-link" aria-label="Lihat {{ $group['title'] }} periode {{ $doc->period ?: ($doc->year ?: 'tidak dicantumkan') }}, terbuka di tab baru">
                                        Lihat dokumen <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                                    </a>
                                @else
                                    <span class="document-library-unavailable">Segera tersedia</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endforeach
        </div>
        @if($documentGroups->hasPages())
            <div class="document-library-pagination mt-4">{{ $documentGroups->links() }}</div>
        @endif
    @endif
</section>
