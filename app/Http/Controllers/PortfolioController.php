<?php

namespace App\Http\Controllers;

use App\Models\Gallery;
use App\Models\Partner;
use App\Models\Registration;
use App\Models\Testimonial;
use App\Models\Training;
use App\Models\Venue;

/** Track record: classes already held, event documentation and client institutions. */
class PortfolioController extends Controller
{
    public function index()
    {
        $done = Training::published()->whereDate('end_date', '<', today());
        $participants = Registration::whereIn('training_id', (clone $done)->select('id'))->where('status', '!=', 'cancelled')->count();

        return view('portfolio.index', [
            'trainings' => (clone $done)->with('category')->orderByDesc('start_date')->paginate(9),
            'galleries' => Gallery::where('is_published', true)->latest('event_date')->take(6)->get(),
            'galleryCount' => Gallery::where('is_published', true)->count(),
            'partners' => Partner::active()->get(),
            'testimonials' => Testimonial::active()->take(3)->get(),
            'stats' => array_filter([
                'Kegiatan terlaksana' => $done->count() ?: null,
                'Alumni peserta' => filled(setting('stat_alumni'))
                    ? number_format((int) setting('stat_alumni'), 0, ',', '.').'+'
                    : ($participants ? number_format($participants, 0, ',', '.') : null),
                'Tahun pengalaman' => filled(setting('stat_years')) ? (int) setting('stat_years').'+' : null,
                'Kota pelaksanaan' => Venue::active()->distinct()->count('city') ?: null,
            ]),
        ]);
    }
}
