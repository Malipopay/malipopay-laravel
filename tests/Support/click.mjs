// Runs the scripts of a page as a browser does, clicks one button, and prints
// the requests it sends. Input: {"scripts": [...], "buttons": [{"order": "..."}], "clicks": 1}
import { readFileSync } from 'node:fs';

const page = JSON.parse(readFileSync(0, 'utf8'));
const sent = [];
const onDocument = [];
const buttons = page.buttons.map((dataset) => ({
  dataset,
  disabled: false,
  textContent: 'Pay',
  listeners: [],
  addEventListener(name, run) { this.listeners.push(run); },
  closest() { return this; },
}));
globalThis.window = { open: () => ({}), location: {} };
globalThis.document = {
  querySelectorAll: () => buttons,
  querySelector: () => null,
  addEventListener: (name, run) => onDocument.push(run),
};
globalThis.fetch = async (url, options) => {
  sent.push({ url, body: JSON.parse(options.body) });
  return { ok: true, json: async () => ({ link: 'https://example.test/abc' }) };
};
for (const script of page.scripts) new Function(script)();
const running = [];
for (let i = 0; i < page.clicks; i++) {
  if (buttons[0].disabled) continue; // a browser sends no click to a disabled button
  for (const run of [...buttons[0].listeners, ...onDocument]) running.push(run({ target: buttons[0] }));
}
await Promise.all(running);
console.log(JSON.stringify(sent));
