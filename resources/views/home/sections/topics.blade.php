{{-- Topic catalog: the first few are shown; "Semua tema" or a category chip reveals the rest in place (also via ?kategori=slug). --}}
<div class="container-x" x-data="{ cat: new URLSearchParams(location.search).get('kategori'), all: false }">
    <div class="flex items-end justify-between gap-4">
        @include('home.sections._heading')
        @if($catalog->count() > $topicLimit)
            <button type="button" @click="if (all || cat) { all = false; cat = null } else { all = true }" class="btn btn-outline hidden shrink-0 sm:inline-flex" x-text="all || cat ? 'Tampilkan lebih sedikit' : 'Semua {{ $catalog->count() }} tema'">Semua {{ $catalog->count() }} tema</button>
        @endif
    </div>
    @if($categories->isNotEmpty())
        <div class="chip-row mt-6">
            @foreach($categories as $c)
                <button type="button" @click="cat = cat === @js($c->slug) ? null : @js($c->slug)"
                        class="chip ring-1 ring-slate-200" :class="cat === @js($c->slug) ? '!bg-brand-600 !text-white !ring-brand-600' : 'bg-white hover:bg-slate-100'">
                    {{ $c->name }} <span :class="cat === @js($c->slug) ? 'text-white/80' : 'text-slate-500'">{{ $c->topics_count }}</span>
                </button>
            @endforeach
        </div>
    @endif
    @if($catalog->isEmpty())
        <div class="card mt-8 p-6 text-center text-slate-500 sm:p-10">Daftar tema segera diumumkan. Anda tetap dapat mendaftar dengan mengusulkan tema.</div>
    @else
        <div class="swipe-row mt-6 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
            @foreach($catalog as $topic)
                <x-topic-card :topic="$topic"
                    x-show="cat ? cat === {{ \Illuminate\Support\Js::from($topic->category?->slug) }} : (all || {{ $loop->index < $topicLimit ? 'true' : 'false' }})"
                    :x-cloak="$loop->index >= $topicLimit"/>
            @endforeach
        </div>
        <div x-show="cat && ! {{ \Illuminate\Support\Js::from($catalog->pluck('category.slug')->filter()->unique()->values()) }}.includes(cat)" x-cloak
             class="card mt-6 flex flex-col items-start gap-3 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <p class="text-slate-600">Tema untuk <strong class="text-slate-900" x-text="{{ \Illuminate\Support\Js::from($allCategories) }}[cat] ?? 'kategori ini'"></strong> disusun sesuai kebutuhan instansi. Tanyakan tema yang tersedia kepada admin.</p>
            <a :href="{{ \Illuminate\Support\Js::from(wa_link('')) }} + encodeURIComponent('Halo Admin, saya ingin bertanya tentang ' + ({{ \Illuminate\Support\Js::from($allCategories) }}[cat] ?? 'bimtek') + '.')" target="_blank" rel="noopener" class="btn btn-wa shrink-0"><x-icon-whatsapp class="size-5"/> Tanya via WhatsApp</a>
        </div>
        @if($catalog->count() > $topicLimit)
            <button type="button" @click="if (all || cat) { all = false; cat = null } else { all = true }" class="btn btn-outline mt-4 w-full sm:hidden" x-text="all || cat ? 'Tampilkan lebih sedikit' : 'Lihat semua {{ $catalog->count() }} tema'">Lihat semua {{ $catalog->count() }} tema</button>
        @endif
    @endif
</div>
