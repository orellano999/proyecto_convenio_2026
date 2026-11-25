import { cp, mkdir, readdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../api/', import.meta.url));
const output = fileURLToPath(new URL('./out/', import.meta.url));
await mkdir(join(root, 'storage/app/frontend'), { recursive: true });
await cp(join(output, '_next'), join(root, 'public/_next'), { recursive: true });
async function assets(directory, prefix) {
    const entries = await readdir(directory, { withFileTypes: true });
    return (await Promise.all(entries.map(entry => entry.isDirectory()
        ? assets(join(directory, entry.name), `${prefix}/${entry.name}`)
        : `${prefix}/${entry.name}`))).flat();
}
const files = await assets(join(output, '_next/static'), '/_next/static');
await writeFile(join(root, 'public/frontend-assets.json'), JSON.stringify(files));
await cp(join(output, 'index.html'), join(root, 'storage/app/frontend/index.html'));
console.log('Frontend Next.js publicado para Laravel.');
