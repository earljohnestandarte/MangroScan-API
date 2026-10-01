<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Schema;

class ActiveNotDeletedScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {
        $table = $model->getTable();

        if (app()->runningInConsole() && ! Schema::hasColumn($table, 'is_deleted')) {
            return;
        }

        $builder->where("{$table}.is_deleted", false);
    }

    /**
     * Extend the query builder with the needed functions.
     */
    public function extend(Builder $builder): void
    {
        $builder->macro('withTrashed', function (Builder $builder, $withTrashed = true) {
            $builder->withoutGlobalScope(ActiveNotDeletedScope::class);
            $builder->withoutGlobalScope('active_not_deleted');

            if (in_array(SoftDeletes::class, class_uses_recursive($builder->getModel()), true)) {
                $builder->withoutGlobalScope(SoftDeletingScope::class);
            }

            if (! $withTrashed) {
                return $builder->withoutTrashed();
            }

            return $builder;
        });

        $builder->macro('withDeleted', function (Builder $builder, $withDeleted = true) {
            $builder->withoutGlobalScope(ActiveNotDeletedScope::class);
            $builder->withoutGlobalScope('active_not_deleted');

            if (in_array(SoftDeletes::class, class_uses_recursive($builder->getModel()), true)) {
                $builder->withoutGlobalScope(SoftDeletingScope::class);
            }

            if (! $withDeleted) {
                $table = $builder->getModel()->getTable();

                return $builder->where("{$table}.is_deleted", false);
            }

            return $builder;
        });

        $builder->macro('onlyTrashed', function (Builder $builder) {
            $model = $builder->getModel();
            $table = $model->getTable();

            $builder->withoutGlobalScope(ActiveNotDeletedScope::class);
            $builder->withoutGlobalScope('active_not_deleted');

            if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
                $builder->withoutGlobalScope(SoftDeletingScope::class);

                return $builder->whereNotNull($model->getQualifiedDeletedAtColumn());
            }

            return $builder->where("{$table}.is_deleted", true);
        });

        $builder->macro('onlyDeleted', function (Builder $builder) {
            $model = $builder->getModel();
            $table = $model->getTable();

            $builder->withoutGlobalScope(ActiveNotDeletedScope::class);
            $builder->withoutGlobalScope('active_not_deleted');

            if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
                $builder->withoutGlobalScope(SoftDeletingScope::class);
            }

            return $builder->where("{$table}.is_deleted", true);
        });

        $builder->macro('withoutTrashed', function (Builder $builder) {
            $model = $builder->getModel();
            $table = $model->getTable();

            $builder->withoutGlobalScope(ActiveNotDeletedScope::class);
            $builder->withoutGlobalScope('active_not_deleted');

            if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
                $builder->whereNull($model->getQualifiedDeletedAtColumn());
            }

            return $builder->where("{$table}.is_deleted", false);
        });
    }
}
