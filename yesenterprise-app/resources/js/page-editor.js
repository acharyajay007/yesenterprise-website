import grapesjs from 'grapesjs';
import 'grapesjs/dist/css/grapes.min.css';
import '../css/page-editor.css';

const data = JSON.parse(document.getElementById('editor-data').textContent);
const status = document.getElementById('editor-status');
const escape = (text) => String(text ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
})[character]);
const editor = grapesjs.init({
    container: '#page-editor',
    height: 'calc(100vh - 140px)',
    storageManager: false,
    fromElement: false,
    allowScripts: false,
    canvas: { scripts: [], styles: data.styles },
    deviceManager: {
        devices: [
            { name: 'Desktop', width: '' },
            { name: 'Tablet', width: '768px', widthMedia: '992px' },
            { name: 'Mobile', width: '390px', widthMedia: '576px' },
        ],
    },
    assetManager: { upload: data.uploadUrl, uploadFile: uploadImages },
    blockManager: {
        blocks: [
            { id: 'hero', label: 'Hero + heading', content: `<div style="padding:60px 24px;background-color:#f5f2ec;text-align:center"><h1>${escape(data.title)}</h1><p>${escape(data.description)}</p><a href="${escape(data.catalogueUrl)}">Browse products</a></div>` },
            { id: 'text', label: 'Text section', content: '<div style="padding:32px 24px"><h2>Section heading</h2><p>Write your content here.</p></div>' },
            { id: 'columns', label: 'Two columns', content: '<div style="padding:24px;display:flex;flex-wrap:wrap;gap:16px"><div style="width:300px;max-width:100%"><h2>First column</h2><p>Edit your text.</p></div><div style="width:300px;max-width:100%"><h2>Second column</h2><p>Edit your text.</p></div></div>' },
            { id: 'image', label: 'Image', content: { type: 'image', attributes: { alt: 'Describe this image' }, style: { 'max-width': '100%' } } },
            { id: 'link', label: 'Button / link', content: `<a href="${escape(data.contactUrl)}" style="display:inline-block;padding:12px 24px;background-color:#ed6b21;color:#ffffff">Contact us</a>` },
            { id: 'faq', label: 'FAQ section', content: '<div style="padding:24px"><h2>Frequently asked questions</h2><h3>Your question</h3><p>Your answer.</p></div>' },
            { id: 'gallery', label: 'Image gallery', content: '<div style="padding:24px"><h2>Gallery</h2><p>Add image blocks below this heading.</p></div>' },
            { id: 'divider', label: 'Divider', content: '<hr>' },
        ],
    },
});
editor.Panels.getButton('views', 'open-blocks')?.set('active', true);
document.getElementById('editor-device').addEventListener('change', (event) => editor.setDevice(event.target.value));
document.getElementById('editor-undo').addEventListener('click', () => editor.UndoManager.undo());
document.getElementById('editor-redo').addEventListener('click', () => editor.UndoManager.redo());

if (data.design?.html) {
    editor.setComponents(data.design.editor_html ?? data.design.html);
    editor.setStyle(data.design.editor_css ?? '');
} else {
    editor.setComponents(`<div style="padding:48px 24px"><h1>${escape(data.title)}</h1><p>${escape(data.description)}</p></div>`);
}

async function responseJson(response) {
    const result = await response.json();
    if (!response.ok) {
        throw new Error(Object.values(result.errors ?? {}).flat().join(' ') || result.message || 'Request failed. Please reload and try again.');
    }
    return result;
}

async function uploadImages(event) {
    if (!document.getElementById('image-rights').checked) {
        status.textContent = 'Confirm image publication rights before uploading.';
        return;
    }
    const files = event.dataTransfer?.files ?? event.target.files;
    const body = new FormData();
    for (const file of files) body.append('files[]', file);
    body.append('rights_confirmed', '1');
    try {
        status.textContent = 'Uploading images...';
        const result = await responseJson(await fetch(data.uploadUrl, {
            method: 'POST', body, headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                Accept: 'application/json',
            },
        }));
        editor.AssetManager.add(result.data);
        status.textContent = 'Images uploaded. Set descriptive alt text before publishing.';
    } catch (error) {
        status.textContent = error.message;
    }
}

let saving = false;
document.querySelectorAll('[data-editor-action]').forEach((button) => {
    button.addEventListener('click', async () => {
        if (saving) return;
        const action = button.dataset.editorAction;
        if (['publish', 'reset'].includes(action) && !confirm(action === 'publish'
            ? 'Publish this design for this language? It will replace the current page content.'
            : 'Use the original layout instead of the published visual design?')) return;
        saving = true;
        button.disabled = true;
        status.textContent = 'Saving...';
        try {
            const result = await responseJson(await fetch(data.saveUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({
                    action, version: data.version, html: editor.getHtml(), css: editor.getCss(),
                    revision_id: document.getElementById('editor-revision').value || null,
                }),
            }));
            data.version = result.version;
            status.textContent = `${action === 'publish' ? 'Published' : 'Saved'} successfully. ${result.notice ?? ''}`;
            if (action === 'restore') location.reload();
        } catch (error) {
            status.textContent = error.message;
        } finally {
            saving = false;
            button.disabled = false;
        }
    });
});
editor.on('change:changesCount', () => { if (!saving) status.textContent = 'Unsaved changes'; });
window.addEventListener('beforeunload', (event) => {
    if (status.textContent === 'Unsaved changes') {
        event.preventDefault();
        event.returnValue = '';
    }
});
