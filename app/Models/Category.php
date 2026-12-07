<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasSlug;

    protected string $slugSource = 'name';

    protected $fillable = ['name', 'slug', 'description', 'sort', 'is_active'];

    /** The site's program categories ("Bimtek & Training" menu), in display order. */
    public const DEFAULTS = [
        'Bimtek Aset & BMD', 'Bimtek BLU / BLUD', 'Bimtek BUMD / BUMDes', 'Bimtek Desa / Distrik',
        'Bimtek Dinas PU & Tata Ruang', 'Bimtek DPRD', 'Bimtek GIS', 'Bimtek Hukum', 'Bimtek Humas & Protokol',
        'Bimtek Kearsipan', 'Bimtek Kepegawaian', 'Bimtek Kependudukan & Catatan Sipil', 'Bimtek Kesehatan',
        'Bimtek Keuangan', 'Bimtek Lingkungan Hidup', 'Bimtek MC & Protokoler', 'Bimtek Pemadam Kebakaran (Damkar)',
        'Bimtek Pemerintah Daerah', 'Bimtek Penanaman Modal', 'Bimtek Pengadaan Barang & Jasa', 'Bimtek Perguruan Tinggi',
        'Bimtek Perpajakan', 'Bimtek Pertanahan', 'Bimtek Rumah Sakit & Puskesmas', 'Bimtek Satpol PP',
        'Materi Bimtek Pilihan', 'Pelatihan Swasta', 'Pelatihan Terbaru', 'Pelatihan Umum', 'Training Swasta', 'Training Terbaru',
    ];

    /** Earlier categories and the new category their topics and classes move to. */
    public const RENAMED = [
        'Pengelolaan Keuangan Daerah' => 'Bimtek Keuangan',
        'Pengadaan Barang & Jasa' => 'Bimtek Pengadaan Barang & Jasa',
        'Kearsipan' => 'Bimtek Kearsipan',
        'Pemerintahan Desa' => 'Bimtek Desa / Distrik',
        'Kepegawaian & SDM' => 'Bimtek Kepegawaian',
        'Perencanaan & Penganggaran' => 'Bimtek Pemerintah Daerah',
        'Kesehatan' => 'Bimtek Kesehatan',
        'Perguruan Tinggi' => 'Bimtek Perguruan Tinggi',
    ];

    /**
     * Make the category list match DEFAULTS: earlier categories are renamed (or merged into
     * an existing one, moving their topics and classes), missing ones created, and the order set.
     * Categories an admin added outside both lists are left as they are.
     */
    public static function syncDefaults(): void
    {
        foreach (self::RENAMED as $old => $new) {
            $from = static::where('name', $old)->first();
            if (! $from) {
                continue;
            }
            $to = static::where('name', $new)->first();
            if (! $to) {
                $from->update(['name' => $new, 'slug' => static::uniqueSlug($new, $from->id), 'is_active' => true]);
                continue;
            }
            Topic::where('category_id', $from->id)->update(['category_id' => $to->id]);
            Training::where('category_id', $from->id)->update(['category_id' => $to->id]);
            $from->delete();
        }

        foreach (self::DEFAULTS as $i => $name) {
            static::firstOrCreate(['name' => $name], ['is_active' => true])->update(['sort' => $i + 1]);
        }
    }

    protected $casts = ['is_active' => 'boolean'];

    public function trainings(): HasMany
    {
        return $this->hasMany(Training::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort')->orderBy('name');
    }
}
