<?php

namespace App\Support;

use BackedEnum;
use DateInterval;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use UnitEnum;

class ModelCache
{
    /**
     * Cache a single Eloquent model (or null) as a pure scalar/array payload.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return TModel|null
     */
    public static function rememberModel(
        string $key,
        DateTimeInterface|DateInterval|int $ttl,
        string $modelClass,
        callable $resolver
    ): ?Model {
        return self::resolveModel($key, $modelClass, $resolver, function (array $payload) use ($key, $ttl): void {
            Cache::put($key, $payload, $ttl);
        });
    }

    /**
     * Cache a single Eloquent model (or null) forever as a pure scalar/array payload.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return TModel|null
     */
    public static function rememberModelForever(
        string $key,
        string $modelClass,
        callable $resolver
    ): ?Model {
        return self::resolveModel($key, $modelClass, $resolver, function (array $payload) use ($key): void {
            Cache::forever($key, $payload);
        });
    }

    /**
     * Cache an Eloquent collection as a pure scalar/array payload.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return EloquentCollection<int, TModel>
     */
    public static function rememberCollection(
        string $key,
        DateTimeInterface|DateInterval|int $ttl,
        string $modelClass,
        callable $resolver
    ): EloquentCollection {
        return self::resolveCollection($key, $modelClass, $resolver, function (array $payload) use ($key, $ttl): void {
            Cache::put($key, $payload, $ttl);
        });
    }

    /**
     * Cache an Eloquent collection forever as a pure scalar/array payload.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return EloquentCollection<int, TModel>
     */
    public static function rememberCollectionForever(
        string $key,
        string $modelClass,
        callable $resolver
    ): EloquentCollection {
        return self::resolveCollection($key, $modelClass, $resolver, function (array $payload) use ($key): void {
            Cache::forever($key, $payload);
        });
    }

    /**
     * Extract raw DB attributes from a model normalized to pure scalars/null/arrays.
     * Encrypted casts remain raw ciphertext as stored in $model->getAttributes().
     *
     * @return array<string, mixed>
     */
    public static function extractAttributes(Model $model): array
    {
        $normalized = [];

        foreach ($model->getAttributes() as $attribute => $value) {
            $normalized[$attribute] = self::normalizeValue($model, $value);
        }

        return $normalized;
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>  $entry
     * @return TModel
     */
    public static function hydrateModel(string $modelClass, array $entry): Model
    {
        /** @var TModel $prototype */
        $prototype = new $modelClass;
        $attributes = is_array($entry['attributes'] ?? null) ? $entry['attributes'] : [];

        if (! empty($entry['exists'])) {
            return $prototype->newFromBuilder($attributes);
        }

        $prototype->setRawAttributes($attributes, true);

        return $prototype;
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return TModel|null
     */
    private static function resolveModel(
        string $key,
        string $modelClass,
        callable $resolver,
        callable $writer
    ): ?Model {
        $cached = Cache::get($key);

        if (is_array($cached) && ($cached['__model_cache'] ?? null) === 1) {
            if (! empty($cached['null'])) {
                return null;
            }

            return self::hydrateModel($modelClass, $cached);
        }

        if ($cached !== null) {
            // Self-heal legacy serialized PHP objects (e.g., __PHP_Incomplete_Class).
            Cache::forget($key);
        }

        $model = $resolver();

        if ($model === null) {
            $writer([
                '__model_cache' => 1,
                'null' => true,
            ]);

            return null;
        }

        if (! $model instanceof Model) {
            throw new InvalidArgumentException("ModelCache resolver for [{$key}] must return Model|null.");
        }

        $writer([
            '__model_cache' => 1,
            'exists' => $model->exists,
            'attributes' => self::extractAttributes($model),
        ]);

        return $model;
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return EloquentCollection<int, TModel>
     */
    private static function resolveCollection(
        string $key,
        string $modelClass,
        callable $resolver,
        callable $writer
    ): EloquentCollection {
        $cached = Cache::get($key);

        if (
            is_array($cached)
            && ($cached['__model_cache_collection'] ?? null) === 1
            && is_array($cached['items'] ?? null)
        ) {
            $models = [];
            foreach ($cached['items'] as $entry) {
                if (is_array($entry)) {
                    $models[] = self::hydrateModel($modelClass, $entry);
                }
            }

            /** @var TModel $prototype */
            $prototype = new $modelClass;

            return $prototype->newCollection($models);
        }

        if ($cached !== null) {
            // Self-heal legacy serialized PHP objects (e.g., __PHP_Incomplete_Class).
            Cache::forget($key);
        }

        $resolved = $resolver();
        if (! is_iterable($resolved)) {
            throw new InvalidArgumentException("ModelCache collection resolver for [{$key}] must return iterable of Models.");
        }

        $items = [];
        $models = [];
        foreach ($resolved as $model) {
            if (! $model instanceof Model) {
                throw new InvalidArgumentException("ModelCache collection item for [{$key}] must be an Eloquent Model.");
            }
            $items[] = [
                'exists' => $model->exists,
                'attributes' => self::extractAttributes($model),
            ];
            $models[] = $model;
        }

        $writer([
            '__model_cache_collection' => 1,
            'items' => $items,
        ]);

        if ($resolved instanceof EloquentCollection) {
            return $resolved;
        }

        /** @var TModel $prototype */
        $prototype = new $modelClass;

        return $prototype->newCollection($models);
    }

    private static function normalizeValue(Model $model, mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof DateTimeInterface) {
            return $model->fromDateTime($value);
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof UnitEnum) {
            return $value->name;
        }

        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = self::normalizeValue($model, $v);
            }

            return $out;
        }

        return null;
    }
}
