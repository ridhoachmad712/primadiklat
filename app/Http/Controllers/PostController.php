<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Post;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function index(Request $request)
    {
        $category = $request->query('kategori');

        return view('posts.index', [
            'posts' => Post::published()->with('category')
                ->when($category, fn ($q, $slug) => $q->whereHas('category', fn ($c) => $c->where('slug', $slug)))
                ->paginate(9)
                ->withQueryString(),
            'category' => $category,
            // Only categories that have published material, so no filter leads to an empty page.
            'categories' => Category::active()->whereHas('posts', fn ($q) => $q->published())->get(['name', 'slug']),
        ]);
    }

    public function show(Post $post)
    {
        $isLive = $post->is_published && (! $post->published_at || $post->published_at->isPast());
        if (! $isLive) {
            // Draft preview: editors/super admins, or the writer who owns it. Everyone else gets 404.
            $user = auth()->user();
            abort_unless($user && ($user->hasRole(\App\Models\User::ROLE_EDITOR) || $post->user_id === $user->id), 404);
        } else {
            $post->increment('views');
        }

        return view('posts.show', [
            'post' => $post,
            'preview' => ! $isLive,
            'latest' => Post::published()->with('category')->whereKeyNot($post->id)->take(4)->get(),
        ]);
    }
}
