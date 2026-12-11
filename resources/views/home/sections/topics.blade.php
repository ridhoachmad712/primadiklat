{{-- Program categories: each opens its Materi Bimtek. The first few show; "Semua kategori" reveals the rest in place. --}}
<div class="container-x" x-data="{ all: false }">
    <div class="flex items-end justify-between gap-4">
        @include('home.sections._heading')
        <a href="{{ route('posts.index') }}" class="tap hidden shrink-0 text-sm font-semibold text-brand-700 hover:underline sm:inline">Semua materi</a>
    </div>
    @if($homeCategories->isEmpty())
        <div class="card mt-8 p-6 text-center text-slate-500 sm:p-10">Kategori bimtek segera diumumkan.</div>
    @else
        <div class="mt-6 grid grid-cols-2 gap-3 sm:mt-8 sm:gap-4 lg:grid-cols-4">
            @foreach($homeCategories as $c)
                <a href="{{ route('posts.index', ['kategori' => $c->slug]) }}"
                   @if($loop->index >= $categoryLimit) x-show="all" x-cloak @endif
                   class="group card flex items-center gap-3 p-3 transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-lg hover:shadow-slate-200/60 sm:p-4">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-700 transition group-hover:bg-brand-600 group-hover:text-white">
                        <x-heroicon-o-academic-cap class="size-5"/>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm leading-snug font-semibold text-slate-900 group-hover:text-brand-700">{{ $c->name }}</span>
                        <span class="mt-0.5 block text-xs text-slate-500">{{ $c->posts_count ? $c->posts_count.' materi' : 'Tanya admin' }}</span>
                    </span>
                    <x-heroicon-m-chevron-right class="hidden size-4 shrink-0 text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-brand-600 sm:block"/>
                </a>
            @endforeach
        </div>
        @if($homeCategories->count() > $categoryLimit)
            <div class="mt-6 text-center">
                <button type="button" @click="all = !all" class="btn btn-outline" x-text="all ? 'Tampilkan lebih sedikit' : 'Semua {{ $homeCategories->count() }} kategori'">Semua {{ $homeCategories->count() }} kategori</button>
            </div>
        @endif
    @endif
</div>
