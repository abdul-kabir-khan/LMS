<?php

declare(strict_types=1);

namespace App\Modules\Academics\Services;

final class GradeScale
{
    public const DEFAULTS = ['A' => 80, 'B' => 70, 'C' => 60, 'D' => 50];

    /**
     * @param  list<array{title:string,score:?int,max:int,weight:int}>  $parts
     * @param  array<string,int>  $limits
     * @return array{basis_points:int,grade:string,passed:bool}
     */
    public static function calculate(array $parts, array $limits): array
    {
        if (array_sum(array_column($parts, 'weight')) !== 100) {
            throw new \InvalidArgumentException('Incomplete assessment plan.');
        }
        $sum = 0.0;
        foreach ($parts as $part) {
            $sum += ($part['score'] ?? 0) * $part['weight'] / $part['max'];
        }
        $points = (int) round($sum * 100);
        foreach (array_keys(self::DEFAULTS) as $label) {
            if ($points >= $limits[$label] * 100) {
                return ['basis_points' => $points, 'grade' => $label, 'passed' => true];
            }
        }

        return ['basis_points' => $points, 'grade' => 'F', 'passed' => false];
    }
}
