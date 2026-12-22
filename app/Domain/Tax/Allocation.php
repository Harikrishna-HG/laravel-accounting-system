<?php

namespace App\Domain\Tax;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final class Allocation
{
    /**
     * Split an amount across weights in proportion, to paisa, so the parts add up
     * to exactly the amount. Each part is first rounded down; the paisa left over
     * go one at a time to the parts that lost the most in rounding (ties go to the
     * earlier part), the "largest remainder" method.
     *
     * @param  list<BigDecimal>  $weights
     * @return list<BigDecimal>
     */
    public static function largestRemainder(BigDecimal $amount, array $weights): array
    {
        $amount = $amount->toScale(2, RoundingMode::Unnecessary);

        if ($amount->isNegative()) {
            throw new InvalidArgumentException('Cannot allocate a negative amount.');
        }

        foreach ($weights as $weight) {
            if ($weight->isNegative()) {
                throw new InvalidArgumentException('Allocation weights cannot be negative.');
            }
        }

        if ($weights === []) {
            if (! $amount->isZero()) {
                throw new InvalidArgumentException('Cannot allocate an amount across no parts.');
            }

            return [];
        }

        $total = BigDecimal::sum(...$weights);

        if ($total->isZero()) {
            if (! $amount->isZero()) {
                throw new InvalidArgumentException('Cannot allocate an amount across parts that are all zero.');
            }

            return array_fill(0, count($weights), BigDecimal::zero()->toScale(2));
        }

        $parts = [];
        $remainders = [];

        foreach ($weights as $index => $weight) {
            $exact = $amount->multipliedBy($weight)->dividedBy($total, 10, RoundingMode::Down);
            $parts[$index] = $exact->toScale(2, RoundingMode::Down);
            $remainders[$index] = $exact->minus($parts[$index]);
        }

        $leftoverPaisa = (int) (string) $amount->minus(BigDecimal::sum(...$parts))
            ->multipliedBy(100)
            ->toScale(0, RoundingMode::Unnecessary);

        // Stable sort: largest remainder first, earlier index wins a tie.
        $order = array_keys($remainders);
        usort($order, fn (int $a, int $b) => $remainders[$b]->compareTo($remainders[$a]) ?: $a <=> $b);

        foreach (array_slice($order, 0, $leftoverPaisa) as $index) {
            $parts[$index] = $parts[$index]->plus('0.01');
        }

        return $parts;
    }
}
