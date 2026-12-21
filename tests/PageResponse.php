<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Arr;
use Illuminate\Testing\Constraints\SeeInHtml;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Testo\Assert;

/** @extends TestResponse<Response> */
final class PageResponse extends TestResponse
{
    public function assertSeeText(mixed $value, mixed $escape = true): static
    {
        return $this->checkText(Arr::wrap($value), $escape);
    }

    public function assertDontSeeText(mixed $value, mixed $escape = true): static
    {
        return $this->checkText(Arr::wrap($value), $escape, negate: true);
    }

    /** @param list<string> $values */
    public function assertSeeTextInOrder(array $values, mixed $escape = true): static
    {
        return $this->checkText($values, $escape, ordered: true);
    }

    /** @param list<string> $values */
    private function checkText(array $values, bool $escape, bool $ordered = false, bool $negate = false): static
    {
        $constraint = new SeeInHtml($this->getContent(), $ordered, $negate);
        $expectation = match (true) {
            $ordered => 'Ожидался текст в указанном порядке',
            $negate => 'На странице найден лишний текст',
            default => 'На странице отсутствует текст',
        };
        Assert::true($constraint->matches($escape ? array_map(e(...), $values) : $values), $expectation.' «'.implode('», «', $values).'»');

        return $this;
    }
}
