// Static and unit test suite for CMS Navigation & Footer Management APIs (Prompt 38 & 38A)
import test from 'node:test';
import assert from 'node:assert';
import fs from 'node:fs';
import path from 'path';
import { fileURLToPath } from 'node:url';

const BACKEND_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..', 'backend');

test('CMS Navigation and Footer controllers implement menu management, reordering, and activity logging', () => {
    const navCtrlPath = path.join(BACKEND_DIR, 'app/Controllers/CmsNavigationController.php');
    const footerCtrlPath = path.join(BACKEND_DIR, 'app/Controllers/CmsFooterController.php');

    const repoPath = path.join(BACKEND_DIR, 'app/Repositories/CmsNavigationRepository.php');
    assert.equal(fs.existsSync(navCtrlPath), true);
    assert.equal(fs.existsSync(footerCtrlPath), true);
    assert.equal(fs.existsSync(repoPath), true);

    const navCode = fs.readFileSync(navCtrlPath, 'utf8');
    assert.match(navCode, /createMenu/);
    assert.match(navCode, /updateMenu/);
    assert.match(navCode, /reorderNavigation/);
    assert.match(navCode, /activityLogRepository/);
    assert.doesNotMatch(navCode, /ReflectionClass/);

    const footerCode = fs.readFileSync(footerCtrlPath, 'utf8');
    assert.match(footerCode, /reorderFooter/);
    assert.match(footerCode, /activityLogRepository/);
    assert.doesNotMatch(footerCode, /ReflectionClass/);

    const repoCode = fs.readFileSync(repoPath, 'utf8');
    assert.match(repoCode, /reorderNavigationItems/);
    assert.match(repoCode, /reorderFooter/);
    assert.match(repoCode, /beginTransaction/);
    assert.match(repoCode, /rollBack/);
});

test('CMS Navigation and Footer routes and compatibility entry points are registered correctly', () => {
    const apiPath = path.join(BACKEND_DIR, 'app/Routes/api.php');
    const apiContent = fs.readFileSync(apiPath, 'utf8');

    assert.match(apiContent, /menu-create/);
    assert.match(apiContent, /menu-update/);
    assert.match(apiContent, /navigation-reorder/);
    assert.match(apiContent, /footer-reorder/);

    const menuCreateEntry = path.join(BACKEND_DIR, 'public/api/v1/admin/cms/menu-create.php');
    const navReorderEntry = path.join(BACKEND_DIR, 'public/api/v1/admin/cms/navigation-reorder.php');
    const footerReorderEntry = path.join(BACKEND_DIR, 'public/api/v1/admin/cms/footer-reorder.php');

    assert.equal(fs.existsSync(menuCreateEntry), true);
    assert.equal(fs.existsSync(navReorderEntry), true);
    assert.equal(fs.existsSync(footerReorderEntry), true);
});

test('Prompt 38A feature gates and stability checks remain intact', () => {
    const envExample = fs.readFileSync(path.join(BACKEND_DIR, '.env.example'), 'utf8');
    assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
    assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
    assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);
});

test('DEF-009: Admin Footer Builder, API controller, repository, and public renderer enforce 2-dynamic-column consistency', () => {
    const renderer = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/SharedPartialRenderer.php'), 'utf8');
    const footerCtrl = fs.readFileSync(path.join(BACKEND_DIR, 'app/Controllers/CmsFooterController.php'), 'utf8');
    const repo = fs.readFileSync(path.join(BACKEND_DIR, 'app/Repositories/CmsNavigationRepository.php'), 'utf8');
    const footerJs = fs.readFileSync(path.join(BACKEND_DIR, '../assets/js/admin/footer.js'), 'utf8');
    const componentsCss = fs.readFileSync(path.join(BACKEND_DIR, '../assets/css/components.css'), 'utf8');

    assert.match(renderer, /MAX_FOOTER_DYNAMIC_COLUMNS\s*=\s*2/);
    assert.match(renderer, /array_slice\(\$footerColumns,\s*0,\s*self::MAX_FOOTER_DYNAMIC_COLUMNS\)/);
    assert.match(footerCtrl, /SharedPartialRenderer::MAX_FOOTER_DYNAMIC_COLUMNS/);
    assert.match(footerCtrl, /'max_columns'/);
    assert.match(footerCtrl, /'remaining_columns'/);
    assert.match(footerCtrl, /Duplicate footer column ID/);
    assert.match(repo, /function createFooterColumn\(string \$title, int \$displayOrder, \?int \$maxColumns = null\)/);
    assert.match(footerJs, /max_columns/);
    assert.match(footerJs, /ft-limit-notice/);
    assert.match(componentsCss, /grid-template-columns:\s*1\.35fr\s+0\.9fr\s+1\.25fr\s+1\.15fr;/);
});
