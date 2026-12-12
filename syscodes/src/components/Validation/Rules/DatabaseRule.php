<?php

/**
 * Lenevor Framework
 *
 * LICENSE
 *
 * This source file is subject to the new BSD license that is bundled
 * with this package in the file license.md.
 * It is also available through the world-wide-web at this URL:
 * https://lenevor.com/license
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@Lenevor.com so we can send you a copy immediately.
 *
 * @package     Lenevor
 * @subpackage  Base
 * @link        https://lenevor.com
 * @copyright   Copyright (c) 2019 - 2026 Alexander Campo <jalexcam@gmail.com>
 * @license     https://opensource.org/licenses/BSD-3-Clause New BSD license or see https://lenevor.com/license or see /license.md
 */

namespace Syscodes\Components\Validation\Rules;

use Closure;
use Syscodes\Components\Contracts\Support\Arrayable;
use Syscodes\Components\Database\Erostrine\Model;
use Syscodes\Components\Support\Str;
use Syscodes\Components\Support\Collection;

use function Syscodes\Components\Support\enum_value;

/**
 * Get the database rule.
 */
trait DatabaseRule
{
    /**
     * The column to check on.
     *
     * @var string
     */
    protected $column;

    /**
     * The table to run the query against.
     *
     * @var string
     */
    protected $table;

    /**
     * The array of custom query callbacks.
     *
     * @var array
     */
    protected $using = [];

    /**
     * The extra where clauses for the query.
     *
     * @var array
     */
    protected $wheres = [];

    /**
     * Constructor. Create a new rule instance.
     *
     * @param  string  $table
     * @param  string  $column
     * @return void
     */
    public function __construct($table, $column = 'NULL')
    {
        $this->column = $column;

        $this->table = $this->resolveTableName($table);
    }

    /**
     * Resolves the name of the table from the given string.
     *
     * @param  string  $table
     * @return string
     */
    public function resolveTableName($table)
    {
        if ( ! Str::contains($table, '\\') || ! class_exists($table)) {
            return $table;
        }

        if (is_subclass_of($table, Model::class)) {
            $model = new $table;

            if (Str::contains($model->getTable(), '.')) {
                return $table;
            }

            return implode('.', array_map(function (string $part) {
                return trim($part, '.');
            }, array_filter([$model->getConnectionName(), $model->getTable()])));
        }

        return $table;
    }

    /**
     * Set a "where" constraint on the query.
     *
     * @param  \Closure|string  $column
     * @param  array|string|int|null  $value
     * @return $this
     */
    public function where($column, $value = null): static
    {
        if ($value instanceof Arrayable || is_array($value)) {
            return $this->whereIn($column, $value);
        }

        if ($column instanceof Closure) {
            return $this->using($column);
        }

        if (is_null($value)) {
            return $this->whereNull($column);
        }

        $value = enum_value($value);

        if ($value === false) {
            $value = 0;
        }

        $this->wheres[] = ['column' => $column, 'operator' => '=', 'value' => (string) $value];

        return $this;
    }

    /**
     * Set a "where not" constraint on the query.
     *
     * @param  string  $column
     * @param  array|string  $value
     * @return $this
     */
    public function whereNot($column, $value): static
    {
        if ($value instanceof Arrayable || is_array($value)) {
            return $this->whereNotIn($column, $value);
        }

        $value = enum_value($value);

        if ($value === false) {
            $value = 0;
        }

        $this->wheres[] = ['column' => $column, 'operator' => '!=', 'value' => (string) $value];

        return $this;
    }

    /**
     * Set a "where null" constraint on the query.
     *
     * @param  string  $column
     * @return $this
     */
    public function whereNull($column): static
    {
        $this->wheres[] = ['column' => $column, 'operator' => 'NULL', 'value' => null];

        return $this;
    }

    /**
     * Set a "where not null" constraint on the query.
     *
     * @param  string  $column
     * @return $this
     */
    public function whereNotNull($column): static
    {
        $this->wheres[] = ['column' => $column, 'operator' => 'NOT_NULL', 'value' => null];

        return $this;
    }

    /**
     * Set a "where in" constraint on the query.
     *
     * @param  string  $column
     * @param  array  $values
     * @return $this
     */
    public function whereIn($column, array $values): static
    {
        return $this->where(function ($query) use ($column, $values) {
            $query->whereIn($column, $values);
        });
    }

    /**
     * Set a "where not in" constraint on the query.
     *
     * @param  string  $column
     * @param  array  $values
     * @return $this
     */
    public function whereNotIn($column, array $values): static
    {
        return $this->where(function ($query) use ($column, $values) {
            $query->whereNotIn($column, $values);
        });
    }

    /**
     * Register a custom query callback.
     *
     * @param  \Closure  $callback
     * @return $this
     */
    public function using(Closure $callback): static
    {
        $this->using[] = $callback;

        return $this;
    }

    /**
     * Get the custom query callbacks for the rule.
     *
     * @return array
     */
    public function queryCallbacks(): array
    {
        return $this->using;
    }

    /**
     * Format a "where" clause value as the presence verifier reads it.
     *
     * @param  string  $operator
     * @param  string|null  $value
     * @return string
     */
    protected function formatWhereValue($operator, $value)
    {
        return match ($operator) {
            '=' => $value,
            '!=' => '!'.$value,
            default => $operator,
        };
    }

    /**
     * Format the where clauses.
     *
     * @return string
     */
    protected function formatWheres(): string
    {
        return (new Collection($this->wheres))
            ->map(fn ($where): string => $where['column'].','.'"'.str_replace('"', '""', $this->formatWhereValue($where['operator'], $where['value'])).'"')
            ->implode(',');
    }
}