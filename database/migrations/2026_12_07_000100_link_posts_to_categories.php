<?php

use App\Models\Category;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Materi Bimtek now uses the program categories (Bimtek & Training) instead of the fixed
 * post types Berita / Artikel / Info Regulasi / Pengumuman. Existing posts start under
 * "Materi Bimtek Pilihan" and can be moved to a more specific category in the admin.
 */
return new class extends Migration
{
    private const OLD_TYPES = ['berita' => 'Berita', 'artikel' => 'Artikel', 'regulasi' => 'Info Regulasi', 'pengumuman' => 'Pengumuman'];

    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('slug')->constrained()->nullOnDelete();
        });

        Category::syncDefaults();
        $default = Category::where('name', 'Materi Bimtek Pilihan')->value('id');
        DB::table('posts')->update(['category_id' => $default]);

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('category')->nullable()->after('slug');
        });
        DB::table('posts')->update(['category' => 'artikel']);
        Schema::table('posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
    }
};
