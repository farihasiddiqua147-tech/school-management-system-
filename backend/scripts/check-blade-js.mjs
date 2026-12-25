import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const views = [
  'resources/views/welcome.blade.php',
  'resources/views/super-admin.blade.php',
  'resources/views/school-portal.blade.php',
  'resources/views/subscription-portal.blade.php',
];

let checked = 0;
for (const file of views) {
  const html = readFileSync(file, 'utf8');
  const blocks = [...html.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)];
  for (let index = 0; index < blocks.length; index += 1) {
    new vm.Script(blocks[index][1], { filename: file + '#script-' + (index + 1) });
    checked += 1;
  }
}
console.log('Parsed ' + checked + ' inline JavaScript blocks across ' + views.length + ' Blade views.');
