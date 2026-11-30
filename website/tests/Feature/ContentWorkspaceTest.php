<?php

namespace Tests\Feature;

use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Category;
use App\Models\Page;
use App\Models\PageRevision;
use App\Models\Product;
use App\Models\Redirect;
use App\Models\SeoSetting;
use App\Models\User;
use App\Services\CatalogueTransfer;
use App\Services\PageDesign;
use Database\Seeders\WebsiteSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ContentWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(WebsiteSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_admin' => true]);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $user;
    }

    private function saveUrl(Page $page, string $locale = 'en'): string
    {
        return route('editor.save', ['page' => $page->id, 'locale' => $locale]);
    }

    private function design(int $version = 0, string $action = 'draft'): array
    {
        return ['action' => $action, 'html' => '<div class="hero"><h1>Custom published heading</h1><p>Custom page content.</p></div>',
            'css' => '.hero { color: red; padding: 24px; display:flex; flex-direction:column; } @media (max-width: 576px) {.hero {padding:12px}}',
            'version' => $version];
    }

    public function test_builder_requires_admin_and_previews_are_private_and_noindex(): void
    {
        $page = Page::where('slug', 'about')->firstOrFail();
        $url = route('editor.edit', ['page' => $page->id, 'locale' => 'en']);
        $this->get($url)->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->get($url)->assertForbidden();
        $this->postJson($this->saveUrl($page), $this->design())->assertForbidden();
        $this->admin();
        $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('Visual editor');
        $this->postJson($this->saveUrl($page), $this->design())->assertOk();
        $this->get(route('editor.preview', ['page' => $page->id, 'locale' => 'en']))
            ->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('Custom published heading');
    }

    public function test_drafts_publish_revisions_restore_and_reset_preserve_original_layouts(): void
    {
        $this->admin();
        $page = Page::where('slug', 'about')->firstOrFail();
        $this->postJson($this->saveUrl($page), $this->design())->assertOk()->assertJsonPath('version', 1);
        $this->get('/en/about')->assertOk()->assertDontSee('Custom published heading');
        $this->postJson($this->saveUrl($page), $this->design(0))->assertStatus(409);
        $this->postJson($this->saveUrl($page), $this->design(1, 'publish'))->assertOk();
        $this->get('/en/about')->assertOk()->assertSee('Custom published heading')->assertSee('#visual-page .hero', false);
        $this->get('/gu/about')->assertOk()->assertDontSee('Custom published heading');
        $revision = PageRevision::where('page_id', $page->id)->firstOrFail();
        $this->postJson($this->saveUrl($page), ['action' => 'restore', 'revision_id' => $revision->id, 'version' => 2])->assertOk();
        $this->postJson($this->saveUrl($page), ['action' => 'reset', 'version' => 3])->assertOk();
        $this->get('/en/about')->assertOk()->assertDontSee('Custom published heading');
        $this->assertDatabaseCount('page_revisions', 4);
    }

    public function test_publishing_requires_visible_content_and_one_main_heading(): void
    {
        $this->admin();
        $page = Page::firstOrFail();
        foreach (['<p>No heading</p>', '<h1>One</h1><h1>Two</h1>'] as $html) {
            $this->postJson($this->saveUrl($page), array_replace($this->design(0, 'publish'), ['html' => $html]))
                ->assertUnprocessable()->assertJsonValidationErrors('html');
        }
    }

    public function test_html_and_css_are_sanitized_and_responsive_styles_are_scoped(): void
    {
        $design = app(PageDesign::class)->sanitize('<h1>Title</h1><script>alert(1)</script><img src="x" onerror="alert(1)"><a href="javascript:alert(1)">Bad</a><iframe src="/admin"></iframe>',
            '.hero {position:fixed; color:red; display:flex; gap:12px} @media (max-width: 576px) {.hero {padding:12px}}');
        $this->assertStringNotContainsString('<script', $design['html']);
        $this->assertStringNotContainsString('onerror', $design['html']);
        $this->assertStringNotContainsString('javascript:', $design['html']);
        $this->assertStringNotContainsString('iframe', $design['html']);
        $this->assertStringNotContainsString('position', $design['css']);
        $this->assertStringContainsString('#visual-page .hero', $design['css']);
        $this->assertStringContainsString('display:flex', $design['css']);
        $this->assertStringContainsString('@media', $design['css']);
    }

    public function test_imports_and_unsafe_stylesheets_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(PageDesign::class)->sanitize('<h1>Title</h1>', '@import url("https://example.invalid/x.css");');
    }

    public function test_image_upload_requires_rights_and_never_accepts_svg(): void
    {
        $this->admin();
        Storage::fake('media');
        $this->postJson(route('editor.upload'), ['files' => [UploadedFile::fake()->createWithContent('photo.png', file_get_contents(public_path('assets/yes-enterprise-logo.png')))]])->assertUnprocessable();
        $this->postJson(route('editor.upload'), ['rights_confirmed' => true, 'files' => [UploadedFile::fake()->createWithContent('photo.png', file_get_contents(public_path('assets/yes-enterprise-logo.png')))]])->assertOk()->assertJsonCount(1, 'data');
        $this->postJson(route('editor.upload'), ['rights_confirmed' => true, 'files' => [UploadedFile::fake()->createWithContent('unsafe.svg', '<svg onload="alert(1)"/>')]])->assertUnprocessable();
    }

    public function test_new_pages_are_drafts_until_published_and_can_appear_in_navigation(): void
    {
        $this->admin();
        $translations = [];
        foreach (config('website.locales') as $locale) {
            $translations[$locale] = ['title' => 'New custom page', 'description' => 'Page description', 'seo_description' => 'Custom page description'];
        }
        Livewire::test(CreatePage::class)->fillForm(['slug' => 'new-page', 'translations' => $translations,
            'published' => false, 'show_in_navigation' => true])->call('create')->assertHasNoFormErrors();
        $page = Page::where('slug', 'new-page')->firstOrFail();
        $this->get('/en/pages/new-page')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/pages/new-page');
        $page->update(['published' => true]);
        $this->get('/en/pages/new-page')->assertOk()->assertSee('New custom page');
        $this->get('/en')->assertSee('/en/pages/new-page');
        $this->get('/sitemap.xml')->assertSee('/gu/pages/new-page');
    }

    public function test_variants_preserve_legacy_choices_and_validate_product_specific_enquiries(): void
    {
        Mail::fake();
        $product = Product::where('slug', 'fabawn')->firstOrFail();
        $old = $product->variants;
        $product->catalogueVariants()->create(['sku' => 'AWN-BLUE', 'name' => 'Blue fabric', 'published' => true,
            'translations' => ['gu' => ['title' => 'Blue Gujarati']], 'attributes' => [['label' => 'Colour', 'value' => 'Blue']]]);
        $product->catalogueVariants()->create(['sku' => 'AWN-HIDDEN', 'name' => 'Unpublished', 'published' => false]);
        $this->get('/en/products/fabawn')->assertSee('AWN-BLUE')->assertDontSee('AWN-HIDDEN');
        $this->get('/gu/products/fabawn')->assertSee('Blue Gujarati');
        $this->get('/en/contact?product=fabawn&variant=AWN-BLUE')->assertSee('value="AWN-BLUE"', false);
        $this->post('/en/contact', ['name' => 'Example', 'email' => 'example@example.invalid', 'message' => 'Variant enquiry',
            'consent' => '1', 'product' => 'fabawn', 'variant' => 'AWN-BLUE'])->assertRedirect();
        $this->assertDatabaseHas('submissions', ['variant' => 'AWN-BLUE']);
        $this->post('/en/contact', ['name' => 'Example', 'email' => 'example@example.invalid', 'message' => 'Variant enquiry',
            'consent' => '1', 'product' => 'fabawn', 'variant' => 'AWN-HIDDEN'])->assertSessionHasErrors('variant');
        $this->assertSame($old, $product->fresh()->variants);
    }

    public function test_admin_can_manage_structured_variants_and_related_products(): void
    {
        $this->admin();
        $product = Product::where('slug', 'fabawn')->firstOrFail();
        $related = Product::published()->where('id', '!=', $product->id)->firstOrFail();
        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])->fillForm([
            'catalogueVariants' => [['sku' => 'ADMIN-VARIANT', 'name' => 'Admin variant',
                'translations' => ['en' => ['title' => 'Admin variant']], 'attributes' => [],
                'published' => true, 'media_approved' => false, 'sort_order' => 0]],
            'related_product_ids' => [$related->id],
        ])->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseHas('product_variants', ['product_id' => $product->id, 'sku' => 'ADMIN-VARIANT', 'published' => true]);
        $this->assertSame([$related->id], array_map('intval', $product->fresh()->related_product_ids));
    }

    public function test_visual_designs_preserve_contact_form_and_catalogue_listing(): void
    {
        $this->admin();
        $contact = Page::where('slug', 'contact')->firstOrFail();
        $this->postJson($this->saveUrl($contact), $this->design(0, 'publish'))->assertOk();
        $response = $this->get('/en/contact')->assertOk()->assertSee('Custom published heading')->assertSee('name="consent"', false);
        $this->assertSame(1, preg_match_all('/<h1\b/', $response->getContent()));
        $catalogue = Page::create(['slug' => 'catalogue', 'published' => true, 'translations' => $contact->translations]);
        $this->postJson($this->saveUrl($catalogue), $this->design(0, 'publish'))->assertOk();
        $response = $this->get('/en/catalogue')->assertOk()->assertSee('Custom published heading')->assertSee('catalogue-filters');
        $this->assertSame(1, preg_match_all('/<h1\b/', $response->getContent()));
    }

    public function test_seo_controls_reach_metadata_social_tags_schema_and_sitemap(): void
    {
        config(['website.indexable' => true]);
        $product = Product::where('slug', 'fabawn')->firstOrFail();
        $product->update(['seo' => ['en' => ['title' => 'Custom search title', 'description' => 'Custom search description',
            'social_title' => 'Social heading', 'social_description' => 'Social snippet', 'noindex' => true]]]);
        $this->get('/en/products/fabawn')->assertOk()->assertSee('Custom search title | Yes Enterprise Rajkot')
            ->assertSee('Custom search description')->assertSee('Social heading')->assertSee('twitter:card')
            ->assertSee('"@type":"Product"', false)->assertSee('noindex,follow', false);
        $this->get('/sitemap.xml')->assertDontSee('/en/products/fabawn')->assertSee('/gu/products/fabawn');
        SeoSetting::firstOrFail()->update(['allow_indexing' => false, 'google_verification' => 'verification-code']);
        $this->get('/robots.txt')->assertSee('Disallow: /');
        $this->get('/en')->assertSee('verification-code')->assertSee('noindex,follow', false);
    }

    public function test_faq_schema_matches_visible_answers_and_canonical_override(): void
    {
        $page = Page::where('slug', 'about')->firstOrFail();
        $page->update(['seo' => ['en' => ['schema_type' => 'FAQPage', 'canonical_path' => '/en/about',
            'faqs' => [['question' => 'Where are you?', 'answer' => 'Rajkot, Gujarat.']]]]]);
        $this->get('/en/about')->assertSee('Where are you?')->assertSee('Rajkot, Gujarat.')->assertSee('"@type":"FAQPage"', false)
            ->assertSee('rel="canonical" href="'.url('/en/about').'"', false);
        $this->get('/sitemap.xml')->assertDontSee('<loc>'.url('/en/about').'</loc>', false);
    }

    public function test_categories_are_editable_and_have_seo_friendly_pages(): void
    {
        $category = Category::where('slug', 'awnings')->firstOrFail();
        $translations = $category->translations;
        $translations['en']['title'] = 'Custom awning category';
        $category->update(['translations' => $translations, 'seo' => ['en' => ['title' => 'Awning category SEO']]]);
        config(['website.indexable' => true]);
        $this->get('/en/categories/awnings')->assertOk()->assertSee('Custom awning category')->assertSee('Awning category SEO')
            ->assertSee('rel="canonical" href="'.route('category', ['locale' => 'en', 'category' => 'awnings']).'"', false);
        $this->get('/sitemap.xml')->assertSee('/hi/categories/awnings');
    }

    public function test_pagination_alternates_and_category_metadata_point_to_the_correct_pages(): void
    {
        $category = Category::where('slug', 'vinyl')->firstOrFail();
        $this->get('/en/categories/vinyl?page=2')->assertOk()
            ->assertSee('rel="canonical" href="'.url('/en/categories/vinyl').'?page=2"', false)
            ->assertSee('hreflang="gu" href="'.url('/gu/categories/vinyl').'?page=2"', false)
            ->assertSee('<title>'.e($category->text('title')).' catalogue - Page 2 |', false);
        $this->get('/en/catalogue?page=2')->assertOk()
            ->assertSee('hreflang="hi" href="'.url('/hi/catalogue').'?page=2"', false);
        $this->get('/en/catalogue?category=vinyl')->assertOk()
            ->assertSee('hreflang="gu" href="'.url('/gu/categories/vinyl').'"', false)
            ->assertSee('<title>'.e($category->text('title')).' catalogue |', false);
        $this->get('/en/categories/vinyl?page=10000')->assertNotFound();
        $product = Product::where('slug', 'fabawn')->firstOrFail();
        $product->update(['seo' => ['gu' => ['noindex' => true], 'hi' => ['canonical_path' => '/hi/awnings']]]);
        $response = $this->get('/en/products/fabawn')->assertOk();
        $this->assertDoesNotMatchRegularExpression('/<link rel="alternate" hreflang="(?:gu|hi)"/', $response->getContent());
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $matches);
        $schemas = array_map(fn (string $json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $matches[1]);
        $breadcrumbs = collect($schemas)->firstWhere('@type', 'BreadcrumbList')['itemListElement'];
        $this->assertSame([1, 2, 3], array_column($breadcrumbs, 'position'));
        $this->assertSame(url('/en/categories/awnings'), $breadcrumbs[1]['item']);
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $urls = array_map(fn ($node) => (string) $node, simplexml_load_string($sitemap)->xpath('//*[local-name()="loc"]'));
        $this->assertCount(count(array_unique($urls)), $urls);
        $this->get('/en/categories/awnings')->assertSee('<title>Awnings catalogue |', false);
        $this->get('/en/products/sheets')->assertSee('<title>Sheets &amp; boards - Material enquiry |', false);
    }

    public function test_redirects_preserve_renamed_products_and_reject_loops(): void
    {
        $product = Product::where('slug', 'fabawn')->firstOrFail();
        $product->update(['slug' => 'fabawn-new']);
        $this->get('/gu/products/fabawn')->assertStatus(301)->assertRedirect('/gu/products/fabawn-new');
        $this->get('/en/products/fabawn-new')->assertOk();
        $this->expectException(ValidationException::class);
        Redirect::create(['source' => '/en/products/fabawn-new', 'destination' => '/en/products/fabawn', 'status' => 301]);
    }

    public function test_catalogue_transfer_roundtrips_and_preserves_photos_seo_and_submissions(): void
    {
        $product = Product::where('slug', 'fabawn')->firstOrFail();
        $product->update(['seo' => ['en' => ['title' => 'Keep SEO']]]);
        $product->catalogueVariants()->create(['sku' => 'ROUNDTRIP', 'name' => 'Round trip', 'published' => true, 'sort_order' => 1]);
        $transfer = app(CatalogueTransfer::class);
        $payload = $transfer->export();
        $row = collect($payload['products'])->firstWhere('slug', 'fabawn');
        $row['translations']['en']['title'] = 'Imported product title';
        $count = $transfer->import(json_encode(['format' => $payload['format'], 'products' => [$row]]));
        $this->assertSame(1, $count);
        $this->assertSame('Imported product title', $product->fresh()->text('title'));
        $this->assertSame($product->image_path, $product->fresh()->image_path);
        $this->assertSame('Keep SEO', $product->fresh()->seo['en']['title']);
        $this->assertDatabaseCount('product_variants', 1);
        $this->assertDatabaseCount('submissions', 0);
        $this->get(route('catalogue.export'))->assertRedirect('/admin/login');
        $this->admin();
        $this->get(route('catalogue.export'))->assertOk()->assertHeader('Content-Type', 'application/json');
    }

    public function test_invalid_import_is_atomic_and_does_not_delete_existing_products(): void
    {
        $payload = app(CatalogueTransfer::class)->export();
        $rows = array_slice($payload['products'], 0, 2);
        $old = Product::where('slug', $rows[0]['slug'])->firstOrFail()->text('title');
        $rows[0]['translations']['en']['title'] = 'Should not persist';
        $rows[1]['category'] = 'missing-category';
        try {
            app(CatalogueTransfer::class)->import(json_encode(['format' => $payload['format'], 'products' => $rows]));
            $this->fail('Invalid category was imported.');
        } catch (ValidationException) {
            $this->assertSame($old, Product::where('slug', $rows[0]['slug'])->firstOrFail()->text('title'));
        }
    }
}
