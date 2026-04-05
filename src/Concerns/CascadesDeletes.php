<?php

namespace TntSoft\LaravelBase\Concerns;

use LogicException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
* The MIT License (MIT)
 *
 * Copyright (c) Patrick Carlo-Hickman
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated documentation files (the "Software"), to deal in the Software without restriction, including without limitation the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and to permit persons to whom the Software is furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
 *
 * Original code: [shiftonelabs](https://github.com/shiftonelabs/laravel-cascade-deletes/blob/master/src/CascadesDeletes.php)
 *
 * !!!The functionality in this package is provided through the deleting event on the Model. Therefore, in order for the cascading deletes to work, delete() must be called on a model instance. Deletes will not cascade if a `delete` is performed through the query builder. For example, App\User::where('active', 0)->delete(); will only delete those user records, and will not perform any cascading deletes, since the `delete()` was performed on the query builder and not on a model instance.
 *
 * !!!Do not add a BelongsTo relationship to the $cascadeDeletes array. This will cause a LogicException, and no records will be deleted. This is done as a BelongsTo typically represents a child record, and it usually does not make sense to delete a parent record from a child record.
 */
trait CascadesDeletes
{
	/**
	 * Upon deletion, the defined relationships will be recursively deleted.
	 *
	 * <aside class="warning">Using `forceDelete` will recursively force delete everything.</aside>
	 *
	 * @return string[]
	 */
	abstract public function cascadeDeleteRelationships(): array;

	/**
	 * Use the boot function to set up model event listeners.
	 *
	 * @return void
	 */
	public static function bootCascadesDeletes()
	{
		// Do not run if foreign keys are set up to cascade deletions
		if (config('database.connections.mysql.foreign_key_support')) {
			return;
		}

		// Setup the 'deleting' event listener.
		static::deleting(function ($model) {
			// Wrap all the cascading deletes inside a transaction to make this an
			// all or nothing operation. Any exceptions thrown inside the transaction
			// need to bubble up to make sure all transactions will be rolled back.
			$model->getConnectionResolver()->transaction(function () use ($model) {
				$relations = $model->getCascadeDeletesRelations();

				$invalidRelations = $model->getInvalidCascadeDeletesRelations($relations);

				if ($invalidRelations) {
					throw new LogicException(sprintf('[%s]: invalid relationship(s) for cascading deletes. Relationship method(s) [%s] must return an object of type Illuminate\Database\Eloquent\Relations\Relation.', static::class, implode(', ', $invalidRelations)));
				}

				$deleteMethod = $model->isCascadeDeletesForceDeleting() ? 'forceDelete' : 'delete';

				foreach ($relations as $relationName => $relation) {
					$expected = 0;
					$deleted = 0;

					if ($relation instanceof BelongsToMany) {
						// Process the many-to-many relationships on the model.
						// These relationships should not delete the related
						// record, but should just detach from each other.

						$expected = $model->getCascadeDeletesRelationQuery($relationName)->count();

						$deleted = $model->getCascadeDeletesRelationQuery($relationName)->detach();
					} elseif ($relation instanceof HasOneOrMany) {
						// Process the one-to-one and one-to-many relationships
						// on the model. These relationships should actually
						// delete the related records from the database.

						$children = $model->getCascadeDeletesRelationQuery($relationName)->get();

						// To protect against potential relationship defaults,
						// filter out any children that may not actually be
						// Model instances, or that don't actually exist.
						$children = $children->filter(function ($child) {
							return $child instanceof Model && $child->exists;
						})->all();

						$expected = count($children);

						foreach ($children as $child) {
							// Delete the record using the proper method.
							$deleted += $child->$deleteMethod();
						}
					} else {
						// Not all relationship types make sense for cascading. As an
						// example, for a BelongsTo relationship, it does not make
						// sense to delete the parent when the child is deleted.
						throw new LogicException(sprintf('[%s]: error occurred deleting [%s]. Relation type [%s] not handled.', static::class, $relationName, $relation::class));
					}

					if ($deleted < $expected) {
						throw new LogicException(sprintf('[%s]: error occurred deleting [%s]. Only deleted [%d] out of [%d] records.', static::class, $relationName, $deleted, $expected));
					}
				}
			});
		});
	}

	/**
	 * Set the cascadeDeletes attribute.
	 *
	 * @param  mixed  $cascadeDeletes
	 *
	 * @return void
	 */
	public function setCascadeDeletes($cascadeDeletes)
	{
		$this->cascadeDeletes = $cascadeDeletes;
	}

	/**
	 * Get an array of cascading relation names.
	 *
	 * @return array
	 */
	public function getCascadeDeletesRelationNames()
	{
		$deletes = $this->cascadeDeleteRelationships();

		return array_filter(is_array($deletes) ? $deletes : [$deletes]);
	}

	/**
	 * Get an array of the cascading relation names mapped to their relation types.
	 *
	 * @return array
	 */
	public function getCascadeDeletesRelations()
	{
		$names = $this->getCascadeDeletesRelationNames();

		return array_combine($names, array_map(function ($name) {
			$relation = method_exists($this, $name) ? $this->$name() : null;

			return $relation instanceof Relation ? $relation : null;
		}, $names));
	}

	/**
	 * Get an array of the invalid cascading relation names.
	 *
	 * @param  array|null  $relations
	 *
	 * @return array
	 */
	public function getInvalidCascadeDeletesRelations(array $relations = null)
	{
		// This will get the array keys for any item in the array where the
		// value is null. If the value is null, that means that the name
		// of the relation provided does not return a Relation object.
		return array_keys($relations ?: $this->getCascadeDeletesRelations(), null);
	}

	/**
	 * Get the relationship query to use for the specified relation.
	 *
	 * @param  string  $relation
	 *
	 * @return Relation
	 */
	public function getCascadeDeletesRelationQuery($relation)
	{
		$query = $this->$relation();

		// If this is a force delete and the related model is using soft deletes,
		// we need to use the withTrashed() scope on the relationship query to
		// ensure all related records, plus soft deleted, are force deleted.
		if ($this->isCascadeDeletesForceDeleting() && !is_null($query->getMacro('withTrashed'))) {
			$query = $query->withTrashed();
		}

		return $query;
	}

	/**
	 * Check if this cascading delete is a force delete.
	 *
	 * @return boolean
	 */
	public function isCascadeDeletesForceDeleting(): bool
	{
		return property_exists($this, 'forceDeleting') && $this->forceDeleting;
	}
}
