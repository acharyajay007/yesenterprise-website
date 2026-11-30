<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'pages'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('seo')->nullable());
        }
        Schema::table('products', fn (Blueprint $table) => $table->json('related_product_ids')->nullable());
        Schema::table('pages', function (Blueprint $table) {
            $table->boolean('published')->default(true);
            $table->boolean('show_in_navigation')->default(false);
            $table->json('designs')->nullable();
        });
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 100)->unique();
            $table->string('name', 150);
            $table->json('translations')->nullable();
            $table->json('attributes')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('media_approved')->default(false);
            $table->boolean('published')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 150)->unique();
            $table->json('translations');
            $table->json('seo')->nullable();
            $table->timestamps();
        });
        foreach (config('website.categories') as $slug) {
            $translations = [];
            foreach (config('website.locales') as $locale) {
                $translations[$locale] = ['title' => trans($slug, [], $locale), 'description' => ''];
            }
            DB::table('categories')->insert(['slug' => $slug, 'translations' => json_encode($translations), 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::create('page_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('locale', 2);
            $table->json('design');
            $table->string('action', 30);
            $table->timestamps();
        });
        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('source', 500)->unique();
            $table->string('destination', 500);
            $table->unsignedSmallInteger('status')->default(301);
            $table->timestamps();
        });
        Schema::create('seo_settings', function (Blueprint $table) {
            $table->id();
            $table->string('title_suffix')->default('Yes Enterprise Rajkot');
            $table->string('social_image')->nullable();
            $table->string('google_verification', 200)->nullable();
            $table->string('bing_verification', 200)->nullable();
            $table->boolean('allow_indexing')->default(true);
            $table->timestamps();
        });
        DB::table('seo_settings')->insert(['title_suffix' => 'Yes Enterprise Rajkot', 'allow_indexing' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        foreach (['seo_settings', 'redirects', 'page_revisions', 'categories', 'product_variants'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['seo', 'related_product_ids']));
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn(['seo', 'published', 'show_in_navigation', 'designs']));
    }
};
