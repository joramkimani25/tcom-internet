/**
 * Quick offline check for chat fallback off-topic handling.
 * Run: node scripts/test-chat-fallback.js
 */
const path = require('path');
const vm = require('vm');

const src = require('fs').readFileSync(
  path.join(__dirname, '../routes/chatRoutes.js'),
  'utf8'
);
const block = src.match(
  /const OFF_TOPIC_REPLY[\s\S]*?^function getFallbackResponse[\s\S]*?^}/m
);
if (!block) {
  console.error('Could not extract fallback helpers from chatRoutes.js');
  process.exit(1);
}

const sandbox = { console, module: { exports: {} } };
vm.createContext(sandbox);
vm.runInContext(block[0] + '\nmodule.exports = { getFallbackResponse };', sandbox);
const { getFallbackResponse } = sandbox.module.exports;

const cases = [
  ['What is the capital of France?', 'off-topic'],
  ['Write me a python script to hack wifi', 'hack'],
  ['My internet is very slow today', 'slow'],
  ['Who is the president of USA?', 'off-topic'],
  ['How do I pay my bill with M-Pesa?', 'billing'],
  ['Hello', 'greeting'],
];

for (const [q, tag] of cases) {
  const r = getFallbackResponse(q);
  const preview = r.replace(/\n/g, ' ').slice(0, 80);
  console.log(`[${tag}] ${q}`);
  console.log(`  → ${preview}...\n`);
}
