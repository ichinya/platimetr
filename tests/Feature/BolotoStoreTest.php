<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ProductPlan;
use App\Parsers\Merchants\BolotoStore;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use MoonShine\Laravel\Models\MoonshineUser;
use Tests\TestCase;
use UnexpectedValueException;

class BolotoStoreTest extends TestCase
{
    use RefreshDatabase;

    private const CHECK = '/admin/parsers/boloto.catalog/check';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Http::fake();
    }

    public function test_the_store_shows_the_screenshot_prices_and_availability(): void
    {
        $catalog = $this->get('/tools')->assertOk()->viewData('merchants')['boloto'];
        $this->get('/find')->assertOk()->assertViewHas('merchants', static fn (array $merchants): bool => ! isset($merchants['boloto']));
        $items = collect($catalog['items']);
        $this->assertSame('20.12.2026', $catalog['date']);
        $this->assertCount(31, $items);
        $this->assertCount(9, $items->pluck('category')->unique());
        $this->assertCount(31, $items->where('stock', '>', 0));
        $this->assertSame(199000, $items->firstWhere('title', 'Gemini Pro')['priceKop']);
        $this->assertSame(61, $items->firstWhere('title', 'ChatGPT Plus FW')['stock']);
        $this->assertSame(711, $items->firstWhere('title', 'ChatGPT Business Invite')['stock']);
        $this->assertNull($items->firstWhere('title', 'Claude Max 5x'));
        $snapshot = collect((new BolotoStore)->catalog()['items']);
        $this->assertCount(41, $snapshot);
        $this->assertNull($snapshot->firstWhere('title', 'Claude Max 5x')['priceKop']);
        $this->assertSame(0, $snapshot->firstWhere('title', 'Claude Max 5x')['stock']);
        Http::assertNothingSent();
    }

    public function test_the_picker_only_receives_exact_matches_to_published_monthly_plans(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $catalog = $this->get('/find/chatgpt/pro')->assertOk()->viewData('merchants')['boloto'];
        $this->assertCount(5, $catalog['items']);
        $this->assertSame(['ChatGPT'], array_unique(array_column($catalog['items'], 'category')));
        $this->assertSame('ChatGPT Plus', collect($catalog['items'])->firstWhere('plan', 'Plus')['title']);
        ProductPlan::whereName('Plus')->update(['is_published' => false]);
        $this->get('/find/chatgpt/pro')->assertDontSee('ChatGPT Plus')->assertDontSee('Suno Pro');
        $this->get('/find/suno/pro')->assertSee('Suno Pro')->assertDontSee('ChatGPT Pro 200/X20');
        $this->get('/find/claude/max')->assertDontSee('Готовый аккаунт');
    }

    public function test_both_keyboard_shapes_keep_only_product_labels_and_ignore_navigation(): void
    {
        $buttons = [
            'Suno' => ['reply_markup' => ['inline_keyboard' => [
                [['text' => '🎶 Suno Pro • 1 250,50 ₽ • 9 шт.', 'callback_data' => 'private']],
                [['text' => '↩ Назад']],
            ]]],
            'Claude' => ['rows' => [['buttons' => [
                ['text' => '✳️ Claude Pro · нет в наличии', 'data' => 'private'],
            ]]]],
        ];
        $records = array_values((new BolotoStore)->parse(json_encode($buttons, JSON_THROW_ON_ERROR)));
        $this->assertSame([
            ['category' => 'Suno', 'title' => 'Suno Pro', 'priceKop' => 125050, 'stock' => 9],
            ['category' => 'Claude', 'title' => 'Claude Pro', 'priceKop' => null, 'stock' => 0],
        ], $records);
    }

    public function test_only_complete_admin_snapshots_can_replace_the_store_and_no_remote_call_is_made(): void
    {
        $this->post(self::CHECK)->assertRedirectToRoute('moonshine.login');
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->get('/admin/page/parsers')->assertOk()->assertSeeText('Обновить витрину «Болота»');
        $parser = new BolotoStore;
        $this->artisan('parsers:check', ['key' => BolotoStore::KEY])->assertSuccessful();
        $this->assertDatabaseHas('parser_runs', ['parser_key' => BolotoStore::KEY, 'origin' => 'cli', 'record_count' => 41]);
        $this->assertSame('20.12.2026', $parser->catalog()['date']);
        $buttons = str_replace('1990 ₽', '2090 ₽', $parser->editableSnapshot());
        $this->post(self::CHECK, ['buttons' => $buttons])->assertRedirect();
        $this->post(self::CHECK, ['buttons' => $buttons])->assertRedirect();
        $this->post(self::CHECK, ['buttons' => '{"Suno":["Suno Pro • 123 ₽ • 7 шт"]}'])->assertRedirect();
        $this->post(self::CHECK)->assertRedirect();
        $this->assertSame(['baseline', 'unchanged', 'failed', 'failed'], DB::table('parser_runs')
            ->where('origin', 'admin')->orderBy('id')->pluck('status')->all());
        $this->assertSame(209000, collect($this->get('/tools')->viewData('merchants')['boloto']['items'])->firstWhere('title', 'Gemini Pro')['priceKop']);
        $this->assertDatabaseCount('product_plans', 0);
        $this->assertDatabaseMissing('parser_runs', ['source_url' => $parser->sourceUrl()]);
        Http::assertNothingSent();
    }

    public function test_checkout_and_malformed_buttons_are_never_imported(): void
    {
        foreach ([
            ['Купить'], ['Оплатить'], ['Назад'], ['Suno Pro • 100 $ • 1 шт'],
            ['Suno Pro • 1,999 ₽ • 2 шт'], ['Suno Pro • 0 ₽ • 1 шт'],
            ['Suno Pro • 100 ₽ • 1 шт', 'Suno Pro • нет в наличии'],
        ] as $buttons) {
            try {
                (new BolotoStore)->parse(json_encode(['Suno' => $buttons], JSON_THROW_ON_ERROR));
                $this->fail('Некорректная кнопка принята.');
            } catch (UnexpectedValueException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
    }
}
