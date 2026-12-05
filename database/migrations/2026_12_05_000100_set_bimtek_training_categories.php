<?php

use App\Models\Category;
use Illuminate\Database\Migrations\Migration;

/** Program categories for the "Bimtek & Training" menu; earlier categories are renamed or merged. */
return new class extends Migration
{
    public function up(): void
    {
        Category::syncDefaults();
    }

    public function down(): void
    {
        // Renames and merges are not undone: topics keep the category they were moved to.
    }
};
