<?php

namespace MartinPham\OpenApiGenerator\Data;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Data as LaravelData;
use MartinPham\OpenApiGenerator\Helpers\ModelHelper;

class Property extends Data
{

    public function __construct(
        protected string $name,
        public Schema $type,
        public bool $required = true,
    ) {}

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return Collection<int,self>
     */
    public static function fromDataClass(string $class): Collection
    {
        if (is_a($class, Model::class, true)) {
            return self::fromModelClass($class);
        }

        if (! is_a($class, LaravelData::class, true)) {
            throw new RuntimeException('Class does not extend LaravelData');
        }

        $reflection = new ReflectionClass($class);
        $properties = $reflection->getProperties(ReflectionProperty::IS_PUBLIC);

        return self::collect(
            array_map(
                fn(ReflectionProperty $property) => self::fromProperty($property),
                $properties
            ),
            Collection::class
        );
    }

    public static function fromModelClass(string $modelClass)
    {
        if (!class_exists($modelClass)) {
            throw new \Exception("Model {$modelClass} does not exist");
            return;
        }

        $reflection = new ReflectionClass($modelClass);
        $model = new $modelClass;

        // Get model properties
        $tableName = $model->getTable();
        // $fillable = self::getModelProperty($model, 'fillable');
        $hidden = ModelHelper::getModelProperty($model, 'hidden');
        $casts = ModelHelper::getModelProperty($model, 'casts');

        // // Get table columns
        $columns = ModelHelper::getTableColumns($tableName, $hidden);

        // // Get relationships
        $relationships = ModelHelper::getModelRelationships($reflection, $hidden);


        $properties = [];

        // Add model columns as properties
        foreach ($columns as $column) {

            $type = ModelHelper::getColumnType($tableName, $column);

            // Apply cast types if defined
            if (isset($casts[$column])) {
                $type = ModelHelper::mapCastType($casts[$column]);
            }

            $nullable = ModelHelper::isColumnNullable($tableName, $column);


            $properties[] = new self(
                name: $column,
                type: Schema::fromDataReflection($type, null, $nullable),
                required: !$nullable,
            );
        }


        // Add relationships as properties
        foreach ($relationships as $relationName => $relationData) {


            if (in_array($relationData['type'], ['belongsToMany', 'morphMany', 'hasMany', 'hasManyThrough'])) {
                $properties[] = new self(
                    name: $relationName,
                    type: Schema::fromModelCollection($relationData['models'][0], true),
                    required: false,
                );
            } elseif (in_array($relationData['type'], ['morphTo'])) {

                $properties[] = new self(
                    name: $relationName,
                    type: new Schema(
                        type: 'mixed',
                        enum: array_map(fn($model) => '@' . $model, $relationData['models']),
                        nullable: true,
                    ),

                    required: false,
                );
            } else {
                $properties[] = new self(
                    name: $relationName,
                    type: Schema::fromModel($relationData['models'][0], true),
                    required: false,
                );
            }
        }

        return self::collect(
            $properties,
            Collection::class
        );
    }


    public static function fromProperty(ReflectionProperty $reflection): self
    {
        return new self(
            name: $reflection->getName(),
            type: Schema::fromReflectionProperty($reflection),
            required: ! $reflection->getType()?->allowsNull() ?? false,
        );
    }
}
