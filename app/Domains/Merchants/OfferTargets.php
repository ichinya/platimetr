<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Domains\Services\Kimi;

/** @phpstan-import-type Offer from MerchantContract */
final class OfferTargets
{
    /**
     * @param  array{title:string,access:string,service:string,plan:?string,baseTitle?:string,...}  $item
     * @param  array<string,string>  $kimiAliases
     * @return array<string, ?string>
     */
    public static function resolve(array $item, array $kimiAliases): array
    {
        $service = $item['service'];
        $title = $item['title'];
        if ($item['access'] === OfferType::AccountWithSubscription->value) {
            if ($service === 'kimi') {
                return ['kimi' => Kimi::forAccountOffer($title, $kimiAliases)];
            }
            if ($service === 'cursor' && preg_match('/^Cursor (Super|Ultra) \+ Grok \1\b/iu', $title, $match)) {
                return ['cursor' => $match[1], 'grok' => $match[1]];
            }
            if ($service === 'claude' && preg_match('/\bMax (5|20)[x×](?:\s|$)/iu', $title, $match)) {
                return ['claude' => $match[1] === '5' ? 'Max' : 'Ultra'];
            }
        }
        if ($item['access'] === OfferType::Unknown->value) {
            if ($service === 'kimi') {
                return ['kimi' => $item['plan'] ?? Kimi::forOffer($item['baseTitle'] ?? $title, $kimiAliases)];
            }
            if ($service === 'perplexity' && $title === 'Perplexity Pro Trial') {
                return ['perplexity' => 'Pro'];
            }
            if ($service === 'chatgpt' && in_array($title, ['ChatGPT Plus FW', 'ChatGPT Plus 1DW'], true)) {
                return ['chatgpt' => 'Plus'];
            }
        }

        return [$service => $item['plan']];
    }
}
