<?php

namespace App\Http\Controllers;

use App\Models\Faq;
use App\Models\Page;
use App\Models\Partner;
use App\Models\Setting;
use App\Models\Testimonial;
use App\Models\Venue;
use App\Models\Post;
use App\Models\Training;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public const ABOUT_SLUG = 'tentang-kami';

    public function about()
    {
        $page = Page::where('slug', self::ABOUT_SLUG)->where('is_published', true)->first();
        $cities = Venue::active()->get()->groupBy('city');

        return view('pages.about', [
            'page' => $page,
            'legal' => Setting::legalItems(),
            'contacts' => Setting::contacts(),
            'partners' => Partner::active()->get(),
            'testimonials' => Testimonial::active()->take(3)->get(),
            'cities' => $cities,
            'stats' => array_filter([
                'Alumni peserta' => filled(setting('stat_alumni')) ? number_format((int) setting('stat_alumni'), 0, ',', '.').'+' : null,
                'Tahun pengalaman' => filled(setting('stat_years')) ? (int) setting('stat_years').'+' : null,
                'Kota pelaksanaan' => $cities->count() ?: null,
            ]),
        ]);
    }

    public function show(Page $page)
    {
        abort_unless($page->is_published, 404);

        // "Tentang Kami" has its own page; its text is still edited under Halaman Statis.
        if ($page->slug === self::ABOUT_SLUG) {
            return redirect()->route('about', status: 301);
        }

        return view('pages.show', compact('page'));
    }

    public function faq()
    {
        return view('pages.faq', ['faqs' => Faq::active()->get()]);
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $trainings = collect();
        $posts = collect();
        $topics = collect();
        $venues = collect();

        if (mb_strlen($q) >= 2) {
            $topics = \App\Models\Topic::active()->with('category')
                ->where(fn ($w) => $w->where('title', 'like', "%{$q}%")->orWhere('excerpt', 'like', "%{$q}%"))
                ->take(12)->get();
            $venues = \App\Models\Venue::active()
                ->where(fn ($w) => $w->where('city', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))
                ->get();
            $trainings = Training::published()->whereNull('schedule_date_id')->with('category')
                ->where(fn ($w) => $w->where('title', 'like', "%{$q}%")->orWhere('excerpt', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%"))
                ->orderByDesc('start_date')->take(12)->get();
            $posts = Post::published()
                ->where(fn ($w) => $w->where('title', 'like', "%{$q}%")->orWhere('excerpt', 'like', "%{$q}%"))
                ->take(6)->get();
        }

        return view('pages.search', compact('q', 'trainings', 'posts', 'topics', 'venues'));
    }
}
