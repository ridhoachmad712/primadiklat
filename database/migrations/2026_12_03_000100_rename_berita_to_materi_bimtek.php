<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The "Berita" section is now "Materi Bimtek" at /materi-bimtek: move the stored slug
 * redirects to the new address and rename the home section if it still has the old default title.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->movePaths('/berita/', '/materi-bimtek/');
        $this->renameHomeSection('Berita & Artikel Terbaru', 'Materi Bimtek Terbaru');
    }

    public function down(): void
    {
        $this->movePaths('/materi-bimtek/', '/berita/');
        $this->renameHomeSection('Materi Bimtek Terbaru', 'Berita & Artikel Terbaru');
    }

    private function movePaths(string $from, string $to): void
    {
        foreach (DB::table('redirects')->where('from_path', 'like', $from.'%')->orWhere('to_path', 'like', $from.'%')->get() as $r) {
            $move = fn (string $path) => str_starts_with($path, $from) ? $to.substr($path, strlen($from)) : $path;
            DB::table('redirects')->where('id', $r->id)->update(['from_path' => $move($r->from_path), 'to_path' => $move($r->to_path)]);
        }
    }

    private function renameHomeSection(string $old, string $new): void
    {
        $row = DB::table('settings')->where('key', 'home_sections')->first();
        $sections = json_decode((string) $row?->value, true);
        if (! is_array($sections)) {
            return;
        }
        foreach ($sections as &$s) {
            if (($s['key'] ?? null) === 'posts' && ($s['title'] ?? null) === $old) {
                $s['title'] = $new;
            }
        }
        DB::table('settings')->where('key', 'home_sections')->update(['value' => json_encode($sections)]);
        Cache::forget('settings.stored');
    }
};
