<?php

namespace MartinPham\OpenApiGenerator\Helpers;

use ReflectionClass;

class ClassHelper {
    public static function getClassImports(ReflectionClass $reflection): array
    {
        $filename = $reflection->getFileName();
        if (!$filename || !file_exists($filename)) {
            return [];
        }

        $contents = file_get_contents($filename);

        // Only parse up to the class/interface/trait definition
        $classPos = strpos($contents, 'class');
        if ($classPos === false) {
            $classPos = strpos($contents, 'interface');
        }
        if ($classPos === false) {
            $classPos = strpos($contents, 'trait');
        }
        if ($classPos === false) {
            $classPos = strlen($contents); // fallback
        }

        $head = substr($contents, 0, $classPos);

        // Normalize use statements (collapse multi-line use blocks)
        $head = preg_replace('/\s*\\\s*\n\s*/', '\\', $head); // Join split namespaces
        $head = preg_replace('/use\s+([^;]+);/mi', 'use $1;', $head); // Clean spacing
        $head = preg_replace('/\s+/', ' ', $head); // Remove excessive whitespace

        preg_match_all('/use\s+([^;]+);/', $head, $matches);

        $mapped = [];

        foreach ($matches[1] as $importBlock) {
            // Split by commas not in braces
            $parts = preg_split('/,(?![^{]*})/', $importBlock);
            foreach ($parts as $part) {
                $part = trim($part);

                // Grouped import: use Foo\Bar\{Baz, Qux as Alias};
                if (preg_match('/^(.+?)\\\{(.+)}$/', $part, $groupMatch)) {
                    $base = trim($groupMatch[1], '\\');
                    $classes = explode(',', $groupMatch[2]);
                    foreach ($classes as $class) {
                        $class = trim($class);
                        if (stripos($class, ' as ') !== false) {
                            [$original, $alias] = preg_split('/\s+as\s+/i', $class);
                            $mapped[trim($alias)] = $base . '\\' . trim($original);
                        } else {
                            $mapped[$class] = $base . '\\' . $class;
                        }
                    }
                }
                // Aliased import
                elseif (stripos($part, ' as ') !== false) {
                    [$fqcn, $alias] = preg_split('/\s+as\s+/i', $part);
                    $mapped[trim($alias)] = trim($fqcn);
                }
                // Simple import
                else {
                    $fqcn = trim($part);
                    $segments = explode('\\', $fqcn);
                    $classname = end($segments);
                    $mapped[$classname] = $fqcn;
                }
            }
        }

        return $mapped;
    }
}
