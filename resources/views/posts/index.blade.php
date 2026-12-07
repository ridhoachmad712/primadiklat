@extends('layouts.app')

@section('title', 'Materi Bimtek')
@section('description', 'Materi bimtek dan pelatihan seputar pengembangan kompetensi aparatur dan profesional, dikelompokkan per bidang.')

@section('content')
<x-page-header title="Materi Bimtek" eyebrow="Publikasi" subtitle="Materi, info regulasi, dan artikel seputar pengembangan kompetensi aparatur." :crumbs="['Materi Bimtek' => null]">
    <div class="chip-row mt-6">
        <a href="{{ route('posts.index') }}" @class(['tap rounded-full px-3.5 py-1.5 text-sm font-medium', 'bg-slate-900 text-white' => ! $category, 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' => $category])>Semua</a>
        @foreach($categories as $c)
            <a href="{{ route('posts.index', ['kategori' => $c->slug]) }}" @class(['tap rounded-full px-3.5 py-1.5 text-sm font-medium', 'bg-slate-900 text-white' => $category === $c->slug, 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' => $category !== $c->slug])>{{ $c->name }}</a>
        @endforeach
    </div>
</x-page-header>

<section class="container-x py-12">
    @if($posts->isEmpty())
        <p class="card p-6 sm:p-10 text-center text-slate-500">Belum ada artikel.</p>
    @else
        <div class="grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($posts as $post)<x-post-card :post="$post"/>@endforeach
        </div>
        {{ $posts->links() }}
    @endif
</section>
@endsection
