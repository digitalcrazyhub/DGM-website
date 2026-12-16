// Static and unit test suite for CMS Media Library, Cache Invalidation, Secure Delivery & Cleanup Safeguards
import test from 'node:test';
import assert from 'node:assert';
import fs from 'node:fs';
import path from 'path';
import { fileURLToPath } from 'node:url';

const BACKEND_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..', 'backend');

test('CMS Media controllers, delivery controller cache versioning, and cleanup Logger warnings exist', () => {
    const ctrlPath = path.join(BACKEND_DIR, 'app/Controllers/CmsMediaController.php');
    const deliveryCtrlPath = path.join(BACKEND_DIR, 'app/Controllers/CmsMediaDeliveryController.php');
    const uploadServicePath = path.join(BACKEND_DIR, 'app/Services/CmsUploadService.php');
    const refServicePath = path.join(BACKEND_DIR, 'app/Services/CmsMediaReferenceService.php');

    assert.equal(fs.existsSync(ctrlPath), true);
    assert.equal(fs.existsSync(deliveryCtrlPath), true);
    assert.equal(fs.existsSync(uploadServicePath), true);
    assert.equal(fs.existsSync(refServicePath), true);

    const ctrlCode = fs.readFileSync(ctrlPath, 'utf8');
    assert.match(ctrlCode, /getPublicUrl/);
    assert.match(ctrlCode, /&v=/);
    assert.match(ctrlCode, /logger->warning/);
    assert.match(ctrlCode, /replaceMedia/);

    const deliveryCode = fs.readFileSync(deliveryCtrlPath, 'utf8');
    assert.match(deliveryCode, /must-revalidate/);
    assert.match(deliveryCode, /ETag/);
    assert.match(deliveryCode, /Last-Modified/);
    assert.match(deliveryCode, /304/);
    assert.match(deliveryCode, /Response::file\(/);
    assert.doesNotMatch(deliveryCode, /\b(?:exit|die)\s*(?:\(|;)/);
});

test('CMS Media routes and compatibility entry points are registered correctly', () => {
    const apiPath = path.join(BACKEND_DIR, 'app/Routes/api.php');
    const apiContent = fs.readFileSync(apiPath, 'utf8');

    assert.match(apiContent, /cms\.media\.view/);
    assert.match(apiContent, /cms\.media\.upload/);
    assert.match(apiContent, /cms\.media\.update/);
    assert.match(apiContent, /cms\.media\.delete/);
    assert.match(apiContent, /CmsMediaDeliveryController/);

    const replaceEntryPath = path.join(BACKEND_DIR, 'public/api/v1/admin/cms/media-replace.php');
    const serveEntryPath = path.join(BACKEND_DIR, 'public/api/v1/media/serve.php');
    assert.equal(fs.existsSync(replaceEntryPath), true);
    assert.equal(fs.existsSync(serveEntryPath), true);
});

test('Prompt 37B feature gates and stability checks remain intact', () => {
    const envExample = fs.readFileSync(path.join(BACKEND_DIR, '.env.example'), 'utf8');
    assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
    assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
    assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);
});
