<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductPhotography;
use Database\Seeders\WebsiteSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProductPhotographyTest extends TestCase
{
    use RefreshDatabase;

    private function upgrades(bool $refreshed = true): array
    {
        $upgrades = json_decode(file_get_contents(database_path('seeders/data/reviewed-photo-upgrades.json')), true, flags: JSON_THROW_ON_ERROR)['products'];
        if ($refreshed) {
            foreach ($this->refreshes() as $slug => $photo) {
                $upgrades[$slug]['replacement'] = $photo['replacement'];
            }
        }

        return $upgrades;
    }

    private function refreshes(): array
    {
        return json_decode(file_get_contents(database_path('seeders/data/product-photo-refresh.json')), true, flags: JSON_THROW_ON_ERROR)['products'];
    }

    public function test_authorized_publication_replaces_approved_defaults_and_exposes_refreshed_images_in_production(): void
    {
        $this->seed(WebsiteSeeder::class);
        Storage::fake('local');
        config(['website.indexable' => true]);
        $photos = $this->refreshes();
        $product = Product::where('slug', 'lx-lc5110')->firstOrFail();
        $product->update([...$photos[$product->slug]['previous'], 'media_approved' => true]);
        $before = $product->only(['translations', 'additional_images', 'seo', 'source_url']);
        $this->artisan('catalogue:refresh-photos', ['--publish-approved' => true])->assertSuccessful();
        $this->assertSame($photos[$product->slug]['previous']['image_path'], $product->refresh()->image_path);
        $this->assertCount(0, Storage::disk('local')->allFiles('catalogue-backups'));
        $this->artisan('catalogue:refresh-photos', ['--publish-approved' => true, '--apply' => true])->assertSuccessful();
        foreach ($photos as $slug => $photo) {
            $published = Product::where('slug', $slug)->firstOrFail();
            $this->assertSame($photo['replacement'], $published->only(array_keys($photo['replacement'])), $slug);
            $this->assertTrue($published->media_approved, $slug);
            $this->assertNotNull($published->imageUrl(), $slug);
        }
        $this->assertSame($before, $product->refresh()->only(array_keys($before)));
        $backup = Storage::disk('local')->allFiles('catalogue-backups');
        $this->assertCount(1, $backup);
        $data = json_decode(Storage::disk('local')->get($backup[0]), true);
        $this->assertCount(224, $data['products']);
        $this->artisan('catalogue:refresh-photos', ['--publish-approved' => true, '--apply' => true])
            ->expectsOutputToContain('0 product photos to update.')->assertSuccessful();
        $this->assertCount(1, Storage::disk('local')->allFiles('catalogue-backups'));
        $this->get('/en')->assertOk()->assertSee('homepage-products/jindal-fl300.webp');
        $this->get('/en/products/lx-lc5110')->assertOk()->assertSee($photos['lx-lc5110']['replacement']['image_path']);
    }

    public function test_authorized_publication_preserves_owner_photos_metadata_and_framing(): void
    {
        $this->seed(WebsiteSeeder::class);
        $changes = [
            ['image_path' => 'uploads/owner.webp'],
            ['image_source_url' => 'https://example.invalid/owner-photo'],
            ['image_fit' => 'cover'],
            ['image_notice' => 'ownerCategory'],
            ['brand' => 'Owner brand'],
            ['category' => 'board'],
        ];
        foreach (array_values(array_slice(array_keys($this->refreshes()), 0, count($changes))) as $index => $slug) {
            $product = Product::where('slug', $slug)->firstOrFail();
            $product->update([...$changes[$index], 'media_approved' => true]);
            $this->assertSame([], app(ProductPhotography::class)->approvedChanges($product), $slug);
        }
    }

    public function test_reviewed_assets_have_native_dimensions_integrity_and_explicit_source_associations(): void
    {
        $upgrades = $this->upgrades(false);
        $supplierProducts = collect(json_decode(file_get_contents(database_path('seeders/data/supplier-products.json')), true, flags: JSON_THROW_ON_ERROR)['products'])->keyBy('slug');
        $this->assertCount(482, $upgrades);
        $this->assertCount(76, array_filter($upgrades, fn (array $photo) => $photo['replacement']['image_path'] === null));
        $this->assertCount(15, array_filter($upgrades, fn (array $photo) => $photo['evidence']['association'] === 'labelled-native-model-swatch'));
        foreach ($upgrades as $slug => $photo) {
            $replacement = $photo['replacement'];
            $evidence = $photo['evidence'];
            $this->assertNotEmpty($photo['previous'], $slug);
            $this->assertContains($replacement['image_fit'], ['cover', 'contain']);
            if ($photo['category'] === 'lighting') {
                $this->assertSame('contain', $replacement['image_fit']);
                if (str_contains($slug, 'converter') && preg_match('/\b(\d+)W\b/i', $evidence['source_title'], $rating)) {
                    $this->assertStringContainsString('-'.strtolower($rating[0]).'.', $evidence['image_source_url']);
                }
            }
            if ($replacement['image_path'] === null) {
                $this->assertSame('unavailable', $evidence['association']);
                $this->assertNull($replacement['image_source_url']);

                continue;
            }
            $path = public_path('media/'.$replacement['image_path']);
            $this->assertFileExists($path, $slug);
            $size = getimagesize($path);
            $this->assertSame([$evidence['width'], $evidence['height']], [$size[0], $size[1]], $slug);
            $this->assertLessThanOrEqual($evidence['original_width'], $size[0], $slug);
            $this->assertLessThanOrEqual($evidence['original_height'], $size[1], $slug);
            $this->assertSame($evidence['file_sha256'], hash_file('sha256', $path), $slug);
            $this->assertNotEmpty($replacement['image_source_url']);
            if ($evidence['association'] === 'official-model-listing') {
                $this->assertStringStartsWith('https://sunsignandtechnologies.com/product/', $replacement['image_source_url']);
                $this->assertStringStartsWith('https://sunsignandtechnologies.com/wp-content/uploads/', $evidence['image_source_url']);
                $this->assertGreaterThan(0, $evidence['source_product_id']);
                $this->assertContains($replacement['image_source_url'], $supplierProducts[$slug]['sources']);
            } elseif ($photo['brand'] === 'LX Hausys / VIZUON') {
                $this->assertStringStartsWith('https://img.lxhausys.com/', $replacement['image_source_url']);
                $this->assertGreaterThan(0, $evidence['pdf_xref']);
                if ($replacement['image_notice'] === 'supplierProduct') {
                    $this->assertSame(strtoupper(substr($slug, 3)), $evidence['source_model']);
                }
            } elseif ($photo['brand'] === '3M') {
                $this->assertStringStartsWith('https://www.ndgraphics.com/', $replacement['image_source_url']);
                $this->assertNotEmpty($evidence['family']);
            } else {
                $this->fail('Unreviewed source association: '.$slug);
            }
        }
        $this->assertSame(294, $upgrades['lx-lt4000']['evidence']['pdf_xref']);
        $this->assertSame(296, $upgrades['lx-lm5300w']['evidence']['pdf_xref']);
        $this->assertSame(288, $upgrades['lx-ldj90df']['evidence']['pdf_xref']);
    }

    public function test_fresh_catalogue_uses_reviewed_photos_and_clean_placeholders_without_public_warnings(): void
    {
        $this->seed(WebsiteSeeder::class);
        $this->assertDatabaseCount('products', 507);
        foreach ($this->upgrades() as $slug => $photo) {
            $product = Product::where('slug', $slug)->firstOrFail();
            $this->assertSame($photo['replacement'], $product->only(array_keys($photo['replacement'])), $slug);
            $this->assertFalse($product->media_approved);
        }
        $this->assertSame(0, Product::whereNull('image_path')->count());
        Product::where('slug', '3m-1179c')->update(['image_path' => null]);
        foreach (['en', 'gu', 'hi'] as $locale) {
            $this->get('/'.$locale.'/products/3m-1179c')->assertOk()
                ->assertSee('photo-placeholder')->assertDontSee('No verified')->assertDontSee('cross-brand');
            $sample = Product::where('slug', 'lx-lc5510')->firstOrFail();
            $this->get('/'.$locale.'/products/lx-lc5510')->assertOk()
                ->assertSee($sample->image_path)
                ->assertDontSee($sample->image_source_url)
                ->assertDontSee('labelled-native-model-swatch');
        }
    }

    public function test_existing_generated_defaults_are_upgraded_without_touching_other_product_data_or_galleries(): void
    {
        $this->seed(WebsiteSeeder::class);
        $photo = $this->upgrades()['lx-lc5510'];
        $product = Product::where('slug', 'lx-lc5510')->firstOrFail();
        $gallery = [['image_path' => 'customer-awnings/a07.webp', 'captions' => ['en' => 'Owner gallery'], 'media_approved' => true]];
        $product->update([...$photo['previous'][0], 'image_fit' => 'cover', 'additional_images' => $gallery, 'is_popular' => true]);
        $before = $product->only(['translations', 'specifications', 'variants', 'published', 'is_popular', 'additional_images']);
        $this->seed(WebsiteSeeder::class);
        $this->assertSame($photo['replacement'], $product->refresh()->only(array_keys($photo['replacement'])));
        $this->assertSame($before, $product->only(array_keys($before)));
        $this->assertFalse($product->media_approved);
        $this->seed(WebsiteSeeder::class);
        $this->assertSame($photo['replacement'], $product->refresh()->only(array_keys($photo['replacement'])));
    }

    public function test_owner_uploads_provenance_approvals_framing_and_empty_galleries_survive_upgrades(): void
    {
        $this->seed(WebsiteSeeder::class);
        $slugs = ['lx-lc5510', 'lx-lc5520', 'lx-lc5521', 'lx-lc5560', 'lx-lc5570'];
        $changes = [
            ['image_path' => 'uploads/owner.webp'],
            ['image_source_url' => 'https://example.invalid/owner-source'],
            ['media_approved' => true],
            ['image_fit' => 'contain'],
            ['image_notice' => 'supplied'],
        ];
        $expected = [];
        foreach ($slugs as $index => $slug) {
            $product = Product::where('slug', $slug)->firstOrFail();
            $product->update([...$this->upgrades()[$slug]['previous'][0], 'image_fit' => 'cover', ...$changes[$index], 'additional_images' => []]);
            $expected[$slug] = $product->only(['image_path', 'image_source_url', 'image_notice', 'source_url', 'media_approved', 'image_fit', 'additional_images']);
        }
        $this->seed(WebsiteSeeder::class);
        foreach ($expected as $slug => $attributes) {
            $this->assertSame($attributes, Product::where('slug', $slug)->firstOrFail()->only(array_keys($attributes)), $slug);
        }
        $default = Product::where('slug', 'lx-lc5580')->firstOrFail();
        $default->update([...$this->upgrades()['lx-lc5580']['previous'][0], 'additional_images' => []]);
        $this->seed(WebsiteSeeder::class);
        $this->assertSame([], $default->refresh()->additional_images);
    }

    public function test_legacy_defaults_with_null_photograph_provenance_are_upgraded(): void
    {
        $this->seed(WebsiteSeeder::class);
        foreach (['sfb-09-gloss-matt', 'sunstar-lamination', 'jindal-fl300'] as $slug) {
            $photo = $this->upgrades()[$slug];
            $product = Product::where('slug', $slug)->firstOrFail();
            $legacy = collect($photo['previous'])->first(fn (array $baseline) => $baseline['image_source_url'] === null);
            $this->assertNotNull($legacy);
            $product->update([...$legacy, 'image_fit' => 'cover']);
        }
        $this->seed(WebsiteSeeder::class);
        foreach (['sfb-09-gloss-matt', 'sunstar-lamination', 'jindal-fl300'] as $slug) {
            $photo = $this->upgrades()[$slug];
            $this->assertSame($photo['replacement'], Product::where('slug', $slug)->firstOrFail()->only(array_keys($photo['replacement'])));
        }
    }

    public function test_rolls_are_not_cropped_and_admin_can_change_framing_without_bypassing_approval(): void
    {
        $this->seed(WebsiteSeeder::class);
        $product = Product::where('image_fit', 'contain')->firstOrFail();
        $this->get('/en/catalogue?q='.urlencode($product->text('title')))->assertOk()->assertSee('card-photo--contain');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['image_fit' => 'cover'])->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('cover', $product->refresh()->image_fit);
        $this->assertFalse($product->media_approved);
        config(['website.indexable' => true]);
        $this->assertNull($product->imageUrl());
        $product->update(['media_approved' => true]);
        $this->assertNotNull($product->imageUrl());
    }

    public function test_refresh_assets_have_verified_model_or_family_associations_and_integrity(): void
    {
        $previous = $this->upgrades(false);
        $facts = json_decode(file_get_contents(database_path('seeders/data/product-evidence.json')), true, flags: JSON_THROW_ON_ERROR)['products'];
        foreach ($this->refreshes() as $slug => $photo) {
            $evidence = $photo['evidence'];
            $this->assertSame($previous[$slug]['replacement'], $photo['previous'], $slug);
            $this->assertContains($evidence['association'], ['official-labelled-model-swatch', 'specialist-exact-model', 'specialist-verified-series', 'specialist-verified-family', 'official-verified-family']);
            $this->assertSame($evidence['page_url'], $photo['replacement']['image_source_url']);
            $this->assertNotEmpty($evidence['caption'], $slug);
            $path = public_path('media/'.$photo['replacement']['image_path']);
            $this->assertSame($evidence['sha256'], hash_file('sha256', $path), $slug);
            $size = getimagesize($path);
            $this->assertSame([$evidence['width'], $evidence['height']], [$size[0], $size[1]], $slug);
            $this->assertLessThanOrEqual($evidence['original_width'], $size[0], $slug);
            $this->assertLessThanOrEqual($evidence['original_height'], $size[1], $slug);
            if ($evidence['association'] === 'official-labelled-model-swatch') {
                $this->assertSame(strtoupper(substr($slug, 3)), $evidence['model']);
                $this->assertContains(['label' => 'colour', 'value' => $evidence['colour']], $facts[$slug]['facts']);
                $this->assertSame($facts[$slug]['source'], $evidence['page_url']);
                $this->assertNotEmpty($evidence['document_sha256']);
                $this->assertContains($evidence['pdf_page'], [18, 19]);
            } elseif (str_contains($evidence['association'], 'family') || str_contains($evidence['association'], 'series')) {
                $this->assertSame('supplierCategory', $photo['replacement']['image_notice'], $slug);
            }
        }
    }

    public function test_photo_command_is_backed_up_idempotent_and_preserves_owner_changes(): void
    {
        $this->seed(WebsiteSeeder::class);
        Storage::fake('local');
        $photos = $this->refreshes();
        $target = Product::where('slug', 'jindal-fl300')->firstOrFail();
        $target->update([...$photos[$target->slug]['previous'], 'additional_images' => []]);
        $preserved = $target->only(['translations', 'source_url', 'specifications', 'seo', 'published', 'additional_images']);
        $ownerChanges = [
            'lx-lc5110' => ['image_path' => 'uploads/owner.webp'],
            'lx-lc5111' => ['media_approved' => true],
            'lx-lc5120' => ['image_fit' => 'contain'],
            '3m-3930' => ['image_source_url' => 'https://example.invalid/owner-source'],
            '3m-3430' => ['image_notice' => 'supplied'],
            'jindal-bl460' => ['brand' => 'Owner brand'],
            'jindal-bl510' => ['category' => 'vinyl'],
        ];
        $expected = [];
        foreach ($ownerChanges as $slug => $changes) {
            $product = Product::where('slug', $slug)->firstOrFail();
            $baseline = $photos[$slug]['previous'];
            if (isset($changes['image_fit'])) {
                $changes['image_fit'] = $baseline['image_fit'] === 'contain' ? 'cover' : 'contain';
            }
            $product->update([...$baseline, ...$changes, 'additional_images' => []]);
            $expected[$slug] = $product->refresh()->getAttributes();
        }
        $this->artisan('catalogue:refresh-photos')->expectsOutputToContain('Preview only: 1 product photos')->assertSuccessful();
        $this->assertNull($target->refresh()->image_path);
        $this->artisan('catalogue:refresh-photos --apply')->expectsOutputToContain('Apply: 1 product photos')->assertSuccessful();
        $this->assertSame($photos[$target->slug]['replacement'], $target->refresh()->only(array_keys($photos[$target->slug]['replacement'])));
        $this->assertSame($preserved, $target->only(array_keys($preserved)));
        $this->assertFalse($target->media_approved);
        $backups = collect(Storage::disk('local')->files('catalogue-backups'))->filter(fn (string $path) => str_contains($path, '-photos-'));
        $this->assertNotEmpty($backups);
        $backup = json_decode(Storage::disk('local')->get($backups->last()), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('jindal-fl300', $backup['products'][0]['slug']);
        $this->assertNull($backup['products'][0]['image_path']);
        $this->artisan('catalogue:refresh-photos --apply')->expectsOutputToContain('Apply: 0 product photos')->assertSuccessful();
        foreach ($expected as $slug => $attributes) {
            $this->assertSame($attributes, Product::where('slug', $slug)->firstOrFail()->getAttributes(), $slug);
        }
    }

    public function test_family_application_and_swatch_captions_are_localized_without_exposing_sources(): void
    {
        $this->seed(WebsiteSeeder::class);
        foreach (['en', 'gu', 'hi'] as $locale) {
            foreach (['jindal-fl300' => 'family', 'srf-bheem' => 'family', '3m-7725' => 'application', 'lx-lc6730' => 'swatch'] as $slug => $key) {
                $product = Product::where('slug', $slug)->firstOrFail();
                $caption = __('photos.'.$key, ['brand' => $product->brand], $locale);
                $this->get('/'.$locale.'/products/'.$slug)->assertOk()
                    ->assertSee($product->image_path)->assertSee($caption)
                    ->assertDontSee($product->image_source_url);
                $this->get('/'.$locale.'/catalogue?q='.urlencode($product->text('title')))->assertOk()->assertSee($caption);
            }
        }
        $swatch = Product::where('slug', 'lx-lc6730')->firstOrFail();
        $this->assertTrue(app(ProductPhotography::class)->isManufacturerSwatch($swatch));
        $swatch->update(['image_path' => 'uploads/owner-colour.webp']);
        $this->assertNull($swatch->imageCaption());
        config(['website.indexable' => true]);
        $family = Product::where('slug', 'jindal-fl300')->firstOrFail();
        $this->get('/en/products/jindal-fl300')->assertOk()->assertDontSee($family->image_path)->assertDontSee(__('photos.family', ['brand' => $family->brand], 'en'));
    }
}
