<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

use App\Domains\SnapshotData;

/**
 * @phpstan-type Rules array{
 *     reissue:array{paid_unless_included:bool},
 *     limits:array{issuer_can_change:bool},
 *     exchange:array{rub_usd_set_by_service:bool},
 *     subscriptions:array{free_trial:bool,zero_authorization:bool},
 *     appendix:array{fingerprint:string}
 * }
 *
 * @implements SnapshotData<Rules>
 */
final readonly class AltynRulesData implements SnapshotData
{
    public function __construct(
        public bool   $reissuePaidUnlessIncluded,
        public bool   $issuerCanChangeLimits,
        public bool   $rubUsdSetByService,
        public bool   $freeTrial,
        public bool   $zeroAuthorization,
        public string $appendixFingerprint,
    )
    {
    }

    /** @param Rules $records */
    public static function fromRecords(array $records): self
    {
        return new self(
            reissuePaidUnlessIncluded: $records['reissue']['paid_unless_included'],
            issuerCanChangeLimits: $records['limits']['issuer_can_change'],
            rubUsdSetByService: $records['exchange']['rub_usd_set_by_service'],
            freeTrial: $records['subscriptions']['free_trial'],
            zeroAuthorization: $records['subscriptions']['zero_authorization'],
            appendixFingerprint: $records['appendix']['fingerprint'],
        );
    }

    /** @return Rules */
    public function toRecords(): array
    {
        return [
            'reissue' => ['paid_unless_included' => $this->reissuePaidUnlessIncluded],
            'limits' => ['issuer_can_change' => $this->issuerCanChangeLimits],
            'exchange' => ['rub_usd_set_by_service' => $this->rubUsdSetByService],
            'subscriptions' => ['free_trial' => $this->freeTrial, 'zero_authorization' => $this->zeroAuthorization],
            'appendix' => ['fingerprint' => $this->appendixFingerprint],
        ];
    }
}
