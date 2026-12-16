import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../assets/elementor-table/editor.js', import.meta.url), 'utf8');
const registered = new Map();
const editor = {
    modules: { controls: { BaseData: { extend: methods => methods } } },
    addControlView(name, view) {
        assert.ok(!registered.has(name), 'register the view only once');
        registered.set(name, view);
    }
};

runInNewContext(script, { window: { elementor: editor } });
assert.equal(typeof registered.get('xw_table_text')?.applySavedValue, 'function',
    'the table field is ready before Elementor emits its editor events');

registered.clear();
let callback;
const editorEvents = {
    on(events, handler) {
        assert.match(events, /elementor:loaded/);
        callback = handler;
    },
    off() {
        callback = undefined;
    }
};
const window = { jQuery: () => editorEvents };
runInNewContext(script, { window });
assert.equal(registered.size, 0, 'wait if the core editor is still loading');
window.elementor = editor;
callback();
assert.ok(registered.has('xw_table_text'));
assert.equal(callback, undefined, 'stop listening once the view is registered');

console.log('PASS: Table text controls register before the panel opens.');
