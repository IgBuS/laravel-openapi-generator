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
use phpDocumentor\Reflection\DocBlockFactory;
use phpDocumentor\Reflection\Types\Array_;
use phpDocumentor\Reflection\Types\Compound;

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
            throw new RuntimeException("Class $class does not extend LaravelData");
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
        $classProperties = ModelHelper::getModelDocBlockProperties($reflection);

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

            if ($type === 'array') {
                if (isset($classProperties[$column])) {
                    $classProperty = $classProperties[$column];

                    if ($classProperty instanceof Compound) {
                        foreach ($classProperty as $ctype) {
                            if ($ctype instanceof Array_) {
                                $type = (string) $ctype->getValueType();
                                break;
                            }
                        }
                    } else if ($classProperty instanceof Array_) {
                        $type = (string) $classProperty->getValueType();
                    }
                }
            } else if ($type === 'mixed') {
                if (isset($classProperties[$column])) {
                    $classProperty = $classProperties[$column];

                    $type = (string) $classProperty;
                }
            }

            $properties[] = new self(
                name: $column,
                type: Schema::fromDataReflection($type, null, $nullable),
                required: !$nullable,
            );
        }


        // Add relationships as properties
        foreach ($relationships as $relationName => $relationData) {
            if (in_array($relationData['type'], ['morphTo'])) {
                $models = array_filter($relationData['models'], fn($model) => class_exists($model));

                if (count($models) > 0) {
                    $properties[] = new self(
                        name: $relationName,
                        type: new Schema(
                            type: 'mixed',
                            enum: array_map(fn($model) => '@' . $model, array_filter($relationData['models'], fn($model) => class_exists($model))),
                            nullable: true,
                        ),

                        required: false,
                    );
                }
            } else if (count($relationData['models']) > 0) {
                if (in_array($relationData['type'], ['belongsToMany', 'morphMany', 'hasMany', 'hasManyThrough'])) {
                    if (class_exists($relationData['models'][0])) {
                        $properties[] = new self(
                            name: $relationName,
                            type: Schema::fromModelCollection($relationData['models'][0], true),
                            required: false,
                        );
                    }
                } else {
                    if (class_exists($relationData['models'][0])) {
                        $properties[] = new self(
                            name: $relationName,
                            type: Schema::fromModel($relationData['models'][0], true),
                            required: false,
                        );
                    }
                }
            } else {
                continue;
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
