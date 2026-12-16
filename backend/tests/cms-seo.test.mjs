// Static and unit test suite for CMS SEO & Metadata Management APIs (Prompt 39)
import test from 'node:test';
import assert from 'node:assert';
import fs from 'node:fs';
import path from 'path';
import { fileURLToPath } from 'node:url';

const BACKEND_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..', 'backend');

test('CMS SEO validation service exists, enforces strict types, and validates titles, descriptions, canonicals, and schema allowlists', () => {
    const servicePath = path.join(BACKEND_DIR, 'app/Services/CmsSeoValidationService.php');
    assert.equal(fs.existsSync(servicePath), true);

    const content = fs.readFileSync(servicePath, 'utf8');
    assert.match(content, /declare\(strict_types=1\);/);
    assert.match(content, /validatePageSeo/);
    assert.match(content, /ALLOWED_SCHEMA_TYPES/);
    assert.match(content, /Organization/);
    assert.match(content, /LocalBusiness/);
    assert.match(content, /Service/);
});

test('CMS SEO controller and routes are fully implemented and registered with RBAC capabilities', () => {
    const ctrlPath = path.join(BACKEND_DIR, 'app/Controllers/CmsSeoController.php');
    assert.equal(fs.existsSync(ctrlPath), true);

    const ctrlCode = fs.readFileSync(ctrlPath, 'utf8');
    assert.match(ctrlCode, /listSeo/);
    assert.match(ctrlCode, /getSeoDetail/);
    assert.match(ctrlCode, /updateSeo/);
    assert.match(ctrlCode, /validateSeo/);
    assert.match(ctrlCode, /getSeoOverview/);

    const apiPath = path.join(BACKEND_DIR, 'app/Routes/api.php');
    const apiCode = fs.readFileSync(apiPath, 'utf8');
    assert.match(apiCode, /cms\.seo\.view/);
    assert.match(apiCode, /cms\.seo\.manage/);
    assert.match(apiCode, /cms\.seo\.validate/);
    assert.match(apiCode, /seo\.php/);
    assert.match(apiCode, /seo-detail\.php/);
    assert.match(apiCode, /seo-update\.php/);
    assert.match(apiCode, /seo-validate\.php/);
    assert.match(apiCode, /seo-overview\.php/);

    for (const entry of ['seo.php', 'seo-detail.php', 'seo-update.php', 'seo-validate.php', 'seo-overview.php']) {
        const entryPath = path.join(BACKEND_DIR, 'public/api/v1/admin/cms/', entry);
        assert.equal(fs.existsSync(entryPath), true);
    }
});

test('Prompt 39 feature gates and stability checks remain intact', () => {
    const envExample = fs.readFileSync(path.join(BACKEND_DIR, '.env.example'), 'utf8');
    assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
    assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
    assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);
});
