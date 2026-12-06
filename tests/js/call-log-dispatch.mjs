// Regression: a call-log button stops bubbling, so it must dial directly.
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync('public/js/call.js', 'utf8');
const begin = source.indexOf('    function decorateCallLogs() {');
const end = source.indexOf('\n    if (document.readyState', begin);
const decorator = source.slice(begin, end);
for (const kind of ['audio', 'video']) {
  const handlers = {};
  const attrs = {};
  let dialed = [];
  const button = {
    style: {},
    setAttribute(k, v) { attrs[k] = v; },
    addEventListener(k, fn) { handlers[k] = fn; },
  };
  let appended;
  const bubble = {
    querySelector(sel) {
      if (sel === '[data-call-back]') return appended;
      return {textContent: kind === 'video' ? '📞 مكالمة فيديو فايتة' : '📞 مكالمة صوتية فايتة'};
    },
    appendChild(el) { appended = el; },
  };
  const context = {
    window: {wasalChatPartner: 'test_partner'},
    document: {querySelectorAll: () => [bubble], createElement: () => button},
    start: (...args) => dialed.push(args),
  };
  vm.runInNewContext(decorator + '\ndecorateCallLogs();', context);
  assert.equal(appended, button);
  assert.equal(attrs['data-call'], kind);
  let prevented = false, stopped = false;
  handlers.click({preventDefault() { prevented = true; }, stopPropagation() { stopped = true; }});
  assert.deepEqual(dialed, [['test_partner', kind]]);
  assert.ok(prevented && stopped);
  vm.runInNewContext('decorateCallLogs();', context);
  assert.equal(dialed.length, 1);
}
const chat = fs.readFileSync('resources/views/chat/show.blade.php', 'utf8');
assert.ok(chat.includes("if (e.target.closest('[data-call]')) return;"), 'chat capture handler must ignore call controls');
console.log('Call-log audio/video dispatch regression passed.');
