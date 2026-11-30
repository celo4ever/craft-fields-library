<?php

namespace celo4ever\fieldslibrary\tests\Presets\Support;

/**
 * Checks a decoded JSON instance against a JSON Schema 2020-12 document, for the keyword subset
 * SchemaExporter emits: $ref (local '#/$defs/...'), anyOf, oneOf, type (string or list), enum, pattern,
 * properties, additionalProperties (false or a schema), propertyNames, minProperties, maxProperties and
 * boolean schemas. 'x-fl-*', titles, defaults and descriptions are annotations and ignored. Instances
 * are decoded with objects as \stdClass so {} and [] stay distinct.
 */
final class MiniSchemaValidator
{
    // Pre:  $root is the schema document decoded with objects as \stdClass
    // Post: the validator resolves $refs against $root
    public function __construct(private readonly \stdClass $root)
    {
    }

    // Pre:  $instance is decoded with objects as \stdClass
    // Post: returns the list of failures as '<instance path>: <reason>'; [] when $instance conforms
    public function errors(mixed $instance): array
    {
        return $this->check($this->root, $instance, '$');
    }

    // Pre:  $schema is a schema (bool or \stdClass)
    // Post: returns the failures of $instance at $at
    private function check(bool|\stdClass $schema, mixed $instance, string $at): array
    {
        if (is_bool($schema)) {
            return $schema ? [] : ["{$at}: false schema"];
        }
        $errors = [];
        if (isset($schema->{'$ref'})) {
            array_push($errors, ...$this->check($this->resolve($schema->{'$ref'}), $instance, $at));
        }
        if (isset($schema->anyOf)) {
            $passing = array_filter($schema->anyOf, fn ($s) => $this->check($s, $instance, $at) === []);
            if ($passing === []) {
                $errors[] = "{$at}: matches no anyOf branch";
            }
        }
        if (isset($schema->oneOf)) {
            $passing = array_filter($schema->oneOf, fn ($s) => $this->check($s, $instance, $at) === []);
            if (count($passing) !== 1) {
                $errors[] = "{$at}: matches " . count($passing) . ' oneOf branches';
            }
        }
        if (isset($schema->type)) {
            $types = (array) $schema->type;
            if (!in_array(self::typeOf($instance), $types, true)) {
                $errors[] = "{$at}: expected " . implode('|', $types) . ', got ' . self::typeOf($instance);

                return $errors;
            }
        }
        if (isset($schema->enum) && !in_array($instance, $schema->enum, true)) {
            $errors[] = "{$at}: " . json_encode($instance) . ' not in enum';
        }
        if (isset($schema->pattern) && is_string($instance) && preg_match('/' . str_replace('/', '\/', $schema->pattern) . '/u', $instance) !== 1) {
            $errors[] = "{$at}: does not match pattern";
        }
        if ($instance instanceof \stdClass) {
            array_push($errors, ...$this->checkObject($schema, $instance, $at));
        }

        return $errors;
    }

    // Pre:  $instance is an object
    // Post: returns the failures of the object keywords of $schema
    private function checkObject(\stdClass $schema, \stdClass $instance, string $at): array
    {
        $errors = [];
        $members = get_object_vars($instance);
        if (isset($schema->minProperties) && count($members) < $schema->minProperties) {
            $errors[] = "{$at}: fewer than {$schema->minProperties} properties";
        }
        if (isset($schema->maxProperties) && count($members) > $schema->maxProperties) {
            $errors[] = "{$at}: more than {$schema->maxProperties} properties";
        }
        $properties = isset($schema->properties) ? get_object_vars($schema->properties) : [];
        foreach ($members as $name => $value) {
            $name = (string) $name;
            if (isset($schema->propertyNames)) {
                array_push($errors, ...$this->check($schema->propertyNames, $name, "{$at}.{$name}(name)"));
            }
            if (array_key_exists($name, $properties)) {
                array_push($errors, ...$this->check($properties[$name], $value, "{$at}.{$name}"));
            } elseif (isset($schema->additionalProperties)) {
                array_push($errors, ...$this->check($schema->additionalProperties, $value, "{$at}.{$name}"));
            }
        }

        return $errors;
    }

    // Pre:  $ref is '#/$defs/<name>' or '#'
    // Post: returns the referenced schema; throws for any other reference
    private function resolve(string $ref): bool|\stdClass
    {
        if ($ref === '#') {
            return $this->root;
        }
        if (!str_starts_with($ref, '#/$defs/')) {
            throw new \InvalidArgumentException("Unsupported \$ref {$ref}");
        }
        $name = substr($ref, strlen('#/$defs/'));

        return $this->root->{'$defs'}->{$name} ?? throw new \InvalidArgumentException("Unresolved \$ref {$ref}");
    }

    // Pre:  none
    // Post: returns the JSON type name of $value
    private static function typeOf(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) => 'array',
            default => 'object',
        };
    }
}
