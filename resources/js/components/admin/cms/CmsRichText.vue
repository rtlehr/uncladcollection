<script setup lang="ts">
import { EditorContent, useEditor } from '@tiptap/vue-3';
import Underline from '@tiptap/extension-underline';
import Highlight from '@tiptap/extension-highlight';
import Link from '@tiptap/extension-link';
import Image from '@tiptap/extension-image';
import TextAlign from '@tiptap/extension-text-align';
import StarterKit from '@tiptap/starter-kit';
import { watch } from 'vue';
const props = withDefaults(defineProps<{ modelValue: string; readonly?: boolean }>(), { readonly: false });
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const editor = useEditor({
    extensions: [StarterKit.configure({ link: false, underline: false }), Underline, Highlight, Link.configure({openOnClick: props.readonly, HTMLAttributes:{rel:'noopener noreferrer'}}), Image.configure({allowBase64:false,HTMLAttributes:{loading:'lazy',referrerpolicy:'no-referrer'}}), TextAlign.configure({types:['heading','paragraph']})],
    content: props.modelValue,
    editable: !props.readonly,
    onUpdate: ({ editor }) => emit('update:modelValue', editor.getHTML()),
});
watch(() => props.modelValue, value => {
    if (editor.value && editor.value.getHTML() !== value) editor.value.commands.setContent(value, { emitUpdate: false });
});
</script>
<template>
    <div class="min-w-0 break-words" :class="readonly ? '' : 'rounded border p-2'">
        <div v-if="!readonly && editor" class="mb-2 flex flex-wrap gap-1 border-b pb-2">
            <button type="button" class="rounded border px-2 py-1 font-bold" @click="editor.chain().focus().toggleBold().run()">B</button>
            <button type="button" class="rounded border px-2 py-1 italic" @click="editor.chain().focus().toggleItalic().run()">I</button>
            <button type="button" class="rounded border px-2 py-1 text-xs" @click="editor.chain().focus().toggleBulletList().run()">Bullets</button>
            <button type="button" class="rounded border px-2 py-1 text-xs" @click="editor.chain().focus().toggleOrderedList().run()">Numbered</button>
            <button type="button" class="rounded border px-2 py-1 text-xs" @click="editor.chain().focus().toggleHeading({level:2}).run()">H2</button>
        </div>
        <EditorContent :editor="editor" class="cms-rich-text text-sm" :class="readonly ? '' : 'min-h-24'" />
    </div>
</template>
<style scoped>
.cms-rich-text :deep(.tiptap) { min-height: inherit; overflow-wrap: anywhere; }
.cms-rich-text :deep(ul) { list-style: disc; padding-left: 1.5rem; }
.cms-rich-text :deep(ol) { list-style: decimal; padding-left: 1.5rem; }
.cms-rich-text :deep(h1) { font-size: 1.7em; font-weight: 700; }
.cms-rich-text :deep(h2) { font-size: 1.4em; font-weight: 600; }
.cms-rich-text :deep(h3) { font-size: 1.2em; font-weight: 600; }
.cms-rich-text :deep(a) { text-decoration: underline; }
.cms-rich-text :deep(pre) { max-width: 100%; overflow-x: auto; }
.cms-rich-text :deep(img) { max-width: 100%; height:auto; }
.cms-rich-text :deep(blockquote) { border-inline-start: 3px solid currentColor; padding-inline-start: 1em; }
.cms-rich-text :deep(p) { margin-block: .4em; }
</style>
