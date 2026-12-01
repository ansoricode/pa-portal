@extends('layouts.app')
@section('title', $procedure->title)
@if($procedure->description)
    @section('meta_description', \Illuminate\Support\Str::limit($procedure->description, 160))
@endif
@section('content')
<div class="container-lg py-5">
    <a href="{{ route('page.show', ['layanan-hukum', 'prosedur']) }}" class="btn btn-outline-success mb-4"><i class="bi bi-arrow-left me-2" aria-hidden="true"></i>Kembali ke Prosedur Berperkara</a>
    <article class="procedure-detail bg-white rounded-3 shadow-sm overflow-hidden">
        <header class="procedure-detail-header p-4 p-md-5">
            <span class="procedure-detail-label"><i class="bi bi-signpost-split me-2" aria-hidden="true"></i>Panduan Berperkara</span>
            <h1 class="font-display h2 fw-bold mt-3 mb-0">{{ $procedure->title }}</h1>
            @if($procedure->description)<p class="mt-3 mb-0">{{ $procedure->description }}</p>@endif
        </header>
        <div class="p-4 p-md-5">
            @if($procedure->guide_content)
                <div class="page-body procedure-guide-body">{!! $procedure->guide_content !!}</div>
            @else
                <div class="procedure-empty">
                    <i class="bi bi-journal-text fs-3" aria-hidden="true"></i>
                    <h2 class="h5 fw-bold mt-3">Panduan sedang disiapkan</h2>
                    <p class="text-secondary mb-0">Informasi langkah dan persyaratan akan ditampilkan setelah tersedia.</p>
                </div>
            @endif
        </div>
    </article>
</div>
@endsection
