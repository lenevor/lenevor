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

namespace Syscodes\Components\Database\Erostrine;

use ArrayAccess;
use Exception;
use JsonSerializable;
use LogicException;
use ReflectionClass;
use Stringable;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Syscodes\Components\Contracts\Routing\UrlRoutable;
use Syscodes\Components\Contracts\Support\Arrayable;
use Syscodes\Components\Contracts\Support\CanBeEscapedWhenLoadToString;
use Syscodes\Components\Contracts\Support\Jsonable;
use Syscodes\Components\Database\ConnectionResolverInterface;
use Syscodes\Components\Database\Erostrine\Attributes\Boot;
use Syscodes\Components\Database\Erostrine\Attributes\Connection;
use Syscodes\Components\Database\Erostrine\Attributes\Initialize;
use Syscodes\Components\Database\Erostrine\Attributes\Refreshes;
use Syscodes\Components\Database\Erostrine\Attributes\RouteKey;
use Syscodes\Components\Database\Erostrine\Attributes\Table;
use Syscodes\Components\Database\Erostrine\Attributes\WithoutIncrementing;
use Syscodes\Components\Database\Erostrine\Concerns\GuardsAttributes;
use Syscodes\Components\Database\Erostrine\Concerns\HasAttributes;
use Syscodes\Components\Database\Erostrine\Concerns\HasEvents;
use Syscodes\Components\Database\Erostrine\Concerns\HasRelations;
use Syscodes\Components\Database\Erostrine\Concerns\HasTimestamps;
use Syscodes\Components\Database\Erostrine\Concerns\HidesAttributes;
use Syscodes\Components\Database\Erostrine\Exceptions\JsonEncodingException;
use Syscodes\Components\Database\Erostrine\Exceptions\MassAssignmentException;
use Syscodes\Components\Database\Erostrine\Relations\Pivot;
use Syscodes\Components\Database\Query\Builder as QueryBuilder;
use Syscodes\Components\Support\Str;
use Syscodes\Components\Support\Traits\ForwardsCalls;

/**
 * Creates a ORM model instance.
 */
abstract class Model implements Arrayable, ArrayAccess, CanBeEscapedWhenLoadToString, Jsonable, JsonSerializable, Stringable, UrlRoutable
{
	use HasAttributes,
	    HasEvents,
	    HasRelations,
	    HasTimestamps,
	    HidesAttributes,
	    GuardsAttributes,
	    ForwardsCalls;
	/** @use HasCollection<\Syscodes\Components\Database\Erostrine\Collection<array-key, static & self>> */
	use HasCollection;

	/**
	 * The database connection name.
	 * 
	 * @var string|null
	 */
	protected $connection;

	/**
     * Indicates that the object's string representation should be escaped when __toString is invoked.
     * 
     * @var bool
     */
    protected $escapeWhenLoadingToString = false;

	/**
	 * Indicates if the model exists.
	 * 
	 * @var bool
	 */
	protected $exists = false;

	/**
	 * Indicates if the IDs are auto-incrementing.
	 * 
	 * @var bool
	 */
	protected $incrementing = true;

	/**
     * The "type" of the primary key ID.
     *
     * @var string
     */
    protected $keyType = 'int';
	
	/**
	 * The number of models to return for pagination.
	 * 
	 * @var int
	 */
	protected $perPage = 15;

	/**
	 * The primary key for the model.
	 * 
	 * @var string
	 */
	protected $primaryKey = 'id';

	/**
     * The attributes that should be refreshed after the model is written.
     *
     * @var list<string>
     */
    protected array $refreshes = [];

	/**
	 * The table associated with the model.
	 * 
	 * @var string
	 */
	protected $table;

	/**
	 * The relations to eager load on every query.
	 * 
	 * @var array
	 */
	protected $with = [];

	/**
	 * The array of booted models.
	 * 
	 * @var array
	 */
	protected static $booted = [];

	/**
     * Cache of resolved class attributes.
     *
     * @var array<class-string<self>, array<class-string, mixed>>
     */
    protected static array $classAttributes = [];

	/**
     * The Eloquent collection class to use for the model.
     *
     * @var class-string<\Syscodes\Components\Database\Erostrine\Collection<*, *>>
     */
    protected static string $collectionClass = Collection::class;

	/**
     * Indicates whether relations should be automatically loaded on all models when they are accessed.
     *
     * @var bool
     */
    protected static $modelsShouldAutomaticallyEagerLoadRelationships = false;
	
	/**
	 * The connection resolver instance.
	 * 
	 * @var \Syscodes\Components\Database\ConnectionResolverInterface
	 */
	protected static $resolver;

	/**
     * The array of trait initializers that will be called on each new instance.
     *
     * @var array
     */
    protected static $traitInitializers = [];

	/**
	 * Constructor. The create new Model instance.
	 *
	 * @param  array  $attributes
	 * @return void
	 */
	public function __construct(array $attributes = [])
	{
		$this-> bootIfNotBooted();
		$this->initializeTraits();
        $this->initializeModelAttributes();
		$this->syncOriginal();
		$this->fill($attributes);
	}

	/**
	 * Check if the model needs to be booted and if so, do it.
	 * 
	 * @return void
	 */
	public function bootIfNotBooted(): void
	{
		if ( ! isset(static::$booted[static::class])) {
			static::$booted[static::class] = true;

			$this->fireModelEvent('booting', false);

			static::boot();

			$this->fireModelEvent('booted', false);
		}
	}

	/**
	 * The "booting" method of the model.
	 * 
	 * @return void
	 */
	public static function boot(): void
	{
		$class = static::class;

		static::$mutatorCache[$class] = [];

		foreach (get_class_methods($class) as $method) {
			if (preg_match('/^get(.+)Attribute$/', $method, $matches)) {
				if (static::$snakeAttributes) {
					$matches[1] = Str::snake($matches[1]);
				}

				static::$mutatorCache[$class][] = lcfirst($matches[1]);
			}
		}

		static::bootTraits();
	}

	/**
	 * Boot all of the bootable traits on the model.
	 * 
	 * @return void
	 */
	protected static function bootTraits()
	{
		$class = static::class;

		$booted = [];

        static::$traitInitializers[$class] = [];

        $uses = class_recursive($class);

        $conventionalBootMethods = array_map(static fn ($trait) => 'boot'.class_basename($trait), $uses);
        $conventionalInitMethods = array_map(static fn ($trait) => 'initialize'.class_basename($trait), $uses);

        foreach ((new ReflectionClass($class))->getMethods() as $method) {
            if (! in_array($method->getName(), $booted) &&
                $method->isStatic() &&
                (in_array($method->getName(), $conventionalBootMethods) ||
                $method->getAttributes(Boot::class) !== [])) {
                $method->invoke(null);

                $booted[] = $method->getName();
            }

            if (in_array($method->getName(), $conventionalInitMethods) ||
                $method->getAttributes(Initialize::class) !== []) {
                static::$traitInitializers[$class][] = $method->getName();
            }
        }


		static::$traitInitializers[$class] = array_unique(static::$traitInitializers[$class]);
	}

	/**
     * Initialize any initializable traits on the model.
     *
     * @return void
     */
    protected function initializeTraits()
    {
        foreach (static::$traitInitializers[static::class] as $method) {
            $this->{$method}();
        }
    }

	/**
     * Initialize the model attributes from class attributes.
     *
     * @return void
     */
    public function initializeModelAttributes()
    {
        $table = static::resolveClassAttribute(Table::class);

        $reflection = new ReflectionClass(static::class);

        $declaresTable = $reflection->hasProperty('table')
            && $reflection->getProperty('table')->getDeclaringClass()->getName() === static::class;

        if ( ! $declaresTable && $reflection->getAttributes(Table::class) !== []) {
            $this->table = $table->name ?? null;
        } else {
            $this->table ??= $table->name ?? null;
        }

        $this->connection ??= static::resolveClassAttribute(Connection::class, 'name');

        if ($this->primaryKey === 'id' && $table && $table->key !== null) {
            $this->primaryKey = $table->key;
        }

        if ($this->keyType === 'int' && $table && $table->keyType !== null) {
            $this->keyType = $table->keyType;
        }

        if (static::resolveClassAttribute(WithoutIncrementing::class) !== null) {
            $this->incrementing = false;
        } elseif ($table && $table->incrementing !== null) {
            $this->incrementing = $table->incrementing;
        }

        if ($this->refreshes === []) {
            $this->refreshes = static::resolveClassAttribute(Refreshes::class, 'columns') ?? [];
        }
    }

	/**
     * Get a new query builder that have any global scopes.
     *
     * @return \Syscodes\Components\Database\Erostrine\Builder
     */
    public function newQueryWithScopes()
    {
        return $this->newQuery()->with($this->with);
    }
	
	/**
	 * Get the table qualified key name.
	 * 
	 * @return string
	 */
	public function getQualifiedKeyName(): string
	{
		return $this->qualifyColumn($this->getKeyName());
	}
	
	/**
	 * Qualify the given column name by the model's table.
	 * 
	 * @param  string  $column 
	 * @return string
	 */
	public function qualifyColumn($column): string
	{
		if (Str::contains($column, '.')) {
			return $column;
		}
		
		return $this->getTable().'.'.$column;
	}

	/**
	 * Get all of the models from the database.
	 * 
	 * @param  array|mixed  $columns 
	 * @return \Syscodes\Components\Database\Erostrine\Collection|static[]
	 */
	public static function all($columns = ['*'])
	{
		return static::query()->get(
			is_array($columns) ? $columns : func_get_args()
		);
	}

	/**
	 * Begin querying the model on a given connection. 
	 * 
	 * @param  string|null	$connection
	 * @return \Syscodes\Components\Database\Erostrine\Builder
	 */
	public static function on($connection = null)
	{
		$instance = new static;
		$instance->setConnection($connection);

		return $instance->newQuery();
	}
	
	/**
	 * Get the primary key for the model.
	 * 
	 * @return string
	 */
	public function getKeyName(): string
	{
		return $this->primaryKey;
	}
	
	/**
	 * Get the value of the model's primary key.
	 * 
	 * @return mixed
	 */
	public function getKey()
	{
		return $this->getAttribute($this->getKeyName());
	}
	
	/**
	 * Set the primary key for the model.
	 * 
	 * @param  string  $key
	 * @return void
	 */
	public function setKeyName($key): void
	{
		$this->primaryKey = $key;
	}

	/**
	 * Update the model in the database.
	 * 
	 * @param  array  $attributes
	 * @param  array  $options
	 * @return bool
	 */
	public function update(array $attributes = [], array $options = []): bool
	{
		if ( ! $this->exists) {
			return false;
		}

		return $this->fill($attributes)->save($options);
	}

	/**
	 * Save the model to the database.
	 * 
	 * @param  array  $options
	 * @return bool
	 */
	public function save(array $options = []): bool
	{
		$query = $this->newQuery();
		
		if ($this->fireModelEvent('saving') === false) {
			return false;
		}

		if ($this->exists) {
			$saved = $this->isDirty() ? $this->performUpdate($query) : true;
		} else {
			$saved = $this->performInsert($query);
		}

		if ($saved) {
			$this->fireModelEvent('saved', false);
			
			$this->syncOriginal();
		}

		return $saved;
	}

	/**
	 * Perform a model update operation.
	 * 
	 * @param  \Syscodes\Components\Database\Erostrine\Builder $query 
	 * @return bool
	 */
	public function performUpdate(Builder $query): bool
	{
		if ($this->fireModelEvent('updating') === false) {
			return false;
		}

		if ($this->usesTimestamps()) {
			$this->updateTimestamps();
		}

		$dirty = $this->getDirty();
		
		if (count($dirty) > 0) {
			$this->setKeysForSaveQuery($query)->update($dirty);
			
			$this->fireModelEvent('updated', false);
		}

		return true;
	}
	
	/**
	 * Set the keys for a save update query.
	 * 
	 * @param  \Syscodes\Components\Database\Erostrine\Builder  $query 
	 * @return \Syscodes\Components\Database\Erostrine\Builder
	 */
	protected function setKeysForSaveQuery($query)
	{
		$query->where($this->getKeyName(), '=', $this->getKeyForSaveQuery());
		
		return $query;
	}
	
	/**
	 * Get the primary key value for a save query.
	 * 
	 * @return mixed
	 */
	protected function getKeyForSaveQuery()
	{
		return $this->original[$this->getKeyName()] ?? $this->getKey();
	}

	/**
	 * Perform a model insert operation.
	 * 
	 * @param  \Syscodes\Components\Database\Erostrine\Builder  $query
	 * @return bool
	 */
	public function performInsert(Builder $query): bool
	{
		if ($this->fireModelEvent('creating') === false) {
			return false;
		}

		if ($this->usesTimestamps()) {
			$this->updateTimestamps();
		}

		$attributes = $this->getAttributes();

		if ($this->getIncrementing()) {
			$this->insertAndSetId($query, $attributes);
		} else {
			if (empty($attributes)) {
				return true;
			}
			
			$query->insert($attributes);
		}

		$this->exists = true;

		$this->fireModelEvent('created', false);

		return true;
	}
	
	/**
	 * Insert the given attributes and set the ID on the model.
	 * 
	 * @param  \Syscodes\Components\Database\Erostrine\Builder  $query
	 * @param  array  $attributes
	 * @return void
	 */
	protected function insertAndSetId(Builder $query, $attributes)
	{
		$id = $query->insertGetId($attributes, $keyName = $this->getKeyName());
		
		$this->setAttribute($keyName, $id);
	}

	/**
	 * Delete the model from the database.
	 * 
	 * @return bool|null
	 */
	public function delete()
	{
		if (is_null($this->getKeyName())) {
			throw new LogicException('No primary key defined on model');
		}

		if ($this->fireModelEvent('deleting') === false) {
			return false;
		}

		if ( ! $this->exists) {
			return;
		}

		$this->performDeleteOnModel();

		$this->fireModelEvent('deleted', false);

		return true;
	}
	
	/**
	 * Perform the actual delete query on this model instance.
	 * 
	 * @return static
	 */
	protected function performDeleteOnModel(): static
	{
		$this->setKeysForSaveQuery($this->newQuery())->delete();
		
		$this->exists = false;

		return $this;
	}

	/**
	 * Delete the model from the database within a transaction.
	 * 
	 * @return bool|null
	 * 
	 * @throws \Throwable
	 */
	public function deleteOrFail()
	{
		if ( ! $this->exists) {
			return;
		}

		return $this->getConnection()->transaction(fn () => $this->delete());
	}

	/**
	 * Deleting the models for the given IDs.
	 * 
	 * @param  \Syscodes\Components\Support\Collection|array|int|string  $ids 
	 * @return int
	 */
	public static function deleting($ids): int
	{
		$ids = is_array($ids) ? $ids : func_get_args();

		if (count($ids) === 0) {
			return 0;
		}

		$key = ($instance = new static)->getKeyName();

		$count = 0;

		foreach ($instance->whereIn($key, $ids)->get() as $model) {
			if ($model->delete()) {
				$count++;
			}
		}

		return $count;
	}
	
	/** 
	 * Get the value indicating whether the IDs are incrementing.
	 * 
	 * @return bool
	 */
	public function getIncrementing(): bool
	{
		return $this->incrementing;
    }
	
	/**
	 * Set the value indicating whether the IDs are incrementing.
	 * 
	 * @param  bool  $value
	 * @return static
	 */
	public function setIncrementing($value): static
	{
		$this->incrementing = $value;
		
		return $this;
	}

	/**
	 * Begin querying the model.
	 * 
	 * @return \Syscodes\Components\Database\Erostrine\Builder
	 */
	public static function query()
	{
		return (new static)->newQuery();
	}

	/**
	 * Get a new query builder for the model's table.
	 * 
	 * @return \Syscodes\Components\Database\Erostrine\Builder
	 */
	public function newQuery()
	{
		return $this->newQueryBuilder($this->newBaseQueryBuilder())
		    ->setModel($this)
		    ->with($this->with);
	}

	/**
	 * Create a new Erostrine query builder for the model.
	 * 
	 * @param  \Syscodes\Components\Database\Query\Builder  $query 
	 * @return \Syscodes\Components\Database\Erostrine\Builder
	 */
	public function newQueryBuilder(QueryBuilder $query)
	{
		return new Builder($query);
	}
	
	/**
	 * Get a new query builder instance for the connection.
	 * 
	 * @return \Syscodes\Components\Database\Query\Builder
	 */
	protected function newBaseQueryBuilder()
	{
		$connection = $this->getConnection();

		$grammar = $connection->getQueryGrammar();
		$processor = $connection->getPostProcessor();

		return new QueryBuilder(
			$connection, $grammar, $processor
		);
	}
	
	/**
	 * Fill the model with an array of attributes.
	 * 
	 * @param  array  $attributes 
	 * @return static
	 * 
	 * @throws \Syscodes\Components\Database\Erostrine\Exceptions\MassAssignmentException
	 */
	public function fill(array $attributes): static
	{
		$totallyGuarded = $this->totallyGuarded();
		
		foreach ($this->fillableFromArray($attributes) as $key => $value) {
			$key = $this->removeTableFromKey($key);
			
			if ($this->isFillable($key)) {
				$this->setAttribute($key, $value);
			} else if ($totallyGuarded) {
				throw new MassAssignmentException(sprintf(
					'Add [%s] to fillable property to allow mass assignment on [%s]',
					$key, get_class($this)
				));
			}
		}
		
		return $this;
	}
	
	/**
	 * Fill the model with an array of attributes. Force mass assignment.
	 * 
	 * @param  array  $attributes
	 * @return static
	 */
	public function forceFill(array $attributes): static
	{
		return static::unguarded(fn () => $this->fill($attributes));
	}
	
	/**
	 * Create a new instance of the given model.
	 * 
	 * @param  array  $attributes
	 * @param  bool  $exists 
	 * @return static
	 */
	public function newInstance($attributes = [], $exists = false): static
	{
		$model = new static;		
		$model->exists = $exists;		
		$model->setConnection($this->getConnectionName());		
		$model->setTable($this->getTable());		
		$model->fill((array) $attributes);
		
		return $model;
	}
	
	/**
	 * Create a new model instance that is existing.
	 * 
	 * @param  array  $attributes
	 * @param  string|null  $connection 
	 * @return static
	 */
	public function newFromBuilder($attributes = [], $connection = null): static
	{
		$instance = $this->newInstance([], true);		
		$instance->setRawAttributes((array) $attributes, true);
		$instance->setConnection($connection ?: $this->getConnectionName());
		
		return $instance;
	}
	
	/**
	 * Create a new pivot model instance.
	 * 
	 * @param  \Syscodes\Components\Database\Erostrine\Model  $parent
	 * @param  array  $attributes
	 * @param  string  $table
	 * @param  bool  $exists
	 * @param  string|null  $using 
	 * @return \Syscodes\Components\Database\Erostrine\Relations\Pivot
	 */
	public function newPivot(self $parent, array $attributes, $table, $exists, $using = null)
	{
		return $using ? $using::fromRawAttributes($parent, $attributes, $table, $exists)
	        : Pivot::fromAttributes($parent, $attributes, $table, $exists);
    }

	/**
	 * Get the table associated with the model.
	 * 
	 * @return string
	 */
	public function getTable(): string
	{
		$class = class_basename($this);

		return $this->table ?? Str::snake(Str::plural($class));
	}

	/**
	 * Set the table associated with the model.
	 * 
	 * @param  string  $table 
	 * @return void
	 */
	public function setTable(string $table): void
	{
		$this->table = $table;
	}

	/**
	 * Get the default foreign key name for the model.
	 * 
	 * @return string
	 */
	public function getForeignKey(): string
	{
		$name = class_basename($this);

		return sprintf("%s_{$this->getKeyName()}", Str::snake($name));
	}
	
	/**
	 * Get the number of models to return per page.
	 * 
	 * @return int
	 */
	public function getPerPage(): int
	{
		return $this->perPage;
	}
	
	/**
	 * Set the number of models to return per page.
	 * 
	 * @param  int  $perPage 
	 * @return static
	 */
	public function setPerPage(int $perPage): static
	{
		$this->perPage = $perPage;
		
		return $this;
	}

	/**
     * Get the auto-incrementing key type.
     *
     * @return string
     */
    public function getKeyType(): string
    {
        return $this->keyType;
    }

    /**
     * Set the data type for the primary key.
     *
     * @param  string  $type 
     * @return static
     */
    public function setKeyType($type): static
    {
        $this->keyType = $type;

        return $this;
    }

	/**
     * Get the value of the model's route key.
     *
     * @return mixed
     */
    public function getRouteKey()
    {
        return $this->getAttribute($this->getRouteKeyName());
    }

    /**
     * Get the route key for the model.
     *
     * @return string
     */
    public function getRouteKeyName()
    {
        return static::resolveClassAttribute(RouteKey::class, 'key') ?? $this->getKeyName();
    }

	/**
	 * Get the instance as an array.
     * 
     * @return array
	 */
	public function toArray(): array
	{
		$attributes = array_diff_key($this->attributes, array_flip($this->hidden));
		
		foreach ($this->relations as $name => $value) {
			if (in_array($name, $this->hidden)) {
				continue;
			}
			
			$key = Str::snake($name);
			
			if (is_array($value)) {
				$attributes[$key] = [];
				
				foreach ($value as $id => $model) {
					$attributes[$key][$id] = $model->toArray();
				}
			}
			// The value is not an array of models
			else if ($value instanceof Arrayable) {
				$attributes[$key] = $value->toArray();
			} else if (is_null($value)) {
				$attributes[$key] = $value;
			}
		}
		
		return $attributes;
	}
	
	/**
	 * Remove the table name from a given key.
	 * 
	 * @param  string  $key
	 * @return string
	 */
	protected function removeTableFromKey($key): string
	{
		if ( ! Str::contains($key, '.')) {
			return $key;
		}
		
		return last(explode('.', $key));
	}

	/**
	 * Determine if two models have the same ID and belong to the same table.
	 * 
	 * @param  \Syscodes\Components\Database\Erostrine\Model|null  $model 
	 * @return bool
	 */
	public function is($model): bool
	{
		return ! is_null($model) &&
		    $this->getKey() === $model->getKey() &&
		    $this->getTable() === $model->getTable() &&
		    $this->getConnectionName() === $model->getConnectionName();
	}

	/**
	 * Determine if two models are not the same.
	 * 
	 * @param  \Syscodes\Components\Database\Erostrine\Model|null  $model
	 * @return bool
	 */
	public function isNot($model): bool
	{
		return ! $this->is($model);
	}
	
	/**
	 * Get the database connection for the model.
	 * 
	 * return \Syscodes\Components\Database\Database\Connection
	 */
	public function getConnection()
	{
		return static::resolveConnection($this->getConnectionName());
	}
	
	/**
	 * Get the current connection name for the model.
	 * 
	 * @return string
	 */
	public function getConnectionName()
	{
		return $this->connection;
	}
	
	/**
	 * Set the connection associated with the model.
	 * 
	 * @param  string  $name 
	 * @return static
	 */
	public function setConnection($name): static
	{
		$this->connection = $name;
		
		return $this;
	}

	/**
	 * The resolver connection a instance.
	 * 
	 * @param  string|null  $connection 
	 * @return \Syscodes\Components\Database\Connections\Connection
	 */
	public static function resolveConnection(?string $connection = null)
	{
		return static::$resolver->connection($connection);
	}

	/**
	 * Get the connectiion resolver instance.
	 * 
	 * @return \Syscodes\Components\Database\ConnectionResolverInterface
	 */
	public static function getConnectionResolver()
	{
		return static::$resolver;
	}

	/**
	 * Set the connection resolver instance.
	 * 
	 * @param  \Syscodes\Components\Database\ConnectionResolverInterface  $resolver 
	 * @return void
	 */
	public static function setConnectionResolver(ConnectionResolverInterface $resolver): void
	{
		static::$resolver = $resolver;
	}

	/**
     * Convert the model instance to JSON.
     *
     * @param  int  $options
	 * @return string
     *
     * @throws \Syscodes\Components\Database\Erostrine\Exceptions\JsonEncodingException
     */
    public function toJson($options = 0): string
    {
        try {
            $json = json_encode($this->jsonSerialize(), $options | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw JsonEncodingException::forModel($this, $e->getMessage());
        }

        return $json;
    }

    /**
     * Convert the model instance to pretty print formatted JSON.
     *
     * @param  int  $options
	 * @return string
     *
     * @throws \Syscodes\Components\Database\Erostrine\Exceptions\JsonEncodingException
     */
    public function toPrettyJson(int $options = 0): string
    {
        return $this->toJson(JSON_PRETTY_PRINT | $options);
    }

    /**
     * Convert the object into something JSON serializable.
     *
     * @return mixed
     */
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

	/**
     * Indicate that the model's string representation should be escaped when __toString is invoked.
     * 
     * @param  bool  $escape 
     * @return static
     */
    public function escapeWhenLoadingToString($escape = true): static
    {
        $this->escapeWhenLoadingToString = $escape;
        
        return $this;
    }

	/**
     * Determine if relationships are being automatically eager loaded when accessed.
     *
     * @return bool
     */
    public static function isAutomaticallyEagerLoadingRelationships(): bool
    {
        return static::$modelsShouldAutomaticallyEagerLoadRelationships;
    }

	/**
     * Resolve a class attribute value from the model.
     *
     * @template TAttribute of object
     *
     * @param  class-string<TAttribute>  $attributeClass
     * @param  string|null  $property
     * @param  string|null  $class
     * @return mixed
     */
    protected static function resolveClassAttribute(string $attributeClass, ?string $property = null, ?string $class = null)
    {
        $class ??= static::class;

        $cacheKey = $class.'@'.$attributeClass.'@'.$property;

        if (array_key_exists($cacheKey, static::$classAttributes)) {
            return static::$classAttributes[$cacheKey];
        }

        try {
            $reflection = new ReflectionClass($class);

            do {
                $attributes = $reflection->getAttributes($attributeClass);

                if (count($attributes) > 0) {
                    $instance = $attributes[0]->newInstance();

                    return static::$classAttributes[$cacheKey] = $property ? $instance->{$property} : $instance;
                }

                foreach ($reflection->getTraits() as $trait) {
                    $attributes = $trait->getAttributes($attributeClass);

                    if (count($attributes) > 0) {
                        $instance = $attributes[0]->newInstance();

                        return static::$classAttributes[$cacheKey] = $property ? $instance->{$property} : $instance;
                    }
                }
            } while ($reflection = $reflection->getParentClass());
        } catch (Exception) {
            //
        }

        return static::$classAttributes[$cacheKey] = null;
    }

	/**
	 * Magic method.
	 * 
	 * Dynamically retrieve attributes on the model.
	 * 
	 * @param  string  $key
	 * @return mixed
	 */
	public function __get($key): mixed
	{
		return $this->getAttribute($key);
	}

	/**
	 * Magic method.
	 * 
	 * Dynamically set attributes on the model.
	 * 
	 * @param  string  $key
	 * @param  mixed  $value 
	 * @return void
	 */
	public function __set($key, $value)
	{
		return $this->setAttribute($key, $value);
	}

	/*
	|-----------------------------------------------------------------
	| ArrayAccess Methods
	|-----------------------------------------------------------------
	*/

	/**
	 * Whether or not an offset exists.
	 * 
	 * @param  mixed  $offset 
	 * @return bool
	 */
	public function offsetExists(mixed $offset): bool
	{ 
		return isset($this->attributes[$offset]) || 
		    isset($this->relations[$offset]) ||
		    $this->hasGetMutator($offset) && 
		    ! is_null($this->getAttributeValue($offset));
	}

	/**
	 * Returns the value at specified offset.
	 * 
	 * @param  mixed  $offset
	 * @return mixed
	 */
	public function offsetGet(mixed $offset): mixed
	{
		return $this->getAttribute($offset);
	}

	/**
	 * Set a value to the specified offset
	 * 
	 * @param  mixed  $offset
	 * @param  mixed  $value 
	 * @return void
	 */
	public function offsetSet(mixed $offset, mixed $value): void
	{
		$this->setAttribute($offset, $value);
	}

	/**
	 * Unset the value for a given offset.
	 * 
	 * @param  mixed  $offset
	 * @return void
	 */
	public function offsetUnset(mixed $offset): void
	{
		unset($this->attributes[$offset], $this->relations[$offset]);
	}

	/**
     * Magic method.
     * 
     * Convert the collection to its string representation.
     * 
     * @return string
     */
    public function __toString(): string
    {
        return $this->escapeWhenLoadingToString
		    ? e($this->toJson())
		    : $this->toJson();
    }    

	/**
	 * Magic method.
	 * 
	 * Determine if an attribute or relation exists on the model.
	 * 
	 * @param  string  $key 
	 * @return bool
	 */
	public function __isset($key)
	{
		return $this->offsetExists($key);
	}
	
	/**
	 * Magic method.
	 * 
	 * Unset an attribute on the model.
	 * 
	 * @param  string  $key 
	 * @return void
	 */
	public function __unset($key)
	{
		$this->offsetUnset($key);
	}
	
	/**
	 * Magic method.
	 * 
	 * Dynamically handle method calls into the model instance.
	 * 
	 * @param  string  $method
	 * @param  array  $parameters 
	 * @return mixed
	 */
	public function __call(string $method, array $parameters): mixed
	{
		return $this->forwardCallTo($this->newQuery(), $method, $parameters);
	}
	
	/**
	 * Magic method.
	 * 
	 * Dynamically handle static method calls into the model instance.
	 * 
	 * @param  string  $method
	 * @param  array  $parameters 
	 * @return mixed
	 */
	public static function __callStatic(string $method, array $parameters): mixed
	{
		return (new static)->{$method}(...$parameters);
	}
}