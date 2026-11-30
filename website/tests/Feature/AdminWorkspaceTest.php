<?php

namespace Tests\Feature;

use App\Filament\Resources\GalleryImages\GalleryImageResource;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\ManageProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\SeoSettings\Pages\ManageSeoSettings;
use App\Filament\Resources\SeoSettings\SeoSettingResource;
use App\Filament\Resources\Submissions\SubmissionResource;
use App\Models\Page;
use App\Models\Product;
use App\Models\SeoSetting;
use App\Models\User;
use Database\Seeders\WebsiteSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_uses_the_replacement_theme_and_keeps_management_private(): void
    {
        $this->get('/admin/login')->assertOk()
            ->assertSee('data-filament-shadcn-theme=', false)
            ->assertSee('admin.css')
            ->assertSee('admin-business-brand')
            ->assertSee('Sign in')
            ->assertDontSee('Your website workspace');
        foreach (['', '/products', '/pages', '/gallery-images', '/submissions'] as $path) {
            $this->get('/admin'.$path)->assertRedirect('/admin/login');
        }
    }

    public function test_branded_workspace_and_all_management_screens_use_the_new_theme(): void
    {
        $this->seed(WebsiteSeeder::class);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $response = $this->get('/admin')->assertOk()
            ->assertSee('data-filament-shadcn-theme=', false)
            ->assertSee('admin.css')
            ->assertSee('Manage your workspace')
            ->assertSee('Publishing queue')
            ->assertSee('Recently updated')
            ->assertSee('Pages &amp; banners', false)
            ->assertSee('Enquiries &amp; applications', false);
        $this->assertSame(1, substr_count($response->getContent(), 'class="workspace-shortcuts"'));
        foreach ([ProductResource::class, PageResource::class, GalleryImageResource::class, SubmissionResource::class] as $resource) {
            $response->assertSee($resource::getUrl());
            $this->get($resource::getUrl())->assertOk()->assertSee('data-filament-shadcn-theme=', false);
        }
    }

    public function test_product_and_page_editors_are_full_pages_with_organized_tabs(): void
    {
        $this->seed(WebsiteSeeder::class);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $product = Product::where('slug', 'fabawn')->firstOrFail();
        $page = Page::where('slug', 'home')->firstOrFail();
        $productUrl = ProductResource::getUrl('edit', ['record' => $product]);
        $pageUrl = PageResource::getUrl('edit', ['record' => $page]);
        $this->get($productUrl)->assertOk()->assertSee('Content &amp; languages', false)->assertSee('Variants')->assertSee('SEO &amp; sharing', false)->assertSee('Save changes');
        $this->get($pageUrl)->assertOk()->assertSee('Publishing')->assertSee('Media &amp; banners', false)->assertSee('Visual builder')->assertSee('Save changes');
        $this->get(ProductResource::getUrl())->assertSee('Add product')->assertSee('Drafts');
        Livewire::test(ManageProducts::class)->searchTable('fabawn')->assertCanSeeTableRecords([$product])->assertSee($productUrl);
        $this->get(PageResource::getUrl())->assertSee($pageUrl)->assertSee('Add page');
        $this->get(ProductResource::getUrl('create'))->assertOk();
        $this->get(PageResource::getUrl('create'))->assertOk();
        Livewire::test(CreateProduct::class)->assertFormSet(['published' => false]);
        $product->update(['published' => false]);
        $other = Product::published()->firstOrFail();
        Livewire::test(ManageProducts::class)->set('activeTab', 'drafts')->searchTable('fabawn')
            ->assertCanSeeTableRecords([$product])->assertCanNotSeeTableRecords([$other]);
    }

    public function test_the_new_theme_does_not_grant_panel_access_to_non_admins(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        foreach (['', '/products', '/pages', '/gallery-images', '/submissions'] as $path) {
            $this->get('/admin'.$path)->assertForbidden();
        }
    }

    public function test_global_seo_opens_a_dedicated_settings_editor_and_saves(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get(SeoSettingResource::getUrl())->assertOk()->assertSee('Search &amp; SEO settings', false)->assertSee('Search console verification')->assertSee('Save changes');
        Livewire::test(ManageSeoSettings::class)->fillForm(['title_suffix' => 'Reviewed site title'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Reviewed site title', SeoSetting::sole()->title_suffix);
    }
}
