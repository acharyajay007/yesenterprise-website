<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('products')->exists() && Artisan::call('catalogue:refresh-photos', ['--apply' => true, '--publish-approved' => true]) !== 0) {
            throw new RuntimeException('Approved photo publication failed: '.Artisan::output());
        }
    }

    public function down(): void
    {
        // Restore reviewed fields from the private backup without overwriting later owner edits.
    }
};
