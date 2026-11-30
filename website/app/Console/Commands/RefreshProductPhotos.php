<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\ProductPhotography;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class RefreshProductPhotos extends Command
{
    protected $signature = 'catalogue:refresh-photos {--apply : Persist changes after writing a private backup} {--publish-approved : Apply the owner-authorized 2026-11-30 publication of the reviewed refresh}';

    protected $description = 'Refresh unchanged generated product photos from reviewed manufacturer and specialist sources';

    public function handle(ProductPhotography $photography): int
    {
        return DB::transaction(function () use ($photography): int {
            $updates = [];
            $backup = [];
            foreach (Product::query()->lockForUpdate()->get() as $product) {
                $changes = $this->option('publish-approved') ? $photography->approvedChanges($product) : $photography->changes($product);
                if ($changes) {
                    $path = $changes['image_path'];
                    if (! Storage::disk('media')->exists($path)) {
                        throw new RuntimeException('Photo asset is missing: '.$path.'. No photos were changed.');
                    }
                    $backup[] = ['id' => $product->id, 'slug' => $product->slug] + $product->only(array_keys($changes));
                    $updates[] = [$product, $changes];
                }
            }
            $this->info(($this->option('apply') ? 'Apply' : 'Preview only').': '.count($updates).' product photos to update.');
            if ($this->option('apply') && $updates) {
                $path = 'catalogue-backups/'.now()->format('Ymd-His').'-photos-'.Str::uuid().'.json';
                if (! Storage::disk('local')->put($path, json_encode(['products' => $backup], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException('Private photo backup failed. No photos were changed.');
                }
                foreach ($updates as [$product, $changes]) {
                    $product->update($changes);
                }
                $this->info('Private backup: '.$path);
            }
            $this->comment($this->option('publish-approved')
                ? 'Owner-authorized reviewed images are approved. Owner uploads, modified photo metadata, galleries, content and URLs are preserved.'
                : 'Owner photos, approvals, framing, galleries, product content and URLs are preserved. Web photos still require publication-rights approval.');

            return self::SUCCESS;
        });
    }
}
