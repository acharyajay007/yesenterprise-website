<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogueTransfer;
use App\Services\ProductContent;
use Database\Seeders\WebsiteSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProductContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(WebsiteSeeder::class);
    }

    public function test_all_seeded_products_have_unique_localized_content_and_truthful_options(): void
    {
        $content = app(ProductContent::class);
        $products = Product::all();
        $this->assertCount(507, $products);
        foreach (config('website.locales') as $locale) {
            $descriptions = [];
            $metadata = [];
            foreach ($products as $product) {
                $copy = $product->translations[$locale];
                $this->assertNotEmpty($copy['details'], $product->slug);
                $this->assertNotEmpty($copy['selection_guide'], $product->slug);
                $this->assertNotEmpty($copy['ordering_notes'], $product->slug);
                $this->assertLessThanOrEqual(170, mb_strlen($copy['seo_description']), $product->slug);
                $this->assertStringNotContainsString("\u{FFFD}", $copy['title'], $product->slug);
                $this->assertStringNotContainsString('products.guides.', $copy['selection_guide']);
                $this->assertStringNotContainsString('site.width', $copy['details']);
                $this->assertStringContainsString($copy['title'], $copy['description']);
                $descriptions[] = $copy['description'];
                $metadata[] = $copy['seo_description'];
                $this->assertSame([], $content->changes($product), 'Non-idempotent content: '.$product->slug);
            }
            $this->assertCount(507, array_unique($descriptions), $locale.' duplicate descriptions');
            $this->assertCount(507, array_unique($metadata), $locale.' duplicate meta descriptions');
        }
        $colour = Product::where('slug', 'lx-lc6730')->firstOrFail();
        $this->assertContains(['label' => 'products.colour', 'value' => 'Dark Yellow'], $colour->specifications);
        $translucent = Product::where('slug', 'lx-lt403d')->firstOrFail();
        $this->assertContains(['label' => 'products.colour', 'value' => 'Dark Yellow'], $translucent->specifications);
        $laminate = Product::where('slug', 'sunstar-lamination')->firstOrFail();
        $this->assertContains('G8 Gloss', $laminate->variants);
        $this->assertContains('M8 Matt', $laminate->variants);
        $this->assertNotContains(['label' => 'baseFilm', 'value' => '80 microns'], $laminate->specifications);
        $this->assertSame(0, $laminate->catalogueVariants()->count());
        $rainproof = Product::where('slug', 'signtek-led-power-supply')->firstOrFail();
        $waterproof = Product::where('slug', 'signtek-led-power-supply-2')->firstOrFail();
        $this->assertNotSame($rainproof->text('title'), $waterproof->text('title'));
        $this->assertContains(['label' => 'products.ip_rating', 'value' => 'IP65'], $rainproof->specifications);
        $this->assertContains(['label' => 'products.ip_rating', 'value' => 'IP67'], $waterproof->specifications);
        $this->assertNotContains('products.power_options', array_column($waterproof->specifications, 'label'));
        $conflict = Product::where('slug', 'jindal-bb260')->firstOrFail();
        $this->assertNotContains('site.weight', array_column($conflict->specifications, 'label'));
        $this->assertStringContainsString('Conflicting supplier', implode(' ', $content->review($conflict)));
        $this->get('/en/products/sunstar-lamination')->assertOk()->assertSee('Choosing this material')
            ->assertSee('not a live-stock list')->assertSee('Supplier-listed ink systems')
            ->assertDontSee('"offers"', false)->assertDontSee('"aggregateRating"', false);
        $this->get('/gu/products/lx-lc6730')->assertOk()->assertSee('આ સામગ્રી કેવી રીતે પસંદ કરવી')->assertSee('Dark Yellow');
        $this->get('/hi/products/3m-7725')->assertOk()->assertSee('तकनीकी पेज सत्यापित नहीं हो सका');
    }

    public function test_enrichment_previews_backs_up_and_preserves_owner_changes(): void
    {
        Storage::fake('local');
        $product = Product::where('slug', 'fabawn')->firstOrFail();
        $translations = $product->translations;
        $translations['en']['description'] = 'Owner-written project description.';
        $translations['en']['details'] = 'Owner-verified details.';
        unset($translations['hi']['selection_guide']);
        $product->update(['translations' => $translations, 'seo' => ['en' => ['title' => 'Owner SEO']],
            'specifications' => [['label' => 'Owner size', 'value' => 'Custom']], 'variants' => ['Owner variant']]);
        $category = Category::where('slug', 'vinyl')->firstOrFail();
        $categoryCopy = $category->translations;
        $categoryCopy['en']['description'] = 'Owner category description.';
        $category->update(['translations' => $categoryCopy]);
        $this->artisan('catalogue:enrich')->assertSuccessful();
        $this->assertArrayNotHasKey('selection_guide', $product->fresh()->translations['hi']);
        $this->assertCount(0, Storage::disk('local')->files('catalogue-backups'));
        $this->artisan('catalogue:enrich', ['--apply' => true])->assertSuccessful();
        $fresh = $product->fresh();
        $this->assertSame('Owner-written project description.', $fresh->translations['en']['description']);
        $this->assertSame('Owner-verified details.', $fresh->translations['en']['details']);
        $this->assertNotEmpty($fresh->translations['hi']['selection_guide']);
        $this->assertSame($product->specifications, $fresh->specifications);
        $this->assertSame(['Owner variant'], $fresh->variants);
        $this->assertSame($product->seo, $fresh->seo);
        $this->assertSame($product->image_path, $fresh->image_path);
        $this->assertSame($product->source_url, $fresh->source_url);
        $this->assertSame('Owner category description.', $category->fresh()->translations['en']['description']);
        $files = Storage::disk('local')->files('catalogue-backups');
        $this->assertCount(1, $files);
        $backup = json_decode(Storage::disk('local')->get($files[0]), true, flags: JSON_THROW_ON_ERROR);
        $saved = collect($backup['products'])->firstWhere('id', $product->id);
        $this->assertSame($translations, $saved['translations']);
        $this->artisan('catalogue:enrich', ['--apply' => true])->assertSuccessful();
        $this->assertCount(1, Storage::disk('local')->files('catalogue-backups'));
        $fresh->source_url = 'https://example.invalid/owner-replacement-source';
        $this->assertSame([], app(ProductContent::class)->changes($fresh));
    }

    public function test_content_is_editable_and_survives_catalogue_transfer(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $product = Product::where('slug', 'fabawn')->firstOrFail();
        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['translations.gu.details' => 'સંપાદિત ઉત્પાદનની વિગતો.'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('સંપાદિત ઉત્પાદનની વિગતો.', $product->fresh()->translations['gu']['details']);
        $transfer = app(CatalogueTransfer::class);
        $export = $transfer->export();
        $row = collect($export['products'])->firstWhere('slug', 'fabawn');
        $row['translations']['hi']['selection_guide'] = 'संपादित चयन मार्गदर्शन।';
        $this->assertSame(1, $transfer->import(json_encode(['format' => $export['format'], 'products' => [$row]])));
        $this->assertSame('संपादित चयन मार्गदर्शन।', $product->fresh()->translations['hi']['selection_guide']);
    }
}
