<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('products')->exists() && Artisan::call('catalogue:refresh-photos', ['--apply' => true]) !== 0) {
            throw new RuntimeException('Product photo refresh failed: '.Artisan::output());
        }
    }

    public function down(): void
    {
        // Restore from the private backup only after checking for subsequent owner edits.
    }
};
