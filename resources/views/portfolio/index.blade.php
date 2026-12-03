@extends('layouts.app')

@section('title', 'Portofolio')
@section('description', 'Rekam jejak '.setting('site_name').': bimtek dan diklat yang telah terlaksana, dokumentasi kegiatan, serta instansi yang mempercayai kami.')

@section('content')
<x-page-header title="Portofolio" eyebrow="Rekam Jejak"
    subtitle="Bimtek, diklat, dan workshop yang telah kami selenggarakan bersama instansi di seluruh Indonesia."
    :crumbs="['Portofolio' => null]">
    @if($stats)
        <dl class="mt-6 grid max-w-3xl grid-cols-2 gap-2 sm:mt-8 sm:grid-cols-4 sm:gap-3">
            @foreach($stats as $label => $value)
                <div class="rounded-2xl border border-slate-200 bg-white p-3 text-center sm:p-4">
                    <dd class="text-2xl font-extrabold tracking-tight text-slate-900">{{ $value }}</dd>
                    <dt class="mt-1 text-xs text-slate-500">{{ $label }}</dt>
                </div>
            @endforeach
        </dl>
    @endif
</x-page-header>

<section class="container-x py-12 sm:py-16" id="kegiatan">
    <p class="eyebrow mb-2">Kegiatan Terlaksana</p>
    <h2 class="section-title">Program yang Telah Kami Selenggarakan</h2>
    @if($trainings->isEmpty())
        <div class="card mt-8 p-10 text-center text-slate-500">Daftar kegiatan yang telah terlaksana akan segera ditampilkan.</div>
    @else
        <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($trainings as $t)<x-training-card :training="$t"/>@endforeach
        </div>
        <div class="mt-8">{{ $trainings->fragment('kegiatan')->links() }}</div>
    @endif
</section>

@if($galleries->isNotEmpty())
    <section class="border-y border-slate-200/70 bg-slate-50/60 py-12 sm:py-16">
        <div class="container-x">
            <div class="flex items-end justify-between gap-4">
                <div>
                    <p class="eyebrow mb-2">Dokumentasi</p>
                    <h2 class="section-title">Galeri Kegiatan</h2>
                </div>
                @if($galleryCount > $galleries->count())
                    <a href="{{ route('galleries.index') }}" class="btn btn-outline shrink-0">Semua galeri</a>
                @endif
            </div>
            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($galleries as $g)
                    <a href="{{ route('galleries.show', $g) }}" class="group">
                        <div class="relative aspect-[4/3] overflow-hidden rounded-2xl bg-slate-100">
                            @if($g->cover_url)<img src="{{ $g->cover_url }}" alt="" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">@else<x-placeholder-cover :seed="$g->id"/>@endif
                            <span class="absolute right-3 bottom-3 inline-flex items-center gap-1 rounded-full bg-black/60 px-2.5 py-1 text-xs font-medium text-white backdrop-blur"><x-heroicon-o-photo class="size-3.5"/> {{ count($g->images ?? []) }}</span>
                        </div>
                        <h3 class="mt-3 font-semibold text-slate-900 group-hover:text-brand-700">{{ $g->title }}</h3>
                        @if($g->event_date)<p class="text-sm text-slate-500">{{ $g->event_date->translatedFormat('j F Y') }}</p>@endif
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif

@if($partners->isNotEmpty())
    <section class="py-12 sm:py-16">
        <div class="container-x">
            <p class="eyebrow mb-2">Mitra & Klien</p>
            <h2 class="section-title">Instansi yang Mempercayai Kami</h2>
            <div class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach($partners as $p)
                    @php $tag = $p->url ? 'a' : 'div'; @endphp
                    <{{ $tag }} @if($p->url) href="{{ $p->url }}" target="_blank" rel="noopener" @endif class="card flex h-24 items-center justify-center p-4 text-center">
                        @if($p->logo_url)
                            <img src="{{ $p->logo_url }}" alt="{{ $p->name }}" loading="lazy" class="max-h-12 w-auto opacity-80 grayscale transition hover:opacity-100 hover:grayscale-0">
                        @else
                            <span class="text-sm font-bold tracking-tight text-slate-600">{{ $p->name }}</span>
                        @endif
                    </{{ $tag }}>
                @endforeach
            </div>
        </div>
    </section>
@endif

@if($testimonials->isNotEmpty())
    <section @class(['py-12 sm:py-16', 'border-t border-slate-200/70 bg-slate-50/60' => $partners->isNotEmpty()])>
        @include('home.sections.testimonials', ['s' => ['eyebrow' => 'Testimoni', 'title' => 'Apa Kata Alumni Peserta', 'intro' => '']])
    </section>
@endif

<section class="container-x pb-16">
    <div class="card flex flex-col items-start gap-4 bg-brand-600 p-6 text-white sm:flex-row sm:items-center sm:justify-between sm:p-8">
        <div>
            <p class="text-lg font-bold">Ingin instansi Anda jadi bagian berikutnya?</p>
            <p class="mt-1 text-sm text-white/80">Konsultasikan tema, jadwal, dan lokasi pelaksanaan bersama tim kami.</p>
        </div>
        <a href="{{ daftar_link() }}" target="_blank" rel="noopener" class="btn shrink-0 bg-white text-brand-700 hover:bg-brand-50"><x-icon-whatsapp class="size-5"/> Daftar via WhatsApp</a>
    </div>
</section>
@endsection
