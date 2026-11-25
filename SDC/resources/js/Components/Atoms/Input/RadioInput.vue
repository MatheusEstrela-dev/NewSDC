<template>
  <label
    :class="[
      'flex items-center gap-2 cursor-pointer group',
      disabled ? 'opacity-50 cursor-not-allowed' : ''
    ]"
  >
    <input
      type="radio"
      :name="name"
      :value="value"
      :checked="modelValue === value"
      :disabled="disabled"
      :required="required"
      class="w-4 h-4 text-emerald-600 bg-white border-slate-300 dark:bg-slate-900/50 dark:border-slate-600 dark:checked:bg-emerald-600 dark:checked:border-transparent focus:ring-emerald-500 focus:ring-2 focus:ring-offset-0 dark:focus:ring-offset-slate-900"
      @change="$emit('update:modelValue', value)"
    />
    <span
      :class="[
        'text-sm transition-colors',
        modelValue === value
          ? 'text-slate-900 font-medium dark:text-slate-200'
          : 'text-slate-600 group-hover:text-slate-800 dark:text-slate-400 dark:group-hover:text-slate-300'
      ]"
    >
      {{ label }}
    </span>
  </label>
</template>

<script setup>
defineProps({
  modelValue: {
    type: [String, Number, Boolean],
    default: null,
  },
  value: {
    type: [String, Number, Boolean],
    required: true,
  },
  name: {
    type: String,
    required: true,
  },
  label: {
    type: String,
    default: '',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  required: {
    type: Boolean,
    default: false,
  },
});

defineEmits(['update:modelValue']);
</script>
