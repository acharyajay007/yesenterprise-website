<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('products')->exists() && Artisan::call('catalogue:enrich', ['--apply' => true]) !== 0) {
            throw new RuntimeException('Catalogue enrichment failed: '.Artisan::output());
        }
    }

    public function down(): void
    {
        // Content rollback must use the private backup, never overwrite subsequent owner edits.
    }
};
