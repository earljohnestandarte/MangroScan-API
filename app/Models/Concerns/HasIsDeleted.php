<?php

namespace App\Models\Concerns;

use App\Models\Scopes\ActiveNotDeletedScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Schema;

trait HasIsDeleted
{
    /**
     * Boot the trait to add global scoping and event hooks for is_deleted.
     */
    public static function bootHasIsDeleted(): void
    {
        static::addGlobalScope(new ActiveNotDeletedScope);

        static::deleting(function ($model) {
            if (app()->runningInConsole() && ! Schema::hasColumn($model->getTable(), 'is_deleted')) {
                return;
            }

            $model->is_deleted = true;
            if ($model->exists) {
                $model->newModelQuery()
                    ->where($model->getKeyName(), $model->getKey())
                    ->update(['is_deleted' => true]);
            }
        });

        if (method_exists(static::class, 'restoring')) {
            static::restoring(function ($model) {
                if (app()->runningInConsole() && ! Schema::hasColumn($model->getTable(), 'is_deleted')) {
                    return;
                }

                $model->is_deleted = false;
                if ($model->exists) {
                    $model->newModelQuery()
                        ->where($model->getKeyName(), $model->getKey())
                        ->update(['is_deleted' => false]);
                }
            });
        }
    }

    /**
     * Universal soft-delete: if model lacks Laravel's SoftDeletes trait,
     * persist is_deleted = true rather than performing a hard SQL DELETE.
     */
    public function delete(): ?bool
    {
        if ($this->hasLaravelSoftDeletes()) {
            return parent::delete();
        }

        if ($this->fireModelEvent('deleting') === false) {
            return false;
        }

        $this->is_deleted = true;
        $saved = $this->save();

        $this->fireModelEvent('deleted', false);

        return $saved;
    }

    /**
     * Include soft-deleted records in the query.
     */
    public function scopeWithDeleted(Builder $query, bool $withDeleted = true): Builder
    {
        if ($withDeleted) {
            $query = $query->withoutGlobalScope('active_not_deleted');

            if ($this->hasLaravelSoftDeletes()) {
                $query = $query->withoutGlobalScope(SoftDeletingScope::class);
            }

            return $query;
        }

        return $query->where($this->qualifyColumn('is_deleted'), false);
    }

    /**
     * Overload withTrashed to automatically remove the active_not_deleted scope.
     */
    public function scopeWithTrashed(Builder $query): Builder
    {
        $query = $query->withoutGlobalScope('active_not_deleted');

        if ($this->hasLaravelSoftDeletes()) {
            $query = $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query;
    }

    /**
     * Query only soft-deleted records.
     */
    public function scopeOnlyDeleted(Builder $query): Builder
    {
        $query = $query->withoutGlobalScope('active_not_deleted')
            ->where($this->qualifyColumn('is_deleted'), true);

        if ($this->hasLaravelSoftDeletes()) {
            $query = $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query;
    }

    /**
     * Restore a soft-deleted model by unsetting is_deleted.
     */
    public function restoreIsDeleted(): bool
    {
        $this->is_deleted = false;

        $updated = (bool) $this->newModelQuery()
            ->where($this->getKeyName(), $this->getKey())
            ->update(['is_deleted' => false]);

        if ($this->hasLaravelSoftDeletes() && method_exists($this, 'restore')) {
            $this->restore();
        }

        return $updated;
    }

    /**
     * Determine if the model is using Laravel's standard SoftDeletes trait.
     */
    protected function hasLaravelSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive(static::class), true);
    }
}
