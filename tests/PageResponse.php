<?php

declare(strict_types=1);

namespace Tests;

use App\Models\ProductPlan;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Testing\Constraints\SeeInHtml;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Testo\Assert;

/**
 * @extends TestResponse<Response>
 *
 * @phpstan-import-type LinkedOffer from \App\Domains\Merchants\MerchantOfferLinks
 *
 * @phpstan-type PageOffer array{path:string,title:string,slug:string,stock?:int,access:string,quote:array<string,int|bool|null>,...}
 * @phpstan-type PageMerchants array<string,array{items:list<PageOffer>,renewals?:array<int,list<PageOffer>>,date:?string,...}>
 * @phpstan-type RelatedOffers array<int,list<array{title:string,merchant:string,format:string,path:string,sbp:int,estimated:bool}>>
 */
final class PageResponse extends TestResponse
{
    public function assertSeeText(mixed $value, mixed $escape = true): static
    {
        return $this->checkText(
            new SeeInHtml($this->html()), array_values(Arr::wrap($value)),
            'На странице отсутствует текст', $escape ? e(...) : null,
        );
    }

    public function assertDontSeeText(mixed $value, mixed $escape = true): static
    {
        return $this->checkText(
            new SeeInHtml($this->html(), negate: true), array_values(Arr::wrap($value)),
            'На странице найден лишний текст', $escape ? e(...) : null,
        );
    }

    /** @param list<string> $values */
    public function assertSeeTextInOrder(array $values, mixed $escape = true): static
    {
        return $this->checkText(
            new SeeInHtml($this->html(), ordered: true), $values,
            'Ожидался текст в указанном порядке', $escape ? e(...) : null,
        );
    }

    /**
     * @param  list<string>  $values
     * @param  (Closure(string):string)|null  $escape
     */
    private function checkText(SeeInHtml $constraint, array $values, string $expectation, ?Closure $escape): static
    {
        Assert::true($constraint->matches($escape ? array_map($escape, $values) : $values), $expectation.' «'.implode('», «', $values).'»');

        return $this;
    }

    public function html(): string
    {
        $content = $this->getContent();
        if ($content === false) {
            throw new \LogicException('Expected an HTML response.');
        }

        return $content;
    }

    /** @return PageMerchants */
    public function merchants(): array
    {
        /** @var PageMerchants */
        return $this->viewData('merchants');
    }

    /** @return Collection<int, array{slug:string,path:string,aliases:string,plans:Collection<int,array<string,mixed>>}> */
    public function products(): Collection
    {
        /** @var Collection<int, array{slug:string,path:string,aliases:string,plans:Collection<int,array<string,mixed>>}> */
        return $this->viewData('products');
    }

    /** @return RelatedOffers */
    public function related(): array
    {
        /** @var RelatedOffers */
        return $this->viewData('related');
    }

    public function selectedPlan(): int
    {
        /** @var int */
        return $this->viewData('selectedPlan');
    }

    /** @return list<array<string,mixed>> */
    public function cardPlans(): array
    {
        /** @var list<array<string,mixed>> */
        return $this->viewData('cardPlans');
    }

    /** @return Collection<int,PageOffer> */
    public function terms(): Collection
    {
        /** @var Collection<int,PageOffer> */
        return $this->viewData('terms');
    }

    /** @return LinkedOffer */
    public function item(): array
    {
        /** @var LinkedOffer */
        return $this->viewData('item');
    }

    /** @return array{terms:array<string,array<string,mixed>>,checked_on:string} */
    public function altynCard(): array
    {
        /** @var array{terms:array<string,array<string,mixed>>,checked_on:string} */
        return $this->viewData('altynCard');
    }

    /** @return array{kopecks:int,effective_on:string,cbr_units:int,url:string} */
    public function altynRate(): array
    {
        /** @var array{kopecks:int,effective_on:string,cbr_units:int,url:string} */
        return $this->viewData('altynRate');
    }

    /** @return array<string,array<string,int|string>> */
    public function exchangeRates(): array
    {
        /** @var array<string,array<string,int|string>> */
        return $this->viewData('exchangeRates');
    }

    public function featuredPlan(): ProductPlan
    {
        /** @var ProductPlan */
        return $this->viewData('featuredPlan');
    }
}
