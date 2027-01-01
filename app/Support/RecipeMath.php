<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * A column a dashboard user makes from other columns: parts in reading order, each { col: win_rate }, { num: 2 } or
 * { op: + - * / ( ) }. Read into a tree, so only known column names and numbers ever reach the query. Multiplying and
 * dividing go first. Dividing by zero, or a part without a value, gives no value.
 */
class RecipeMath
{
    private const MAX_NUMBER = 1e9;

    /** @var array<int, array> The parts in one form */
    private array $parts = [];

    /** @var array ['col', name], ['num', value] or [operator, left, right] */
    private array $tree;

    private int $at = 0;

    /**
     * @param  array<int, string>  $columns  Worked out before it
     *
     * @throws InvalidArgumentException with a message for the user
     */
    public function __construct(mixed $parts, array $columns)
    {
        if (! is_array($parts) || ! array_is_list($parts) || $parts === [] || count($parts) > config('recipes.max_math_parts')) {
            throw new InvalidArgumentException('Calculate takes 1 to '.config('recipes.max_math_parts').' columns, numbers and signs.');
        }
        foreach ($parts as $part) {
            $this->parts[] = $this->part($part, $columns);
        }

        $this->tree = $this->sum();
        if ($this->at !== count($this->parts)) {
            throw $this->unreadable();
        }
    }

    /** @return array<int, array> */
    public function parts(): array
    {
        return $this->parts;
    }

    public function sql(): string
    {
        $sql = $this->sqlOf($this->tree);

        return "if(isFinite($sql), $sql, NULL)";
    }

    /** The same on a row already read */
    public function value(array $row): ?float
    {
        $value = $this->valueOf($this->tree, $row);

        return $value !== null && is_finite($value) ? $value : null;
    }

    private function part(mixed $part, array $columns): array
    {
        $kind = is_array($part) && count($part) === 1 ? array_key_first($part) : null;
        $value = $kind === null ? null : $part[$kind];

        if ($kind === 'col') {
            if (! is_string($value) || ! in_array($value, $columns, true)) {
                throw new InvalidArgumentException('Calculate: pick from what the steps before it have.');
            }

            return ['col' => $value];
        }
        if ($kind === 'num') {
            if (! is_numeric($value) || abs((float) $value) > self::MAX_NUMBER) {
                throw new InvalidArgumentException('Calculate: a number is not valid.');
            }

            return ['num' => round((float) $value, 6)];
        }
        if ($kind === 'op' && in_array($value, ['+', '-', '*', '/', '(', ')'], true)) {
            return ['op' => $value];
        }

        throw $this->unreadable();
    }

    private function sum(): array
    {
        $left = $this->product();
        while ($sign = $this->sign('+', '-')) {
            $left = [$sign, $left, $this->product()];
        }

        return $left;
    }

    private function product(): array
    {
        $left = $this->single();
        while ($sign = $this->sign('*', '/')) {
            $left = [$sign, $left, $this->single()];
        }

        return $left;
    }

    private function single(): array
    {
        if ($this->sign('(')) {
            $inside = $this->sum();
            if (! $this->sign(')')) {
                throw $this->unreadable();
            }

            return $inside;
        }

        $part = $this->parts[$this->at] ?? ['op' => null];
        if (array_key_first($part) === 'op') {
            throw $this->unreadable();
        }
        $this->at++;

        return [array_key_first($part), reset($part)];
    }

    /** The next part when it's one of these signs, and moves past it */
    private function sign(string ...$signs): ?string
    {
        $sign = $this->parts[$this->at]['op'] ?? null;
        if (! in_array($sign, $signs, true)) {
            return null;
        }
        $this->at++;

        return $sign;
    }

    private function unreadable(): InvalidArgumentException
    {
        return new InvalidArgumentException('Calculate needs a sign between each column or number, and brackets in pairs.');
    }

    private function sqlOf(array $node): string
    {
        return match ($node[0]) {
            'col' => 'toFloat64('.Recipe::alias($node[1]).')',
            'num' => sprintf('toFloat64(%.6F)', $node[1]),
            '/' => '('.$this->sqlOf($node[1]).' / nullIf('.$this->sqlOf($node[2]).', 0))',
            default => '('.$this->sqlOf($node[1])." $node[0] ".$this->sqlOf($node[2]).')',
        };
    }

    private function valueOf(array $node, array $row): ?float
    {
        if ($node[0] === 'col') {
            $value = $row[Recipe::alias($node[1])] ?? null;

            return $value === null ? null : (float) $value;
        }
        if ($node[0] === 'num') {
            return $node[1];
        }

        $left = $this->valueOf($node[1], $row);
        $right = $this->valueOf($node[2], $row);
        if ($left === null || $right === null) {
            return null;
        }

        return match ($node[0]) {
            '+' => $left + $right,
            '-' => $left - $right,
            '*' => $left * $right,
            '/' => $right == 0 ? null : $left / $right,
        };
    }
}
