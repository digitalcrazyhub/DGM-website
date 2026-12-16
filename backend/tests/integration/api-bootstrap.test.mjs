import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const backend = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const php = process.env.PHP_BINARY || 'php';

test('PHP API bootstrap dispatches a JSON 404 without opening MySQL', () => {
    const output = execFileSync(php, [path.join(backend, 'tests/integration/api-bootstrap-smoke.php')], {
        encoding: 'utf8',
        timeout: 15000,
        env: { ...process.env, APP_ENV: 'local', APP_DEBUG: 'false' },
    }).trim();
    const response = JSON.parse(output);
    assert.equal(response.success, false);
    assert.equal(response.error.code, 'NOT_FOUND');
    assert.match(response.error.message, /not found/i);
});

test('PHP API router, stubs, validation handling, and protected endpoints behave cleanly without MySQL', () => {
    const output = execFileSync(php, [path.join(backend, 'tests/integration/api-contract-smoke.php')], {
        encoding: 'utf8',
        timeout: 15000,
        env: { ...process.env, APP_ENV: 'local', APP_DEBUG: 'false' },
    }).trim();
    const response = JSON.parse(output);
    assert.equal(response.success, true);
    assert.ok(response.stubs_verified >= 47);
});
