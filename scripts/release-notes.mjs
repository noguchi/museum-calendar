// CHANGELOG.md から指定したバージョンの節の本文を取り出し、GitHub Releasesのリリースノートとして標準出力に書く。
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const [version] = process.argv.slice(2);
if (!/^\d+\.\d+\.\d+$/.test(version ?? '')) {
  console.error('使い方: node scripts/release-notes.mjs <x.y.z>');
  process.exit(1);
}
const changelog = readFileSync(fileURLToPath(new URL('../CHANGELOG.md', import.meta.url)), 'utf8');
const sections = changelog.split(/^(?=## )/m);
const section = sections.find((text) => text.startsWith(`## ${version} - `));
if (!section) {
  console.error(`CHANGELOG.md に ${version} の節がありません。`);
  process.exit(1);
}
const body = section.split('\n').slice(1).join('\n').trim();
if (!body) {
  console.error(`CHANGELOG.md の ${version} の節が空です。`);
  process.exit(1);
}
console.log(body);
