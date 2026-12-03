<?php

namespace LunarContentPages\Fields;

/**
 * An ordered list of rows, each row holding the same set of sub-fields.
 * Nests: a sub-field may itself be a Repeater.
 */
class Repeater extends Field
{
    /**
     * @var array<int, Field>
     */
    protected array $fields = [];

    protected ?int $min = null;

    protected ?int $max = null;

    /**
     * @param  array<int, Field>  $fields
     */
    public function fields(array $fields): static
    {
        $this->fields = $fields;

        return $this;
    }

    public function min(int $min): static
    {
        $this->min = $min;

        return $this;
    }

    public function max(int $max): static
    {
        $this->max = $max;

        return $this;
    }

    public function type(): string
    {
        return 'repeater';
    }

    public function baseRules(): array
    {
        return [
            'array',
            ...($this->min === null ? [] : ["min:{$this->min}"]),
            ...($this->max === null ? [] : ["max:{$this->max}"]),
        ];
    }

    public function fallbackDefault(): mixed
    {
        return [];
    }

    /**
     * @return array<int, Field>
     */
    public function subFields(): array
    {
        return $this->fields;
    }

    /**
     * Rules for the list itself plus every sub-field of every row (`key.*.sub`).
     *
     * @return array<string, array<int, mixed>>
     */
    public function ruleSet(): array
    {
        $rules = [$this->key => $this->validationRules()];

        foreach ($this->fields as $field) {
            foreach ($field->ruleSet() as $subKey => $subRules) {
                $rules["{$this->key}.*.{$subKey}"] = $subRules;
            }
        }

        return $rules;
    }

    public function mediaIds(mixed $value): array
    {
        $ids = [];

        foreach ((array) $value as $row) {
            foreach ($this->fields as $field) {
                array_push($ids, ...$field->mediaIds(((array) $row)[$field->key()] ?? null));
            }
        }

        return $ids;
    }

    /**
     * The empty value of one row.
     *
     * @return array<string, mixed>
     */
    public function rowDefaults(): array
    {
        return collect($this->fields)
            ->mapWithKeys(fn (Field $field) => [$field->key() => $field->defaultValue()])
            ->all();
    }

    public function toSchema(): array
    {
        $schema = parent::toSchema();
        $schema['fields'] = array_map(fn (Field $field) => $field->toSchema(), $this->fields);
        $schema['rowDefaults'] = $this->rowDefaults();

        return $schema;
    }
}
