<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Seo\PageContent;
use App\Domains\Seo\PublicPages;
use App\Models\Faq;
use App\Models\Product;
use App\Models\ProductPlan;
use Database\Seeders\CardSeeder;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Database\Seeders\FaqSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as Template;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
final class SeoPageTest extends TestCase
{
    #[Test]
    public function pending_migration_preserves_public_pages_and_home_questions(): void
    {
        $this->withoutVite();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        DB::statement('CREATE TEMPORARY TABLE faqs (
            id BIGINT PRIMARY KEY AUTO_INCREMENT, question VARCHAR(255), answer TEXT,
            sort_order INT, is_published BOOLEAN, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
        )');
        Schema::partialMock()->shouldReceive('hasTable')->with('seo_pages')->andReturn(false);
        try {
            $this->seed(FaqSeeder::class);
            $this->seed(FaqSeeder::class);
            $this->assertDatabaseCount('faqs', 4);
            $this->page('/admin/resource/faq-resource/faq-index-page?sort=page_path')->assertOk()->assertSee('Вы продаёте подписки?');
            $this->page('/admin/resource/faq-resource/faq-detail-page/1')->assertOk()->assertSee('Вы продаёте подписки?');
            $this->page('/admin/resource/faq-resource/faq-form-page')->assertOk()->assertDontSee('name="page_path"', false);

            DB::connection()->beforeExecuting(static function (string $sql): void {
                if (str_contains($sql, 'from `seo_pages`')) {
                    DB::table('pending_seo_pages')->get();
                }
            });
            $this->page('/')->assertOk()->assertSee('Вы продаёте подписки?');
            $this->page('/services')->assertOk()->assertSee('Обзоры зарубежных сервисов')->assertDontSee('Вы продаёте подписки?');
        } finally {
            DB::statement('DROP TEMPORARY TABLE faqs');
        }
    }

    #[Test]
    public function related_links_use_published_labels_and_only_load_relevant_catalogs(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $this->seed(CardSeeder::class);
        $pages = app(PublicPages::class);
        $all = $pages->all();
        foreach (array_chunk(array_keys($all), 5) as $paths) {
            Assert::same($pages->all($paths), array_intersect_key($all, array_flip($paths)));
        }
        DB::table('seo_pages')->insert(['path' => '/', 'blocks' => '[]', 'related' => '["/tools","/services/suno","/","/invalid"]']);
        DB::enableQueryLog();

        $content = PageContent::load(['/'])['/'];

        Assert::same($content->related, ['/tools' => 'Калькуляторы', '/services/suno' => 'Обзор Suno']);
        Assert::same(count(DB::getQueryLog()), 3);
        DB::disableQueryLog();
    }

    #[Test]
    public function editor_overrides_one_page_and_restores_the_automatic_values_when_cleared(): void
    {
        $this->withoutVite();
        $product = Product::factory()->create(['slug' => 'suno', 'name' => 'Suno']);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->page('/admin/page/seo-pages?path=/services/suno')->assertOk()->assertSee('Обзор Suno');
        $this->page('/admin/resource/faq-resource/faq-index-page')->assertOk();
        $this->page('/admin/resource/faq-resource/faq-form-page')->assertOk()->assertSee('Обзор Suno');
        $this->post('/admin/seo-pages', [
            'path' => '/services/suno', 'title' => 'Моя музыка', 'heading' => 'Всё о Suno',
            'description' => 'Как записать трек',
            'blocks' => [['heading' => 'С чего начать', 'text' => '<b>Черновик</b>']],
            'related' => ['/find/suno'],
        ])->assertRedirect();

        $question = Faq::factory()->create(['is_published' => false]);
        $this->putJson('/admin/resource/faq-resource/crud/'.$question->id, [
            'page_path' => '/services/suno', 'question' => 'Вопрос о музыке',
            'answer' => 'Ответ о музыке', 'sort_order' => 10, 'is_published' => 1,
        ])->assertOk();
        Faq::factory()->create(['page_path' => '/services/suno', 'question' => 'Скрытый вопрос', 'is_published' => false]);
        $this->page('/services/suno')->assertOk()->assertSee('<title>Моя музыка — ', false)
            ->assertSee('property="og:description" content="Как записать трек"', false)
            ->assertSee('<h1>Всё о Suno</h1>', false)->assertSee('С чего начать')->assertSee('<b>Черновик</b>')
            ->assertDontSee('<b>Черновик</b>', false)->assertSee('Смотрите также')->assertSee('Вопрос о музыке')
            ->assertDontSee('Скрытый вопрос');
        $this->page('/')->assertDontSee('Вопрос о музыке')->assertDontSee('С чего начать');
        $this->post('/admin/seo-pages', ['path' => '/services/suno', 'blocks' => [['heading' => '', 'text' => '']]])->assertRedirect();
        $this->assertDatabaseCount('seo_pages', 0);
        $this->page('/services/suno')->assertSee('<h1>Suno</h1>', false)->assertDontSee('С чего начать')->assertSee('Вопрос о музыке');

        $this->post('/admin/seo-pages', ['path' => '/', 'related' => ['/services/suno']])->assertRedirect();
        $this->page('/')->assertSee('Обзор Suno');
        $product->update(['is_published' => false]);
        $this->page('/')->assertDontSee('Обзор Suno');
    }

    #[Test]
    public function seo_edits_require_an_admin_and_valid_published_destinations(): void
    {
        $this->post('/admin/seo-pages', ['path' => '/', 'title' => 'Spam'])->assertRedirect(route('moonshine.login'));
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        foreach ([
            ['path' => '/admin', 'title' => 'Spam'],
            ['path' => '/', 'related' => ['/']],
            ['path' => '/', 'related' => ['https://example.org']],
            ['path' => '/', 'blocks' => [['text' => 'Нет заголовка']]],
        ] as $values) {
            $this->post('/admin/seo-pages', $values)->assertRedirect();
        }
        $this->assertDatabaseCount('seo_pages', 0);
    }

    #[Test]
    public function plan_metadata_without_a_selection_preserves_the_current_page(): void
    {
        $this->withoutVite();
        DB::table('seo_pages')->insert([
            'path' => '/find', 'title' => 'Подобрать подписку', 'blocks' => '[]', 'related' => '[]',
        ]);
        View::creator('find', static function (Template $view): void {
            $view->with('selectedPlan', null)->with('planPages', [
                7 => ['path' => '/find/suno/pro', 'title' => 'Suno Pro', 'description' => 'Тариф', 'heading' => 'Suno'],
            ]);
        });

        $this->page('/find')->assertOk()->assertSee('<title>Подобрать подписку — ', false)->assertSee('Suno Pro');
    }

    #[Test]
    public function individual_plan_overrides_use_the_canonical_path_and_keep_sibling_metadata(): void
    {
        $this->withoutVite();
        $product = Product::factory()->create(['slug' => 'sample']);
        ProductPlan::factory()->for($product)->create(['name' => 'Plus']);
        ProductPlan::factory()->for($product)->create(['name' => 'Gold']);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post('/admin/seo-pages', [
            'path' => '/find/sample/plus', 'heading' => 'Особый тариф', 'title' => 'Оплатить Plus',
        ])->assertRedirect();
        $this->page('/find/sample/plus')->assertOk()->assertSee('<h1>Особый тариф</h1>', false);
        $this->page('/find/sample/gold')->assertOk()->assertDontSee('<h1>Особый тариф</h1>', false)
            ->assertSee('Оплатить Plus');
    }
}
