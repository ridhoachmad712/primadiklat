<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Home page: the topic catalog became a category list (12 shown) and Materi Bimtek shows 4x2.
 * Stored section texts that still carry the old defaults take the new ones; edited texts stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('settings')->where('key', 'home_sections')->first();
        $sections = $row ? json_decode((string) $row->value, true) : null;
        if (! is_array($sections)) {
            return;
        }

        $old = [
            'eyebrow' => 'Tema Bimtek',
            'title' => 'Pilih Tema Sesuai Kebutuhan Instansi',
            'intro' => 'Setiap tema dapat diikuti pada seluruh tanggal dan kota pelaksanaan. Tema belum tersedia? Usulkan saat mendaftar.',
        ];
        $new = [
            'eyebrow' => 'Kategori',
            'title' => 'Pilih Kategori Bimtek & Training',
            'intro' => 'Temukan materi bimtek sesuai bidang tugas instansi Anda.',
        ];

        foreach ($sections as &$s) {
            if (($s['key'] ?? null) === 'topics') {
                foreach ($old as $field => $value) {
                    if (($s[$field] ?? null) === $value) {
                        $s[$field] = $new[$field];
                    }
                }
                $s['limit'] = 12;
            }
            if (($s['key'] ?? null) === 'posts') {
                $s['limit'] = 8;
            }
        }
        unset($s);

        DB::table('settings')->where('key', 'home_sections')->update(['value' => json_encode($sections)]);
        Cache::forget('settings.stored');
    }

    public function down(): void {}
};
