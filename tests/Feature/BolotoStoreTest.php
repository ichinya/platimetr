<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ProductPlan;
use App\Parsers\Merchants\BolotoStore;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;
use UnexpectedValueException;

#[RefreshDatabase]
class BolotoStoreTest extends TestCase
{
    private const CHECK = '/admin/parsers/boloto.catalog/check';

    protected function setUpLaravel(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Http::fake();
    }

    #[Test]
    public function test_the_store_shows_the_screenshot_prices_and_availability(): void
    {
        $catalog = $this->page('/tools')->assertOk()->merchants()['boloto'];
        $this->page('/find')->assertOk()->assertViewHas('merchants', static fn (array $merchants): bool => ! isset($merchants['boloto']));
        $items = collect($catalog['items']);
        Assert::same($catalog['date'], '21.12.2026');
        Assert::count($items, 30);
        Assert::count($items->pluck('category')->unique(), 8);
        Assert::count($items->where('stock', '>', 0), 30);
        Assert::null($items->firstWhere('category', 'Gemini'));
        Assert::same($items->firstOrFail('title', 'ChatGPT Plus FW')['stock'], 61);
        Assert::same($items->firstOrFail('title', 'ChatGPT Business Invite')['stock'], 711);
        Assert::null($items->firstWhere('title', 'Claude Max 5x'));
        $snapshot = collect((new BolotoStore)->catalog()['items']);
        Assert::count($snapshot, 41);
        Assert::same($snapshot->firstOrFail('title', 'Gemini Pro')['priceKop'], 199_000);
        Assert::same($snapshot->firstOrFail('title', 'Gemini Pro 3 мес')['priceKop'], 39_900);
        Assert::same($snapshot->where('category', 'Gemini')->sum('stock'), 0);
        Assert::null($snapshot->firstOrFail('title', 'Claude Max 5x')['priceKop']);
        Assert::same($snapshot->firstOrFail('title', 'Claude Max 5x')['stock'], 0);
        Http::assertNothingSent();
    }

    #[Test]
    public function test_the_picker_only_receives_exact_matches_to_published_monthly_plans(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $catalog = $this->page('/find/chatgpt/pro')->assertOk()->merchants()['boloto'];
        Assert::count($catalog['items'], 5);
        Assert::same(array_unique(array_column($catalog['items'], 'category')), ['ChatGPT']);
        Assert::same(collect($catalog['items'])->firstOrFail('plan', 'Plus')['title'], 'ChatGPT Plus');
        ProductPlan::query()->where('name', 'Plus')->update(['is_published' => false]);
        $this->page('/find/chatgpt/pro')->assertDontSee('ChatGPT Plus')->assertDontSee('Suno Pro');
        $this->page('/find/suno/pro')->assertSee('Suno Pro')->assertDontSee('ChatGPT Pro 200/X20');
        $this->page('/find/claude/max')->assertDontSee('Готовый аккаунт');
    }

    #[Test]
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
        $records = array_values((new BolotoStore)->parse(json_encode($buttons, JSON_THROW_ON_ERROR))->records);
        Assert::same($records, [
            ['category' => 'Suno', 'title' => 'Suno Pro', 'priceKop' => 125_050, 'stock' => 9],
            ['category' => 'Claude', 'title' => 'Claude Pro', 'priceKop' => null, 'stock' => 0],
        ]);
    }

    #[Test]
    public function test_only_changing_the_verification_date_updates_the_store_without_touching_prices(): void
    {
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $parser = new BolotoStore;
        $buttons = $parser->editableSnapshot();
        $this->post(self::CHECK, ['buttons' => $buttons])->assertRedirect();
        $buttons = $parser->editableSnapshot();
        Assert::same($parser->catalog()['date'], '21.12.2026');
        $this->post(self::CHECK, ['buttons' => str_replace('2026-12-21', '2026-12-23', $buttons)])->assertRedirect();
        Assert::same($parser->catalog()['date'], '23.12.2026');
        Assert::same($this->page('/tools')->merchants()['boloto']['date'], '23.12.2026');
        Assert::same($parser->editableSnapshot(), str_replace('2026-12-21', '2026-12-23', $buttons));
    }

    #[Test]
    public function test_only_complete_admin_snapshots_can_replace_the_store_and_no_remote_call_is_made(): void
    {
        $this->post(self::CHECK)->assertRedirect(route('moonshine.login'));
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->page('/admin/page/parsers')->assertOk()->assertSeeText('Обновить витрину «Болота»');
        $parser = new BolotoStore;
        $this->artisan('parsers:check', ['key' => BolotoStore::KEY])->assertSuccessful();
        $this->assertDatabaseHas('parser_runs', ['parser_key' => BolotoStore::KEY, 'origin' => 'cli', 'record_count' => 41]);
        Assert::same($parser->catalog()['date'], '21.12.2026');
        $buttons = str_replace('1990 ₽ • нет в наличии', '2090 ₽ • 1 шт', $parser->editableSnapshot());
        $this->post(self::CHECK, ['buttons' => $buttons])->assertRedirect();
        $this->post(self::CHECK, ['buttons' => $buttons])->assertRedirect();
        $this->post(self::CHECK, ['buttons' => '{"Suno":["Suno Pro • 123 ₽ • 7 шт"]}'])->assertRedirect();
        $this->post(self::CHECK)->assertRedirect();
        Assert::same(DB::table('parser_runs')
            ->where('origin', 'admin')->orderBy('id')->pluck('status')->all(), ['baseline', 'unchanged', 'failed', 'failed']);
        Assert::same(collect($this->page('/tools')->merchants()['boloto']['items'])->firstOrFail('title', 'Gemini Pro')['priceKop'], 209_000);
        $this->assertDatabaseCount('product_plans', 0);
        $this->assertDatabaseMissing('parser_runs', ['source_url' => $parser->sourceUrl()]);
        Http::assertNothingSent();
    }

    #[Test]
    public function test_checkout_and_malformed_buttons_are_never_imported(): void
    {
        foreach ([
            ['Купить'], ['Оплатить'], ['Назад'], ['Suno Pro • 100 $ • 1 шт'],
            ['Suno Pro • 1,999 ₽ • 2 шт'], ['Suno Pro • 0 ₽ • 1 шт'],
            ['Suno Pro • 100 ₽ • 1 шт', 'Suno Pro • нет в наличии'],
        ] as $buttons) {
            try {
                (new BolotoStore)->parse(json_encode(['Suno' => $buttons], JSON_THROW_ON_ERROR));
                Assert::fail('Некорректная кнопка принята.');
            } catch (UnexpectedValueException $error) {
                Assert::notBlank($error->getMessage());
            }
        }
    }
}
