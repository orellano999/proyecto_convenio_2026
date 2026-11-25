import { execFileSync, execSync } from 'node:child_process';
import { mkdirSync, writeFileSync, unlinkSync } from 'node:fs';
import { dirname } from 'node:path';

export default function setup(config) {
    const { apiDirectory, database, databaseDirectory, env } = config.metadata;
    if (dirname(database) !== databaseDirectory) throw new Error('Ruta de prueba no válida');

    // PHP can be exposed through a .bat launcher on Windows.
    const php = process.env.PHP_BINARY || execSync('php -r "echo PHP_BINARY;"', { encoding: 'utf8' }).trim();
    const options = { cwd: apiDirectory, env: { ...process.env, ...env }, windowsHide: true, stdio: 'pipe', timeout: 120000 };
    mkdirSync(databaseDirectory, { recursive: true });
    writeFileSync(database, '', { flag: 'wx' });
    const cleanUp = () => unlinkSync(database);
    try {
        execFileSync(php, ['artisan', 'migrate', '--force', '--no-interaction'], options);
        execFileSync(php, ['artisan', 'db:seed', '--force', '--no-interaction'], options);
    } catch (error) {
        cleanUp();
        throw error;
    }
    return cleanUp;
}
