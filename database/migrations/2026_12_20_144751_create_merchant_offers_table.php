<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_offers', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->string('offer_key', 255);
            $table->integer('sort_order');
            $table->json('details');
            $table->string('slug', 190);
            $table->text('title');
            $table->text('url')->nullable();
            $table->enum('access_type', ['own', 'account', 'account-subscription', 'kyc', 'invite', 'other', 'unknown']);
            $table->enum('requirement', ['login', 'session'])->nullable();
            $table->boolean('includes_kyc')->default(false);
            $table->string('kyc_country', 100)->nullable();
            $table->unsignedInteger('duration_count')->nullable();
            $table->enum('duration_unit', ['day', 'month'])->nullable();
            $table->unsignedInteger('stock')->nullable();
            $table->boolean('available')->default(false);
            $table->boolean('is_published')->default(false);
            $table->foreignId('source_id')->constrained();
            $table->timestamp('checked_at');

            $table->unique(['merchant_id', 'offer_key']);

            $table->unsignedTinyInteger('published_key')->virtualAs('if(is_published = 1, 1, null)');
            $table->unique(['merchant_id', 'slug', 'published_key'], 'published_offer_slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_offers');
    }
};
