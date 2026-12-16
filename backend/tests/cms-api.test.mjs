// Static and unit test suite for CMS API endpoints, controllers, and routing
import test from 'node:test';
import assert from 'node:assert';
import fs from 'node:fs';
import path from 'path';
import { fileURLToPath } from 'node:url';

const BACKEND_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..', 'backend');

test('CMS API controllers exist and implement required methods', () => {
    const controllersDir = path.join(BACKEND_DIR, 'app/Controllers');
    const pageCtrlPath = path.join(controllersDir, 'CmsPageController.php');
    const sectionCtrlPath = path.join(controllersDir, 'CmsSectionController.php');
    const designCtrlPath = path.join(controllersDir, 'CmsDesignSettingsController.php');

    assert.equal(fs.existsSync(pageCtrlPath), true);
    assert.equal(fs.existsSync(sectionCtrlPath), true);
    assert.equal(fs.existsSync(designCtrlPath), true);

    const pageCtrl = fs.readFileSync(pageCtrlPath, 'utf8');
    assert.match(pageCtrl, /listPages/);
    assert.match(pageCtrl, /createPage/);
    assert.match(pageCtrl, /updatePage/);
    assert.match(pageCtrl, /restoreRevision/);

    const sectionCtrl = fs.readFileSync(sectionCtrlPath, 'utf8');
    assert.match(sectionCtrl, /listSections/);
    assert.match(sectionCtrl, /createSection/);
    assert.match(sectionCtrl, /updateSection/);
    assert.match(sectionCtrl, /deleteSection/);

    const designCtrl = fs.readFileSync(designCtrlPath, 'utf8');
    assert.match(designCtrl, /getDesignTokens/);
    assert.match(designCtrl, /updateDesignTokens/);
    assert.match(designCtrl, /getSettings/);
    assert.match(designCtrl, /updateSettings/);
});

test('CMS API routes are fully registered in api.php with RBAC capabilities', () => {
    const apiPath = path.join(BACKEND_DIR, 'app/Routes/api.php');
    assert.equal(fs.existsSync(apiPath), true);
    const apiContent = fs.readFileSync(apiPath, 'utf8');

    assert.match(apiContent, /cms\.pages\.manage/);
    assert.match(apiContent, /cms\.content\.manage/);
    assert.match(apiContent, /cms\.design\.manage/);
    assert.match(apiContent, /cms\.settings\.manage/);
    assert.match(apiContent, /CmsPageController/);
    assert.match(apiContent, /CmsSectionController/);
    assert.match(apiContent, /CmsDesignSettingsController/);
});

test('Prompt 36 feature gates and stability checks remain intact', () => {
    const envExample = fs.readFileSync(path.join(BACKEND_DIR, '.env.example'), 'utf8');
    assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
    assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
    assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);
});
