<?php

namespace App\Domain\Assessment\Calculators;

use App\Domain\Assessment\Contracts\IndicatorCalculator;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Employee\Models\Employee;
use InvalidArgumentException;

class IndicatorCalculatorRegistry
{
    /** @var array<string, IndicatorCalculator> */
    private array $calculators = [];

    /**
     * @param  iterable<IndicatorCalculator>  $calculators
     */
    public function __construct(iterable $calculators)
    {
        foreach ($calculators as $calculator) {
            $this->register($calculator);
        }
    }

    public function register(IndicatorCalculator $calculator): void
    {
        $this->calculators[$calculator->key()] = $calculator;
    }

    public function has(string $key): bool
    {
        return isset($this->calculators[$key]);
    }

    public function get(string $key): IndicatorCalculator
    {
        if (! isset($this->calculators[$key])) {
            throw new InvalidArgumentException("Kalkulator indikator dengan key \"{$key}\" tidak terdaftar.");
        }

        return $this->calculators[$key];
    }

    /**
     * @return array<string, IndicatorCalculator>
     */
    public function all(): array
    {
        return $this->calculators;
    }

    /**
     * @return list<array{key: string, label: string, default_criterion_type: string, unit: string}>
     */
    public function options(): array
    {
        $options = [];

        foreach ($this->calculators as $calculator) {
            $options[] = [
                'key' => $calculator->key(),
                'label' => $calculator->label(),
                'default_criterion_type' => $calculator->defaultCriterionType()->value,
                'unit' => $calculator->unitLabel(),
            ];
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->calculators);
    }

    public function calculate(string $key, Employee $employee, AssessmentPeriod $period): string
    {
        return $this->get($key)->calculate($employee, $period);
    }
}
