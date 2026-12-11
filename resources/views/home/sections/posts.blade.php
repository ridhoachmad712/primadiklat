<div class="container-x">
    <div class="flex items-end justify-between gap-4">
        @include('home.sections._heading')
        <a href="{{ route('posts.index') }}" class="tap shrink-0 text-sm font-semibold text-brand-700 hover:underline">Lihat semua</a>
    </div>
    <div class="mt-6 grid gap-8 sm:mt-8 sm:grid-cols-2 lg:grid-cols-3">
        @foreach($posts as $post)
            <x-post-card :post="$post"/>
        @endforeach
    </div>
</div>
