@extends('layouts.app')

@section('title', $page?->meta_title ?: 'Tentang Kami')
@if($page?->noindex) @section('noindex', '1') @endif
@section('description', $page?->meta_description ?: \Illuminate\Support\Str::limit(strip_tags((string) ($page?->content ?: setting('about_short'))), 160))

@section('content')
<x-page-header title="Tentang {{ setting('site_name') }}" eyebrow="Tentang Kami" :subtitle="setting('about_short') ?: setting('site_tagline')" :crumbs="['Tentang Kami' => null]"/>

<section class="py-12 sm:py-16">
    <div class="container-x grid gap-10 lg:grid-cols-12 lg:gap-14">
        <div class="lg:col-span-7">
            <div class="prose prose-lg prose-slate max-w-none prose-headings:tracking-tight prose-a:text-brand-700 prose-img:rounded-2xl">
                @if(filled($page?->content))
                    {!! $page->content !!}
                @else
                    <p>{{ setting('site_description') }}</p>
                @endif
            </div>
        </div>

        <aside class="space-y-4 lg:col-span-5">
            @if($stats)
                <dl @class(['grid gap-2 sm:gap-3', 'grid-cols-3' => count($stats) === 3, 'grid-cols-2' => count($stats) === 2])>
                    @foreach($stats as $label => $value)
                        <div class="rounded-2xl border border-slate-200 bg-white p-3 text-center sm:p-4">
                            <dd class="text-2xl font-extrabold tracking-tight text-slate-900">{{ $value }}</dd>
                            <dt class="mt-1 text-xs text-slate-500">{{ $label }}</dt>
                        </div>
                    @endforeach
                </dl>
            @endif

            <div class="card space-y-3 p-5 text-sm">
                <p class="font-bold text-slate-900">Kantor</p>
                @if(setting('address'))<p class="flex gap-3"><x-heroicon-o-map-pin class="mt-0.5 size-4 shrink-0 text-slate-400"/> <span>{{ setting('address') }}</span></p>@endif
                @if(setting('phone'))<p class="flex gap-3"><x-heroicon-o-phone class="mt-0.5 size-4 shrink-0 text-slate-400"/> <span>{{ phone_display(setting('phone')) }}</span></p>@endif
                @if(setting('email'))<p class="flex gap-3"><x-heroicon-o-envelope class="mt-0.5 size-4 shrink-0 text-slate-400"/> <a href="mailto:{{ setting('email') }}" class="hover:text-brand-700">{{ setting('email') }}</a></p>@endif
                @if(setting('office_hours'))<p class="flex gap-3"><x-heroicon-o-clock class="mt-0.5 size-4 shrink-0 text-slate-400"/> <span>{{ setting('office_hours') }}</span></p>@endif
                <div class="flex flex-wrap gap-2 pt-2">
                    <a href="{{ wa_link() }}" target="_blank" rel="noopener" class="btn btn-wa"><x-icon-whatsapp class="size-5"/> Chat WhatsApp</a>
                    <a href="{{ route('schedule.index') }}" class="btn btn-outline">Lihat Jadwal</a>
                </div>
            </div>
        </aside>
    </div>
</section>

@if($legal || $partners->isNotEmpty())
    <section class="border-y border-slate-200/70 bg-slate-50/60 py-12 sm:py-16">
        @include('home.sections.trust', [
            's' => ['eyebrow' => 'Legalitas', 'title' => 'Lembaga Resmi, Dipercaya Instansi', 'intro' => 'Legalitas lembaga dan rekam jejak kami dalam peningkatan kompetensi aparatur.'],
            'stats' => [],
        ])
    </section>
@endif

@if($testimonials->isNotEmpty())
    <section class="py-12 sm:py-16">
        @include('home.sections.testimonials', [
            's' => ['eyebrow' => 'Testimoni', 'title' => 'Apa Kata Alumni Peserta', 'intro' => ''],
        ])
    </section>
@endif

<section @class(['py-12 sm:py-16', 'border-t border-slate-200/70 bg-slate-50/60' => $testimonials->isNotEmpty()])>
    @include('home.sections.contacts', [
        's' => ['eyebrow' => 'Narahubung', 'title' => 'Hubungi Kami Langsung', 'intro' => 'Konsultasi tema, jadwal, dan biaya kontribusi.'],
    ])
</section>
@endsection
