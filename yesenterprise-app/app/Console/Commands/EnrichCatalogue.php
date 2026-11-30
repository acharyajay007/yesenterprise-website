<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Services\ProductContent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class EnrichCatalogue extends Command
{
    protected $signature = 'catalogue:enrich {--apply : Persist changes after writing a private backup}';

    protected $description = 'Preview or apply evidence-backed multilingual catalogue content without replacing owner edits';

    public function handle(ProductContent $content): int
    {
        return DB::transaction(function () use ($content): int {
            $updates = [];
            $backup = ['products' => [], 'categories' => []];
            foreach (Product::query()->lockForUpdate()->get() as $product) {
                if ($changes = $content->changes($product)) {
                    $backup['products'][] = ['id' => $product->id, 'slug' => $product->slug] + $product->only(array_keys($changes));
                    $updates[] = [$product, $changes];
                }
            }
            $productCount = count($updates);
            foreach (Category::query()->lockForUpdate()->get() as $category) {
                if ($changes = $content->categoryChanges($category)) {
                    $backup['categories'][] = $category->only(['id', 'slug', 'translations']);
                    $updates[] = [$category, $changes];
                }
            }
            $this->info(($this->option('apply') ? 'Apply' : 'Preview only').': '.$productCount.' products and '.count($backup['categories']).' categories to update.');
            if ($this->option('apply') && $updates) {
                $path = 'catalogue-backups/'.now()->format('Ymd-His').'-'.Str::uuid().'.json';
                if (! Storage::disk('local')->put($path, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException('Private catalogue backup failed. No content was changed.');
                }
                foreach ($updates as [$record, $changes]) {
                    $record->update($changes);
                }
                $this->info('Private backup: '.$path);
            }
            $this->comment('Owner-edited fields, media, URLs, custom SEO, publication and existing SKUs are preserved. Missing options remain subject to confirmation.');

            return self::SUCCESS;
        });
    }
}
