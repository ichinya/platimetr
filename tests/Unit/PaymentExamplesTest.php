<?php

declare(strict_types=1);

namespace Tests\Unit;

use Symfony\Component\Process\Process;
use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Test;
use UnexpectedValueException;

final class PaymentExamplesTest
{
    private const string SCRIPT = __DIR__.'/payment-examples.mjs';

    /** @return iterable<string, array{string}> */
    public static function scenarios(): iterable
    {
        $list = new Process(['node', self::SCRIPT, '--list']);
        $names = json_decode($list->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($names) || $names === [] || ! array_is_list($names)) {
            throw new UnexpectedValueException('Не найдены сценарии расчёта платежей.');
        }

        foreach ($names as $name) {
            if (! is_string($name)) {
                throw new UnexpectedValueException('Expected a payment scenario name.');
            }
            yield $name => [$name];
        }
    }

    #[Test]
    #[DataProvider('scenarios')]
    public function test_payment_calculation(string $name): void
    {
        $process = new Process(['node', self::SCRIPT, $name]);
        $exitCode = $process->run();
        Assert::same($exitCode, 0, $process->getErrorOutput());
    }
}
