<?php

declare(strict_types=1);

namespace App\Extraction\Schema;

use App\Extraction\Support\Values;
use InvalidArgumentException;

/**
 * Everything the code needs to know about one document type's fields: the
 * scalar fields and row collections with the kind of each value, which of
 * them must be read, and how rows are matched in the eval. The single
 * registry: validators, disagreements, the eval and the CSV all read it.
 */
final readonly class Shape
{
    /** @var list<string> top-level scalar fields */
    public array $fields;

    /** @var array<string, list<string>> collection => its columns */
    public array $collections;

    /**
     * @param  array<string, ValueKind>  $fieldKinds  top-level field => kind
     * @param  array<string, array<string, ValueKind>>  $collectionKinds  collection => column => kind
     * @param  list<string>  $required  fields (or collections) that must be read
     * @param  array<string, string>  $matchOn  collection => the column eval rows are matched on
     */
    public function __construct(
        private array $fieldKinds,
        private array $collectionKinds,
        public array $required,
        private array $matchOn,
    ) {
        $this->fields = array_keys($fieldKinds);
        $this->collections = array_map(array_keys(...), $collectionKinds);

        foreach ($matchOn as $collection => $column) {
            if (! isset($collectionKinds[$collection][$column])) {
                throw new InvalidArgumentException("Rows of [{$collection}] cannot be matched on unknown column [{$column}]");
            }
        }
    }

    /**
     * The kind of a field ("total") or a cell ("lines.2.unit_price").
     */
    public function kind(string $path): ValueKind
    {
        $parts = explode('.', $path);
        $kind = count($parts) === 3
            ? $this->collectionKinds[$parts[0]][$parts[2]] ?? null
            : $this->fieldKinds[$path] ?? null;

        return $kind ?? throw new InvalidArgumentException("Unknown field [{$path}]");
    }

    /**
     * A known field ("total"), cell ("lines.3.unit_price") or collection ("lines").
     */
    public function has(string $path): bool
    {
        if (isset($this->fieldKinds[$path]) || isset($this->collectionKinds[$path])) {
            return true;
        }

        return preg_match('/^([a-z_]+)\.(\d{1,4})\.([a-z_]+)$/', $path, $m) === 1
            && isset($this->collectionKinds[$m[1]][$m[3]]);
    }

    /**
     * The column the eval matches rows of a collection on; null: by position only.
     */
    public function matchKey(string $collection): ?string
    {
        return $this->matchOn[$collection] ?? null;
    }

    /**
     * Every leaf of a document as path => value: "total", "lines.0.quantity".
     *
     * @param  array<mixed>  $document
     * @return array<string, mixed>
     */
    public function flatten(array $document): array
    {
        $flat = [];
        foreach ($this->fields as $field) {
            $flat[$field] = $document[$field] ?? null;
        }
        foreach ($this->collections as $collection => $columns) {
            foreach (Values::rows($document, $collection) as $i => $row) {
                foreach ($columns as $column) {
                    $flat["{$collection}.{$i}.{$column}"] = $row[$column] ?? null;
                }
            }
        }

        return $flat;
    }

    public function isRequired(string $path): bool
    {
        return in_array($path, $this->required, true);
    }

    /**
     * An empty document of this shape, for filling in by hand.
     *
     * @return array<string, mixed>
     */
    public function blank(): array
    {
        $document = array_fill_keys($this->fields, null);
        foreach (array_keys($this->collections) as $collection) {
            $document[$collection] = [];
        }
        $document['unreadable_fields'] = [];

        return $document;
    }
}
