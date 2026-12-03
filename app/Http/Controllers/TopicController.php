<?php

namespace App\Http\Controllers;

use App\Models\ScheduleDate;
use App\Models\Topic;
use App\Models\Venue;

class TopicController extends Controller
{
    public function show(Topic $topic)
    {
        abort_unless($topic->is_active, 404);

        return view('topics.show', [
            'topic' => $topic->load('category'),
            'dates' => ScheduleDate::open()->take(12)->get(),
            'venues' => Venue::active()->get(),
            'related' => Topic::active()->whereKeyNot($topic->id)
                ->when($topic->category_id, fn ($query) => $query->where('category_id', $topic->category_id))
                ->take(3)->get(),
        ]);
    }
}
