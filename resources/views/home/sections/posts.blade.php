<div class="container-x">
    <div class="flex items-end justify-between gap-4">
        @include('home.sections._heading')
        <a href="{{ route('posts.index') }}" class="tap shrink-0 text-sm font-semibold text-brand-700 hover:underline">Lihat semua</a>
    </div>
    <div class="mt-6 grid grid-cols-2 gap-x-4 gap-y-6 sm:mt-8 sm:gap-x-6 lg:grid-cols-4">
        @foreach($posts as $post)
            <x-post-card :post="$post" compact/>
        @endforeach
    </div>
</div>
