<?php

namespace MartinPham\OpenApiGenerator\Helpers;

use Illuminate\Support\Facades\Schema as EloquentSchema;
use ReflectionMethod;
use phpDocumentor\Reflection\DocBlockFactory;
use phpDocumentor\Reflection\Types\Compound;
use phpDocumentor\Reflection\Types\Object_;
use ReflectionClass;
use Illuminate\Support\Str;
use phpDocumentor\Reflection\DocBlock\Tags\PropertyRead;
use phpDocumentor\Reflection\DocBlock\Tags\TagWithType;
use phpDocumentor\Reflection\Types\AbstractList;
use phpDocumentor\Reflection\Types\Collection;
use phpDocumentor\Reflection\Types\This;

class ModelHelper
{
    public static function mapCastType($castType)
    {
        $mapping = [
            'integer' => 'int',
            'int' => 'int',
            'real' => 'float',
            'float' => 'float',
            'double' => 'float',
            'decimal' => 'float',
            'string' => 'string',
            'boolean' => 'bool',
            'bool' => 'bool',
            'object' => 'object',
            'array' => 'array',
            'json' => 'array',
            'collection' => 'array',
            'date' => '\\DateTime',
            'datetime' => '\\DateTime',
            'timestamp' => '\\DateTime',
        ];

        // Handle custom casts (like datetime:Y-m-d)
        if (Str::contains($castType, ':')) {
            $baseType = Str::before($castType, ':');
            return $mapping[$baseType] ?? 'mixed';
        }

        return $mapping[$castType] ?? 'mixed';
    }

    protected const typeMapping = [
        'string' => 'string',
        'text' => 'string',
        'longtext' => 'string',
        'mediumtext' => 'string',
        'varchar' => 'string',
        'char' => 'string',
        'integer' => 'int',
        'int' => 'int',
        'bigint' => 'int',
        'smallint' => 'int',
        'tinyint' => 'int',
        'decimal' => 'float',
        'double' => 'float',
        'float' => 'float',
        'boolean' => 'bool',
        'tinyint(1)' => 'bool',
        'date' => 'DateTime',
        'datetime' => 'DateTime',
        'timestamp' => 'DateTime',
        'time' => 'DateTime',
        'json' => 'array',
        'jsonb' => 'array',
    ];


    public static function getModelProperty($model, $property)
    {
        $reflection = new ReflectionClass($model);

        if ($reflection->hasProperty($property)) {
            $prop = $reflection->getProperty($property);
            $prop->setAccessible(true);
            return $prop->getValue($model) ?? [];
        }

        return [];
    }

    public static  function getTableColumns($tableName, $hidden)
    {
        return array_filter(EloquentSchema::getColumnListing($tableName), fn($column) => !in_array($column, $hidden));
    }

    public static  function getColumnType($tableName, $columnName)
    {
        $columnType = EloquentSchema::getColumnType($tableName, $columnName);
        return self::typeMapping[$columnType] ?? 'mixed';
    }




    public static  function getModelDocBlockProperties(ReflectionClass $reflection)
    {
        $doc = $reflection->getDocComment();
        if (!$doc) return [];

        $docblock = DocBlockFactory::createInstance()->create($doc);
        $tags = $docblock->getTagsByName('property-read');

        $properties = [];
        /** @var PropertyRead $tag */
        foreach ($tags as $tag) {
            $properties[$tag->getVariableName()] = $tag->getType();
        }

        return $properties;
    }
    public static  function getModelRelationships(ReflectionClass $reflection, $hidden)
    {
        $namespace = $reflection->getNamespaceName();
        $imports = ClassHelper::getClassImports($reflection);

        $relationships = [];
        $methods = $reflection->getMethods(ReflectionMethod::IS_PUBLIC);

        foreach ($methods as $method) {
            // Skip magic methods, getters, setters, etc.
            if (
                $method->isStatic() ||
                $method->getNumberOfParameters() > 0 ||
                Str::startsWith($method->getName(), ['get', 'set', 'scope', '__']) ||
                in_array($method->getName(), ['save', 'delete', 'update', 'create', 'find', 'where'])
            ) {
                continue;
            }


            $methodName = $method->getName();
            if (in_array($methodName, $hidden)) {
                continue; // Skip hidden columns
            }

            $returnType = $method->getReturnType();

            $relationshipType = self::getRelationshipType($returnType);


            // Check if it's a relationship
            if ($relationshipType !== 'unknown') {
                try {

                    $doc = $reflection->getMethod($methodName)->getDocComment();
                    $docblock = DocBlockFactory::createInstance()->create($doc);
                    $returns = $docblock->getTagsByName('return');

                    $relatedModelNames = [];



                    /** @var TagWithType $return */
                    foreach ($returns as $return) {
                        /** @var AbstractList $tagType */
                        $tagType = $return->getType();
                        $valueType = $tagType->getValueType();

                        if ($valueType instanceof This) {
                            $valueType = $tagType->getKeyType();
                        }


                        if ($valueType instanceof Compound) {
                            $relatedModelNames = [];
                            foreach ($valueType as $type) {
                                if ($type instanceof Object_) {
                                    $relatedModelNames[] = (string) $type->getFqsen();
                                }
                            }
                        } else if ($valueType instanceof Object_) {
                            $relatedModelNames = [(string) $valueType->getFqsen()];
                        } else if ($valueType instanceof Collection) {
                            $destValueType = $valueType->getValueType();
                            if ($destValueType instanceof Object_) {
                                $relatedModelNames[] = (string) $destValueType->getFqsen();
                            }
                        }
                    }

                    $relatedModelNames = array_map(function ($name) use ($namespace, $imports) {
                        if (class_exists($name)) {
                            return $name;
                        }
                        $parts = explode("\\", $name);
                        $name = end($parts);
                        if (isset($imports[$name])) {
                            return $imports[$name];
                        }

                        return $namespace . '\\' . $name;
                    }, $relatedModelNames);


                    $relationships[$methodName] = [
                        'type' => $relationshipType,
                        'models' => $relatedModelNames,
                    ];
                } catch (\Error $e) {
                }
            }
        }

        return $relationships;
    }

    public static  function getRelationshipType($className)
    {

        switch ($className) {
            case 'Illuminate\Database\Eloquent\Relations\HasOne':
                return 'hasOne';
            case 'Illuminate\Database\Eloquent\Relations\HasMany':
                return 'hasMany';
            case 'Illuminate\Database\Eloquent\Relations\BelongsTo':
                return 'belongsTo';
            case 'Illuminate\Database\Eloquent\Relations\BelongsToMany':
                return 'belongsToMany';
            case 'Illuminate\Database\Eloquent\Relations\HasOneThrough':
                return 'hasOneThrough';
            case 'Illuminate\Database\Eloquent\Relations\HasManyThrough':
                return 'hasManyThrough';
            case 'Illuminate\Database\Eloquent\Relations\MorphTo':
                return 'morphTo';
            case 'Illuminate\Database\Eloquent\Relations\MorphOne':
                return 'morphOne';
            case 'Illuminate\Database\Eloquent\Relations\MorphMany':
                return 'morphMany';
            default:
                return 'unknown';
        }
    }


    public static  function isColumnNullable($tableName, $columnName)
    {
        try {
            $connection = EloquentSchema::getConnection();
            $schemaBuilder = $connection->getSchemaBuilder();

            // Get column information using Laravel's schema builder
            $columns = $schemaBuilder->getColumns($tableName);

            foreach ($columns as $column) {
                if ($column['name'] === $columnName) {
                    return $column['nullable'] ?? true;
                }
            }

            return true;
        } catch (\Exception $e) {
            return true; // Default to nullable if we can't determine
        }
    }
}
