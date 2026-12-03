<script setup lang="ts">
import { Button } from '@lunarphp/panel';
import BlockFields from '../BlockFields.vue';
import type { BlockField } from './types';

type Row = Record<string, unknown>;

const props = defineProps<{
    field: BlockField;
    modelValue?: unknown;
    invalid?: boolean;
    errors?: Record<string, string>;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: Row[]] }>();

const rows = (): Row[] => (Array.isArray(props.modelValue) ? (props.modelValue as Row[]) : []);

const add = (): void => {
    emit('update:modelValue', [...rows(), structuredClone({ ...(props.field.rowDefaults ?? {}) })]);
};

const remove = (index: number): void => {
    emit('update:modelValue', rows().filter((_, i) => i !== index));
};

const move = (index: number, by: number): void => {
    const next = [...rows()];
    const target = index + by;

    if (target < 0 || target >= next.length) {
        return;
    }

    [next[index], next[target]] = [next[target], next[index]];
    emit('update:modelValue', next);
};

// Errors arrive keyed `{field}.{row}.{sub}` relative to the block; hand each row its own slice.
const rowErrors = (index: number): Record<string, string> => {
    const prefix = `${props.field.key}.${index}.`;

    return Object.fromEntries(
        Object.entries(props.errors ?? {})
            .filter(([key]) => key.startsWith(prefix))
            .map(([key, value]) => [key.slice(prefix.length), value]),
    );
};
</script>

<template>
    <div class="space-y-2" data-testid="repeater">
        <p v-if="!rows().length" class="text-[12px] text-ink-400">No items yet.</p>

        <div v-for="(row, index) in rows()" :key="index" class="rounded-md border border-line p-2.5" data-testid="repeater-row">
            <div class="flex items-center gap-2 mb-2">
                <span class="text-[11px] uppercase tracking-wide text-ink-400">#{{ index + 1 }}</span>
                <span class="flex-1" />
                <button type="button" class="text-[12px] text-ink-500 hover:text-ink-900" aria-label="Move up" @click="move(index, -1)">↑</button>
                <button type="button" class="text-[12px] text-ink-500 hover:text-ink-900" aria-label="Move down" @click="move(index, 1)">↓</button>
                <button type="button" class="text-[12px] text-ink-500 hover:text-danger" aria-label="Remove item" @click="remove(index)">Remove</button>
            </div>
            <BlockFields :fields="field.fields ?? []" :data="row" :errors="rowErrors(index)" />
        </div>

        <Button icon="plus" data-testid="repeater-add" @click="add">Add {{ field.label.toLowerCase() }}</Button>
    </div>
</template>
