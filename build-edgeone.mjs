import { cpSync, mkdirSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.dirname(fileURLToPath(import.meta.url));
const output = path.join(root, 'dist');
const configuredApiUrl = process.env.API_BASE_URL;

if (!configuredApiUrl) {
    throw new Error('Set API_BASE_URL to the public HTTPS PHP API URL ending in /api/.');
}

const apiUrl = new URL(configuredApiUrl);
if (
    apiUrl.protocol !== 'https:' ||
    apiUrl.username ||
    apiUrl.password ||
    apiUrl.search ||
    apiUrl.hash ||
    !apiUrl.pathname.endsWith('/api/')
) {
    throw new Error('API_BASE_URL must be an HTTPS URL ending in /api/ with no credentials, query, or fragment.');
}

rmSync(output, { recursive: true, force: true });
mkdirSync(output, { recursive: true });

for (const filename of ['index.html', 'style.css', 'script.js']) {
    cpSync(path.join(root, filename), path.join(output, filename));
}

cpSync(path.join(root, 'assets'), path.join(output, 'assets'), { recursive: true });

const publicUploadExtensions = new Set(['.jpg', '.jpeg', '.png', '.webp']);
const sourceUploads = path.join(root, 'uploads');
const outputUploads = path.join(output, 'uploads');
mkdirSync(outputUploads, { recursive: true });
for (const filename of readdirSync(sourceUploads)) {
    const extension = path.extname(filename).toLowerCase();
    if (publicUploadExtensions.has(extension)) {
        cpSync(path.join(sourceUploads, filename), path.join(outputUploads, filename));
    }
}

writeFileSync(
    path.join(output, 'config.js'),
    `window.UWAHCO_CONFIG = Object.freeze(${JSON.stringify({ apiBaseUrl: apiUrl.href })});\n`,
    'utf8'
);
