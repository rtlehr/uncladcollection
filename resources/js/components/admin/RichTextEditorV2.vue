<script setup lang="ts">
import {
    AlignCenter,
    AlignLeft,
    AlignRight,
    Bold,
    Boxes,
    Code,
    Heading1,
    Heading2,
    Heading3,
    Highlighter,
    ImageIcon,
    Settings2,
    Images,
    Italic,
    LinkIcon,
    List,
    ListOrdered,
    Pilcrow,
    Quote,
    Redo2,
    RemoveFormatting,
    Strikethrough,
    Trash2,
    UnderlineIcon,
    Undo2,
    WrapText,
} from '@lucide/vue';
import { Node, mergeAttributes } from '@tiptap/core';
import Highlight from '@tiptap/extension-highlight';
import Image from '@tiptap/extension-image';
import Link from '@tiptap/extension-link';
import TextAlign from '@tiptap/extension-text-align';
import Underline from '@tiptap/extension-underline';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { computed, ref, watch } from 'vue';
import type { Editor } from '@tiptap/core';
import AiAssistButton from '@/components/ai/AiAssistButton.vue';
import { DOMSerializer, type Mark } from '@tiptap/pm/model';
import { useFieldAssistance } from '@/composables/useFieldAssistance';


import BlogArticleImageDialog from '@/components/admin/BlogArticleImageDialog.vue';
import BlogLibraryImageEditorDialog from '@/components/admin/BlogLibraryImageEditorDialog.vue';
import BlogMediaPropertiesDialog from '@/components/admin/BlogMediaPropertiesDialog.vue';
import type {BlogMediaProperties} from '@/components/admin/BlogMediaPropertiesDialog.vue';
import type {LibraryImage} from '@/components/admin/ImagePickerDialog.vue';
import ImagePickerDialog from '@/components/admin/ImagePickerDialog.vue';
import type {SmartAssetCardInsert} from '@/components/admin/SmartAssetCardDialog.vue';
import SmartAssetCardDialog from '@/components/admin/SmartAssetCardDialog.vue';
import CmsImageField from '@/components/admin/cms/CmsImageField.vue';
import { Button } from '@/components/ui/button';
import type { UploadedBlogArticleImage } from '@/lib/blogArticleImageUpload';

const props = defineProps<{ modelValue: string; cms?: boolean; emailMode?: boolean; productMode?: boolean; canUseAssetLibrary?: boolean; aiAssist?: boolean; aiField?: string; aiMaxLength?: number; aiDisabled?: boolean }>();

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const cmsImageOpen = ref(false);
const cmsImage = ref('');
const cmsAlt = ref('');
function insertCmsImage() {
    if (!editor.value || !/^(https:\/\/[^\s\\]+|\/(?!\/)[^\s\\]*)$/i.test(cmsImage.value)) return;
    editor.value.chain().focus().setImage({src:cmsImage.value,alt:cmsAlt.value}).run();
    cmsImageOpen.value=false; cmsImage.value=''; cmsAlt.value='';
}
const codeView = ref(false);
const htmlCode = ref(props.modelValue ?? '');
const sourceTextarea = ref<HTMLTextAreaElement | null>(null);
const isTemplateUrl = (value: string) => /^\{\{\s*[a-zA-Z0-9_.-]+\s*\}\}$/.test(value);
const emailSourceWarning = ref('');
function canRepresentEmailVariables(ed: Editor, source: string): boolean {
    const variables = (html: string) => Array.from(html.matchAll(/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/g), match => match[1]).sort();
    const valid = JSON.stringify(variables(source)) === JSON.stringify(variables(ed.getHTML()));
    emailSourceWarning.value = valid ? '' : 'Visual mode cannot preserve every template variable in this HTML. Continue editing in HTML source.';
    return valid;
}
const selectedImage = ref(false);
const selectedImageSrc = ref<string | null>(null);
const libraryOpen = ref(false);
const libraryEditorOpen = ref(false);
const selectedLibraryImage = ref<LibraryImage | null>(null);
const mediaPropertiesOpen = ref(false);
const assetCardDialogOpen = ref(false);
const mediaPropertiesInitial = ref<BlogMediaProperties>({
    alt: '',
    caption: '',
    credit: '',
    photographer: '',
    assetTitle: '',
    publicUrl: '',
    showLicenseLink: false,
    clickToEnlarge: false,
    borderStyle: 'none',
    shadowStyle: 'none',
    roundedStyle: 'small',
    spacingStyle: 'normal',
});


const SmartAssetCard = Node.create({
    name: 'smartAssetCard',
    group: 'block',
    atom: true,
    selectable: true,
    draggable: true,

    addAttributes() {
        return {
            assetId: { default: null },
            assetSlug: { default: null },
            layout: { default: 'standard' },
            heading: { default: '' },
            description: { default: '' },
        };
    },

    parseHTML() {
        return [{ tag: 'div[data-smart-asset-card]' }];
    },

    renderHTML({ HTMLAttributes }) {
        const layout = HTMLAttributes.layout ?? 'standard';
        const heading = HTMLAttributes.heading ?? 'Marketplace Asset';
        const description = HTMLAttributes.description
            ?? 'Live pricing, formats, and licensing details appear when published.';

        return [
            'div',
            mergeAttributes(
                {
                    'data-smart-asset-card': 'true',
                    'data-asset-id': HTMLAttributes.assetId,
                    'data-asset-slug': HTMLAttributes.assetSlug,
                    'data-layout': layout,
                    'data-heading': heading,
                    'data-description': description,
                    class: `uc-smart-asset-card-placeholder uc-smart-asset-card-${layout}`,
                },
            ),
            [
                'div',
                { class: 'uc-smart-asset-card-placeholder-toolbar' },
                [
                    'span',
                    { class: 'uc-smart-asset-card-placeholder-label' },
                    'Smart Asset Card',
                ],
                [
                    'span',
                    { class: 'uc-smart-asset-card-placeholder-layout' },
                    layout,
                ],
            ],
            [
                'div',
                { class: 'uc-smart-asset-card-placeholder-content' },
                [
                    'div',
                    { class: 'uc-smart-asset-card-placeholder-media' },
                    ['span', { class: 'uc-smart-asset-card-placeholder-media-badge' }, 'Live asset'],
                    ['span', { class: 'uc-smart-asset-card-placeholder-media-icon' }, 'UC'],
                ],
                [
                    'div',
                    { class: 'uc-smart-asset-card-placeholder-copy' },
                    ['span', { class: 'uc-smart-asset-card-placeholder-eyebrow' }, 'Marketplace preview'],
                    ['strong', {}, heading],
                    ['p', {}, description],
                    [
                        'div',
                        { class: 'uc-smart-asset-card-placeholder-chips' },
                        ['span', {}, 'Formats'],
                        ['span', {}, 'Licenses'],
                        ['span', {}, 'Live price'],
                    ],
                    [
                        'div',
                        { class: 'uc-smart-asset-card-placeholder-footer' },
                        ['span', {}, `Asset: ${HTMLAttributes.assetSlug ?? 'selected asset'}`],
                        ['b', {}, 'View Asset →'],
                    ],
                ],
            ],
        ];
    },
});

const BlogImage = Image.extend({
    addAttributes() {
        return {
            ...this.parent?.(),

            class: {
                default: 'blog-image-center blog-image-large',
                parseHTML: (element) => element.getAttribute('class'),
                renderHTML: (attributes) => ({
                    class: attributes.class,
                }),
            },

            alt: {
                default: null,
                parseHTML: (element) => element.getAttribute('alt'),
                renderHTML: (attributes) => ({
                    alt: attributes.alt,
                }),
            },

            imageId: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-image-id'),
                renderHTML: (attributes) =>
                    attributes.imageId
                        ? { 'data-image-id': attributes.imageId }
                        : {},
            },

            imageSlug: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-image-slug'),
                renderHTML: (attributes) =>
                    attributes.imageSlug
                        ? { 'data-image-slug': attributes.imageSlug }
                        : {},
            },

            photographer: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-photographer'),
                renderHTML: (attributes) =>
                    attributes.photographer
                        ? { 'data-photographer': attributes.photographer }
                        : {},
            },

            publicUrl: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-public-url'),
                renderHTML: (attributes) =>
                    attributes.publicUrl
                        ? { 'data-public-url': attributes.publicUrl }
                        : {},
            },

            caption: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-caption'),
                renderHTML: (attributes) =>
                    attributes.caption
                        ? { 'data-caption': attributes.caption }
                        : {},
            },

            credit: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-credit'),
                renderHTML: (attributes) =>
                    attributes.credit
                        ? { 'data-credit': attributes.credit }
                        : {},
            },

            assetTitle: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-asset-title'),
                renderHTML: (attributes) =>
                    attributes.assetTitle
                        ? { 'data-asset-title': attributes.assetTitle }
                        : {},
            },

            showLicenseLink: {
                default: false,
                parseHTML: (element) =>
                    element.getAttribute('data-show-license-link') === 'true',
                renderHTML: (attributes) =>
                    attributes.showLicenseLink
                        ? { 'data-show-license-link': 'true' }
                        : {},
            },

            clickToEnlarge: {
                default: false,
                parseHTML: (element) =>
                    element.getAttribute('data-click-to-enlarge') === 'true',
                renderHTML: (attributes) =>
                    attributes.clickToEnlarge
                        ? { 'data-click-to-enlarge': 'true' }
                        : {},
            },

            borderStyle: {
                default: 'none',
                parseHTML: (element) =>
                    element.getAttribute('data-border-style') ?? 'none',
                renderHTML: (attributes) => ({
                    'data-border-style': attributes.borderStyle,
                }),
            },

            shadowStyle: {
                default: 'none',
                parseHTML: (element) =>
                    element.getAttribute('data-shadow-style') ?? 'none',
                renderHTML: (attributes) => ({
                    'data-shadow-style': attributes.shadowStyle,
                }),
            },

            roundedStyle: {
                default: 'small',
                parseHTML: (element) =>
                    element.getAttribute('data-rounded-style') ?? 'small',
                renderHTML: (attributes) => ({
                    'data-rounded-style': attributes.roundedStyle,
                }),
            },

            spacingStyle: {
                default: 'normal',
                parseHTML: (element) =>
                    element.getAttribute('data-spacing-style') ?? 'normal',
                renderHTML: (attributes) => ({
                    'data-spacing-style': attributes.spacingStyle,
                }),
            },
        };
    },
});

// Only replace a single contiguous run of formatted text, or draft into an empty editor.
// Never replace embedded media, links with distinct marks, or an entire mixed-format document.
const aiTarget = ref<{ from: number; to: number; text: string; key: string; empty: boolean } | null>(null);
const aiError = ref('');
const aiAvailable = useFieldAssistance();
function syncAiTarget(ed: Editor) {
    if (!props.aiAssist) return;
    const { doc, selection } = ed.state;
    let { from, to } = selection;
    if (doc.childCount === 1 && doc.firstChild?.type.name === 'paragraph' && doc.firstChild.content.size === 0) {
        aiTarget.value = { from: 1, to: 1, text: '', key: ed.getHTML() + ':empty', empty: true };
        return;
    }
    // A single text-only paragraph can be assisted without selecting it.
    if (selection.empty && doc.childCount === 1 && doc.firstChild?.isTextblock && doc.firstChild.childCount === 1 && doc.firstChild.firstChild?.isText) {
        from = 1;
        to = doc.firstChild.nodeSize - 1;
    }
    if (from === to || !doc.resolve(from).sameParent(doc.resolve(to))) { aiTarget.value = null; return; }
    let textNodes = 0;
    let hasAtom = false;
    doc.nodesBetween(from, to, node => {
        if (node.isText) textNodes++;
        else if (node.isInline || node.isAtom) hasAtom = true;
    });
    if (textNodes !== 1 || hasAtom) { aiTarget.value = null; return; }
    const text = doc.textBetween(from, to);
    aiTarget.value = text.trim() ? { from, to, text, key: ed.getHTML() + ':' + from + ':' + to, empty: false } : null;
}
function applyAiText(text: string) {
    const ed = editor.value;
    const target = aiTarget.value;
    if (!ed || !target || !aiAvailable.value || codeView.value || props.aiDisabled || !text.trim()) return;
    const key = ed.getHTML() + (target.empty ? ':empty' : ':' + target.from + ':' + target.to);
    if (key !== target.key) { aiError.value = 'The editor changed. Select the passage again.'; return; }
    aiError.value = '';
    const { state } = ed;
    // Insert text as document nodes, never interpret model output as HTML.
    const tr = state.tr;
    if (target.empty) {
        const paragraphs = text.split(/\r?\n/).map(line => state.schema.nodes.paragraph.create(null, line ? state.schema.text(line) : undefined));
        tr.replaceWith(0, state.doc.content.size, paragraphs);
    } else {
        if (/[\r\n]/.test(text)) return;
        let marks: readonly Mark[] = [];
        state.doc.nodesBetween(target.from, target.to, node => { if (node.isText) marks = node.marks; });
        tr.replaceWith(target.from, target.to, state.schema.text(text, marks));
    }
    if (props.aiMaxLength !== undefined) {
        const container = document.createElement('div');
        container.appendChild(DOMSerializer.fromSchema(state.schema).serializeFragment(tr.doc.content));
        if (container.innerHTML.length > props.aiMaxLength) { aiError.value = 'The suggestion would exceed the editor character limit. Generate a shorter suggestion.'; return; }
    }
    ed.view.dispatch(tr);
}

const editor = useEditor({
    content: props.modelValue,
    extensions: [
        StarterKit.configure({
            link: false,
            underline: false,
            ...(props.emailMode ? { codeBlock: false as const } : {}),
        }),
        Underline,
        ...(props.emailMode ? [] : [Highlight, (props.cms ? Image : BlogImage).configure({
            inline: false,
            allowBase64: false,
        })]),
        ...(props.cms || props.emailMode ? [] : [SmartAssetCard]),
        Link.configure({
            openOnClick: false,
            ...(props.emailMode ? {
                autolink: false,
                linkOnPaste: false,
                HTMLAttributes: { target: null, rel: null, class: null },
                // Email links often contain a complete URL placeholder rather than a literal URL.
                isAllowedUri: (url: string, context: { defaultValidate: (value: string) => boolean }) => (!props.productMode && isTemplateUrl(url)) || context.defaultValidate(url),
            } : {}),
        }),
        TextAlign.configure({
            types: ['heading', 'paragraph'],
        }),
    ],
    editorProps: {
        attributes: {
            class: `blog-content prose prose-neutral dark:prose-invert max-w-none ${props.emailMode ? 'min-h-[288px] px-4 py-4' : 'min-h-[520px] px-8 py-8'} rounded-b-md bg-background text-base leading-7 focus:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset`,
            role: 'textbox',
            'aria-multiline': 'true',
            'aria-label': props.productMode ? 'Product description editor' : props.emailMode ? 'Email HTML body editor' : 'Blog post content editor',
        },

        handleClickOn(view, pos, node) {
            if (node.type.name !== 'image') {
                selectedImage.value = false;
                selectedImageSrc.value = null;

                return false;
            }

            selectedImage.value = true;
            selectedImageSrc.value = node.attrs.src;

            return false;
        },

        handleClick(view, pos, event) {
            const target = event.target as HTMLElement;

            if (target.tagName !== 'IMG') {
                selectedImage.value = false;
                selectedImageSrc.value = null;
            }

            return false;
        },
    },
    onCreate: ({ editor }) => {
        syncAiTarget(editor);
        if (props.emailMode && !canRepresentEmailVariables(editor, props.modelValue)) codeView.value = true;
    },
    onTransaction: ({ editor }) => syncAiTarget(editor),
    onUpdate: ({ editor }) => {
        const html = editor.getHTML();
        htmlCode.value = html;
        emit('update:modelValue', html);
    },
});

const wordCount = computed(() => {
    if (!editor.value) {
return 0;
}

    return editor.value
        .getText()
        .trim()
        .split(/\s+/)
        .filter(Boolean).length;
});

const characterCount = computed(() => editor.value?.getText().length ?? 0);

const readingTime = computed(() => Math.max(1, Math.ceil(wordCount.value / 220)));

watch(
    () => props.modelValue,
    (value) => {
        if (!editor.value) {
return;
}

        if (editor.value.getHTML() !== value && !(props.emailMode && codeView.value)) {
            editor.value.commands.setContent(value || '', { emitUpdate: false });
            if (props.emailMode && !canRepresentEmailVariables(editor.value, value || '')) codeView.value = true;
        }

        htmlCode.value = value || '';
    }
);

function emitEditorHtml() {
    if (!editor.value) {
return;
}

    const html = editor.value.getHTML();
    htmlCode.value = html;
    emit('update:modelValue', html);
}

function toggleCodeView() {
    if (!editor.value) {
return;
}

    if (!codeView.value) {
        htmlCode.value = props.emailMode ? props.modelValue : editor.value.getHTML();
        codeView.value = true;

        return;
    }

    editor.value.commands.setContent(htmlCode.value || '', { emitUpdate: false });
    if (props.emailMode && !canRepresentEmailVariables(editor.value, htmlCode.value)) return;
    emit('update:modelValue', htmlCode.value || '');
    codeView.value = false;
}

function updateCode(value: string) {
    htmlCode.value = value;
    emit('update:modelValue', value);
}

function insertTemplateVariable(variable: string) {
    if (!props.emailMode || !/^[a-zA-Z0-9_.-]+$/.test(variable)) return;
    const token = `{{ ${variable} }}`;
    if (codeView.value) {
        const element = sourceTextarea.value;
        const start = element?.selectionStart ?? htmlCode.value.length;
        const end = element?.selectionEnd ?? start;
        updateCode(htmlCode.value.slice(0, start) + token + htmlCode.value.slice(end));
        requestAnimationFrame(() => {
            element?.focus();
            element?.setSelectionRange(start + token.length, start + token.length);
        });
        return;
    }
    // Insert a text node, not HTML, at the retained ProseMirror selection.
    const ed = editor.value;
    if (!ed) return;
    ed.view.dispatch(ed.state.tr.insertText(token));
    ed.commands.focus();
}

defineExpose({ insertTemplateVariable });

function setLink() {
    if (!editor.value) {
return;
}

    const previousUrl = editor.value.getAttributes('link').href;
    const url = window.prompt(props.emailMode && !props.productMode ? 'Enter URL or a URL variable, e.g. {{ account_url }}' : 'Enter URL', previousUrl || 'https://');

    if (url === null) {
return;
}

    if (url === '') {
        editor.value.chain().focus().extendMarkRange('link').unsetLink().run();

        return;
    }

    editor.value
        .chain()
        .focus()
        .extendMarkRange('link')
        .setLink({ href: url })
        .run();
}

function imageClass(alignment: string, size: string): string {
    return `${alignment} ${size}`;
}

function findSelectedImage() {
    if (!editor.value || !selectedImageSrc.value) {
        return null;
    }

    let found: { node: any; pos: number } | null = null;

    editor.value.state.doc.descendants((node, pos) => {
        if (node.type.name === 'image' && node.attrs.src === selectedImageSrc.value) {
            found = { node, pos };

            return false;
        }

        return true;
    });

    if (!found) {
        selectedImage.value = false;
        selectedImageSrc.value = null;
    }

    return found;
}

function currentImageClass(): string {
    const found = findSelectedImage();

    return found?.node?.attrs?.class ?? '';
}

function currentAlignment(): string {
    const current = currentImageClass();

    if (current.includes('blog-image-left')) {
return 'blog-image-left';
}

    if (current.includes('blog-image-right')) {
return 'blog-image-right';
}

    return 'blog-image-center';
}

function currentSize(): string {
    const current = currentImageClass();

    // Preserve the fixed inline dimensions assigned by Add Edited Image when
    // changing only the alignment. Without these checks, Left Wrap / Right
    // Wrap replaced the preset with blog-image-large.
    if (current.includes('blog-image-landscape-inline')) {
        return 'blog-image-landscape-inline';
    }

    if (current.includes('blog-image-portrait-inline')) {
        return 'blog-image-portrait-inline';
    }

    if (current.includes('blog-image-square-inline')) {
        return 'blog-image-square-inline';
    }

    if (current.includes('blog-image-small')) {
return 'blog-image-small';
}

    if (current.includes('blog-image-medium')) {
return 'blog-image-medium';
}

    if (current.includes('blog-image-full')) {
return 'blog-image-full';
}

    return 'blog-image-large';
}

function updateImage(alignment?: string, size?: string) {
    if (!editor.value) {
return;
}

    const found = findSelectedImage();

    if (!found) {
return;
}

    const newClass = imageClass(
        alignment ?? currentAlignment(),
        size ?? currentSize()
    );

    const { state, view } = editor.value;

    view.dispatch(
        state.tr.setNodeMarkup(found.pos, undefined, {
            ...found.node.attrs,
            class: newClass,
        })
    );

    selectedImage.value = true;
    selectedImageSrc.value = found.node.attrs.src;

    emitEditorHtml();
}

function openMediaProperties(): void {
    const found = findSelectedImage();

    if (!found) {
return;
}

    const attrs = found.node.attrs;

    mediaPropertiesInitial.value = {
        alt: attrs.alt ?? '',
        caption: attrs.caption ?? '',
        credit: attrs.credit ?? '',
        photographer: attrs.photographer ?? '',
        assetTitle: attrs.assetTitle ?? attrs.alt ?? '',
        publicUrl: attrs.publicUrl ?? '',
        showLicenseLink: Boolean(attrs.showLicenseLink),
        clickToEnlarge: Boolean(attrs.clickToEnlarge),
        borderStyle: attrs.borderStyle ?? 'none',
        shadowStyle: attrs.shadowStyle ?? 'none',
        roundedStyle: attrs.roundedStyle ?? 'small',
        spacingStyle: attrs.spacingStyle ?? 'normal',
    };

    mediaPropertiesOpen.value = true;
}

function applyMediaProperties(
    properties: BlogMediaProperties,
): void {
    if (!editor.value) {
return;
}

    const found = findSelectedImage();

    if (!found) {
return;
}

    const { state, view } = editor.value;

    view.dispatch(
        state.tr.setNodeMarkup(found.pos, undefined, {
            ...found.node.attrs,
            alt: properties.alt,
            caption: properties.caption || null,
            credit: properties.credit || null,
            photographer: properties.photographer || null,
            assetTitle: properties.assetTitle || null,
            publicUrl: properties.publicUrl || null,
            showLicenseLink:
                properties.showLicenseLink
                && properties.publicUrl.trim() !== '',
            clickToEnlarge: properties.clickToEnlarge,
            borderStyle: properties.borderStyle,
            shadowStyle: properties.shadowStyle,
            roundedStyle: properties.roundedStyle,
            spacingStyle: properties.spacingStyle,
        }),
    );

    selectedImage.value = true;
    selectedImageSrc.value = found.node.attrs.src;
    emitEditorHtml();
}

function removeImage() {
    if (!editor.value) {
return;
}

    const found = findSelectedImage();

    if (!found) {
return;
}

    const { state, view } = editor.value;

    view.dispatch(
        state.tr.delete(
            found.pos,
            found.pos + found.node.nodeSize
        )
    );

    selectedImage.value = false;
    selectedImageSrc.value = null;

    emitEditorHtml();
}



function sizeClassForPreset(preset: string): string {
    if (preset === 'blog-content-portrait') {
        return 'blog-image-portrait-inline';
    }

    if (preset === 'blog-content-square') {
        return 'blog-image-square-inline';
    }

    return 'blog-image-landscape-inline';
}

function insertEditedArticleImage(
    payload: UploadedBlogArticleImage,
): void {
    if (!editor.value) {
return;
}

    const sizeClass = sizeClassForPreset(payload.preset);

    editor.value
        .chain()
        .focus()
        .setImage({
            src: payload.url,
            alt: payload.alt,
            class: `blog-image-center ${sizeClass}`,
            imageId: payload.assetId
                ? String(payload.assetId)
                : null,
            imageSlug: payload.assetSlug,
            photographer: payload.photographer ?? '',
            publicUrl: payload.publicUrl ?? '',
            assetTitle: payload.title ?? payload.alt,
            caption: '',
            credit: '',
            showLicenseLink: Boolean(payload.publicUrl),
            clickToEnlarge: false,
            borderStyle: 'none',
            shadowStyle: 'none',
            roundedStyle: 'small',
            spacingStyle: 'normal',
        })
        .run();

    selectedImage.value = true;
    selectedImageSrc.value = payload.url;

    emitEditorHtml();
}

function insertSmartAssetCard(
    payload: SmartAssetCardInsert,
): void {
    if (!editor.value) {
return;
}

    editor.value
        .chain()
        .focus()
        .insertContent([
            {
                type: 'smartAssetCard',
                attrs: {
                    assetId: payload.assetId,
                    assetSlug: payload.assetSlug,
                    layout: payload.layout,
                    heading: payload.heading,
                    description: payload.description,
                },
            },
            {
                type: 'paragraph',
            },
        ])
        .run();

    emitEditorHtml();
}

function openImageLibrary() {
    libraryOpen.value = true;
}

function closeImageLibrary() {
    libraryOpen.value = false;
}

function selectLibraryImage(image: LibraryImage): void {
    selectedLibraryImage.value = image;
    closeImageLibrary();
    libraryEditorOpen.value = true;
}

function insertEditedLibraryImage(
    payload: UploadedBlogArticleImage,
): void {
    insertEditedArticleImage(payload);
    selectedLibraryImage.value = null;
    libraryEditorOpen.value = false;
}
</script>

<template>
    <div class="overflow-hidden rounded-md border bg-background">
        <div v-if="editor" class="space-y-3 border-b bg-muted/30 p-3">
            <p id="editor-toolbar-help" class="sr-only">
                Use the formatting toolbar or standard keyboard shortcuts to edit the content.
            </p>
            <div v-if="!emailMode || !codeView" class="flex flex-wrap items-center gap-1.5" role="toolbar" aria-label="Text formatting toolbar" aria-describedby="editor-toolbar-help">
                <div class="flex flex-wrap gap-1.5 rounded-md border bg-background p-1">
                    <Button type="button" size="icon" variant="ghost" title="Bold" :aria-pressed="editor.isActive('bold')" @click="editor.chain().focus().toggleBold().run()" aria-label="Bold">
                        <Bold class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Italic" :aria-pressed="editor.isActive('italic')" @click="editor.chain().focus().toggleItalic().run()" aria-label="Italic">
                        <Italic class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Underline" :aria-pressed="editor.isActive('underline')" @click="editor.chain().focus().toggleUnderline().run()" aria-label="Underline">
                        <UnderlineIcon class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Strikethrough" :aria-pressed="editor.isActive('strike')" @click="editor.chain().focus().toggleStrike().run()" aria-label="Strikethrough">
                        <Strikethrough class="h-4 w-4" />
                    </Button>
                </div>

                <div class="flex flex-wrap gap-1.5 rounded-md border bg-background p-1">
                    <Button type="button" size="icon" variant="ghost" title="Heading 1" :aria-pressed="editor.isActive('heading', { level: 1 })" @click="editor.chain().focus().toggleHeading({ level: 1 }).run()" aria-label="Heading 1">
                        <Heading1 class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Heading 2" :aria-pressed="editor.isActive('heading', { level: 2 })" @click="editor.chain().focus().toggleHeading({ level: 2 }).run()" aria-label="Heading 2">
                        <Heading2 class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Heading 3" :aria-pressed="editor.isActive('heading', { level: 3 })" @click="editor.chain().focus().toggleHeading({ level: 3 }).run()" aria-label="Heading 3">
                        <Heading3 class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Paragraph" :aria-pressed="editor.isActive('paragraph')" @click="editor.chain().focus().setParagraph().run()" aria-label="Paragraph">
                        <Pilcrow class="h-4 w-4" />
                    </Button>
                </div>

                <div class="flex flex-wrap gap-1.5 rounded-md border bg-background p-1">
                    <Button type="button" size="icon" variant="ghost" title="Bullet List" :aria-pressed="editor.isActive('bulletList')" @click="editor.chain().focus().toggleBulletList().run()" aria-label="Bullet List">
                        <List class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Numbered List" :aria-pressed="editor.isActive('orderedList')" @click="editor.chain().focus().toggleOrderedList().run()" aria-label="Numbered List">
                        <ListOrdered class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Quote" :aria-pressed="editor.isActive('blockquote')" @click="editor.chain().focus().toggleBlockquote().run()" aria-label="Quote">
                        <Quote class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" v-if="!emailMode" title="Code Block" :aria-pressed="editor.isActive('codeBlock')" @click="editor.chain().focus().toggleCodeBlock().run()" aria-label="Code Block">
                        <Code class="h-4 w-4" />
                    </Button>
                </div>

                <div class="flex flex-wrap gap-1.5 rounded-md border bg-background p-1">
                    <Button type="button" size="icon" variant="ghost" v-if="!emailMode" title="Highlight" :aria-pressed="editor.isActive('highlight')" @click="editor.chain().focus().toggleHighlight().run()" aria-label="Highlight">
                        <Highlighter class="h-4 w-4" />
                    </Button>

                    <BlogArticleImageDialog v-if="!cms && !emailMode"
                        @uploaded="insertEditedArticleImage"
                    />

                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        v-if="!cms && !emailMode" title="Insert From Library"
                        @click="openImageLibrary"
                     aria-label="Insert From Library">
                        <Images class="h-4 w-4" />
                    </Button>

                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        v-if="!cms && !emailMode" title="Insert Smart Asset Card"
                        aria-label="Insert Smart Asset Card"
                        @click="assetCardDialogOpen = true"
                    >
                        <Boxes class="mr-2 h-4 w-4" />
                        Asset Card
                    </Button>

                    <Button v-if="cms && !emailMode" type="button" size="sm" variant="outline" @click="cmsImageOpen=!cmsImageOpen"><Images class="mr-2 h-4 w-4"/> Insert image</Button>
                    <Button type="button" size="icon" variant="ghost" title="Add Link" @click="setLink" aria-label="Add Link">
                        <LinkIcon class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Remove Link" @click="editor.chain().focus().unsetLink().run()" aria-label="Remove Link">
                        <RemoveFormatting class="h-4 w-4" />
                    </Button>
                </div>

                <div class="flex flex-wrap gap-1.5 rounded-md border bg-background p-1">
                    <Button type="button" size="icon" variant="ghost" title="Text Left" @click="editor.chain().focus().setTextAlign('left').run()" aria-label="Text Left">
                        <AlignLeft class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Text Center" @click="editor.chain().focus().setTextAlign('center').run()" aria-label="Text Center">
                        <AlignCenter class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Text Right" @click="editor.chain().focus().setTextAlign('right').run()" aria-label="Text Right">
                        <AlignRight class="h-4 w-4" />
                    </Button>
                </div>

                <div class="flex flex-wrap gap-1.5 rounded-md border bg-background p-1">
                    <Button type="button" size="icon" variant="ghost" title="Undo" @click="editor.chain().focus().undo().run()" aria-label="Undo">
                        <Undo2 class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="icon" variant="ghost" title="Redo" @click="editor.chain().focus().redo().run()" aria-label="Redo">
                        <Redo2 class="h-4 w-4" />
                    </Button>

                    <Button type="button" size="sm" variant="ghost" v-if="!cms && !emailMode" title="HTML View" @click="toggleCodeView" aria-label="HTML View">
                        {{ codeView ? 'WYSIWYG' : 'HTML' }}
                    </Button>
                </div>
            </div>

            <div v-if="emailMode" class="flex flex-wrap items-center gap-2">
                <Button type="button" size="sm" variant="outline" @click="toggleCodeView">{{ codeView ? 'Visual editor' : 'HTML source' }}</Button>
                <span class="text-xs text-muted-foreground">{{ codeView ? 'Edit the original HTML directly.' : 'Visual edits may normalize HTML or remove unsupported custom markup. Use HTML source for advanced layouts.' }}</span>
            </div>
            <p v-if="emailMode && codeView && emailSourceWarning" role="alert" class="text-sm text-destructive">{{ emailSourceWarning }}</p>
            <div v-if="cms && !emailMode && cmsImageOpen" class="space-y-2 rounded border p-3">
                <CmsImageField v-model="cmsImage" block-type="image" :can-use-asset-library="Boolean(canUseAssetLibrary)" />
                <label class="block text-sm">Alternative text<input v-model="cmsAlt" maxlength="500" class="w-full rounded border bg-background p-2"/></label>
                <Button type="button" :disabled="!cmsImage" @click="insertCmsImage">Insert selected image</Button>
            </div>
            <div
                v-if="selectedImage && !codeView && !cms && !emailMode"
                class="rounded-md border bg-background p-3 shadow-sm"
            >
                <div class="mb-2 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                    <ImageIcon class="h-4 w-4" />
                    Image Tools
                </div>

                <div class="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="default"
                        :disabled="!selectedImage"
                        @mousedown.prevent
                        @click="openMediaProperties"
                    >
                        <Settings2 class="mr-2 h-4 w-4" />
                        Image Details
                    </Button>

                    <Button type="button" size="sm" variant="outline" @mousedown.prevent :disabled="!selectedImage"
                        @click="updateImage('blog-image-left')">
                        <WrapText class="mr-2 h-4 w-4" />
                        Left Wrap
                    </Button>

                    <Button type="button" size="sm" variant="outline" @mousedown.prevent :disabled="!selectedImage"
                        @click="updateImage('blog-image-center')">
                        <AlignCenter class="mr-2 h-4 w-4" />
                        Center
                    </Button>

                    <Button type="button" size="sm" variant="outline" @mousedown.prevent :disabled="!selectedImage"
                        @click="updateImage('blog-image-right')">
                        <WrapText class="mr-2 h-4 w-4 rotate-180" />
                        Right Wrap
                    </Button>

                    <Button type="button" size="sm" variant="outline" @mousedown.prevent @click="updateImage(undefined, 'blog-image-small')">
                        Small
                    </Button>

                    <Button type="button" size="sm" variant="outline" @mousedown.prevent @click="updateImage(undefined, 'blog-image-medium')">
                        Medium
                    </Button>

                    <Button type="button" size="sm" variant="outline" @mousedown.prevent @click="updateImage(undefined, 'blog-image-large')">
                        Large
                    </Button>

                    <Button type="button" size="sm" variant="outline" @mousedown.prevent @click="updateImage('blog-image-center', 'blog-image-full')">
                        Full Width
                    </Button>

                    <Button type="button" size="sm" variant="destructive" @mousedown.prevent :disabled="!selectedImage"
                        @click="removeImage">
                        <Trash2 class="mr-2 h-4 w-4" />
                        Remove
                    </Button>
                </div>
            </div>
        </div>

        <div v-if="aiAssist && aiAvailable && !codeView" class="flex flex-wrap items-center gap-2 border-b px-3 py-2">
            <AiAssistButton :model-value="aiTarget?.text ?? ''" :context-key="aiTarget?.key" :field="aiField ?? 'Formatted content'" :disabled="!aiTarget || aiDisabled" :single-line="!aiTarget?.empty" :max-length="aiMaxLength" :undo="false" @update:model-value="applyAiText" />
            <span v-if="aiTarget && !aiTarget.empty" class="text-xs text-muted-foreground">AI edits only the selected text (or a single text paragraph). Use editor Undo to restore.</span>
            <span v-else-if="!aiTarget" class="text-xs text-muted-foreground">Select a continuous passage with the same formatting to use AI.</span>
            <p v-if="aiError" role="alert" class="text-sm text-destructive">{{ aiError }}</p>
        </div>
        <label v-if="codeView" :for="productMode ? 'product-html-source' : emailMode ? 'email-html-source' : 'blog-html-source'" class="sr-only">{{ productMode ? 'Product description HTML source' : emailMode ? 'Email HTML source' : 'Blog post HTML source' }}</label>

        <textarea
            v-if="codeView"
            ref="sourceTextarea"
            :id="productMode ? 'product-html-source' : emailMode ? 'email-html-source' : 'blog-html-source'"
            :aria-label="productMode ? 'Product description HTML source' : emailMode ? 'Email HTML source' : 'Blog post HTML source'"
            :value="htmlCode"
            :class="emailMode ? 'min-h-[288px]' : 'min-h-[520px]'"
            class="w-full border-0 bg-background px-6 py-6 font-mono text-sm focus:outline-none"
            @input="updateCode(($event.target as HTMLTextAreaElement).value)"
        />

        <EditorContent v-else :editor="editor" :class="emailMode ? 'email-editor-content' : undefined" />

        <div v-if="!emailMode || !codeView" class="flex flex-wrap justify-between gap-3 border-t bg-muted/20 px-4 py-2 text-xs text-muted-foreground" role="status" aria-live="polite">
            <span>{{ wordCount }} words</span>
            <span>{{ characterCount }} characters</span>
            <span v-if="!emailMode">{{ readingTime }} min read</span>
        </div>

        <ImagePickerDialog v-if="!cms && !emailMode"
            :open="libraryOpen"
            @close="closeImageLibrary"
            @select="selectLibraryImage"
        />

        <BlogLibraryImageEditorDialog v-if="!cms && !emailMode"
            v-model:open="libraryEditorOpen"
            :image="selectedLibraryImage"
            @uploaded="insertEditedLibraryImage"
        />

        <SmartAssetCardDialog v-if="!cms && !emailMode"
            v-model:open="assetCardDialogOpen"
            @insert="insertSmartAssetCard"
        />

        <BlogMediaPropertiesDialog v-if="!cms && !emailMode"
            v-model:open="mediaPropertiesOpen"
            :image-src="selectedImageSrc"
            :initial="mediaPropertiesInitial"
            :has-asset="Boolean(findSelectedImage()?.node?.attrs?.imageId)"
            @apply="applyMediaProperties"
        />
    </div>
</template>

<style scoped>
/* Email editing must visibly distinguish headings and lists despite CSS resets. */
.email-editor-content :deep(.tiptap p) { margin: 0.5em 0; }
.email-editor-content :deep(.tiptap h1) { font-size: 1.75em; font-weight: 700; margin: 0.6em 0; }
.email-editor-content :deep(.tiptap h2) { font-size: 1.4em; font-weight: 700; margin: 0.6em 0; }
.email-editor-content :deep(.tiptap h3) { font-size: 1.15em; font-weight: 700; margin: 0.6em 0; }
.email-editor-content :deep(.tiptap ul) { list-style: disc; padding-inline-start: 1.5em; }
.email-editor-content :deep(.tiptap ol) { list-style: decimal; padding-inline-start: 1.5em; }
.email-editor-content :deep(.tiptap a) { text-decoration: underline; }
</style>
