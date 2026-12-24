// node tests/unit/js-syntax.test.mjs — kiểm tra cú pháp JS theme & guard quy tắc E2E PCCC24
import fs from 'node:fs';
import path from 'node:path';
import assert from 'node:assert/strict';

const root = path.resolve(path.dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1')), '..', '..');
const themeDir = path.join(root, 'wp-content', 'themes', 'pccc24-theme');

// 1. Cú pháp tất cả file JS theme
for (const file of ['site.js', 'ios-sheet.js', 'admin-motion.js']) {
  const full = path.join(themeDir, 'assets', 'js', file);
  const src = fs.readFileSync(full, 'utf8');
  assert.doesNotThrow(() => new Function(src), `Lỗi cú pháp JS trong ${file}`);
}

// 2. Không còn typo $root->children trên front-page.php
const front = fs.readFileSync(path.join(themeDir, 'front-page.php'), 'utf8');
assert.ok(!front.includes('$root->children)') && !front.includes('$root->children '), 'front-page.php phải dùng $root->childrens');
assert.ok(front.includes('$root->childrens'), 'front-page.php phải đếm $root->childrens');

// 3. Không thêm từ khoá bị cấm bởi E2E (giỏ hàng / đặt hàng / thanh toán) vào template hiển thị công khai
const forbidden = /giỏ hàng|đặt hàng|thanh toán/i;
function walk(dir) {
  const out = [];
  for (const ent of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, ent.name);
    if (ent.isDirectory()) out.push(...walk(p));
    else if (/\.(php|js)$/.test(ent.name)) out.push(p);
  }
  return out;
}
for (const f of walk(themeDir)) {
  const rel = path.relative(themeDir, f);
  // Bỏ qua file admin motion / CSS
  if (rel.includes('admin-motion')) continue;
  const content = fs.readFileSync(f, 'utf8');
  assert.ok(!forbidden.test(content), `Phát hiện từ khoá cấm E2E trong ${rel}`);
}

// 4. header.php encode JSON-LD với JSON_HEX_TAG & guard is_home() khỏi trang ảo pccc_view
const header = fs.readFileSync(path.join(themeDir, 'header.php'), 'utf8');
assert.ok(header.includes('JSON_HEX_TAG'), 'header.php phải dùng JSON_HEX_TAG khi xuất JSON-LD');
assert.ok(header.includes('!$cur_view && !is_tax()'), 'header.php phải guard is_home() khỏi các trang ảo pccc_view');

// 5. site.js esc() phải thoát dấu " và ' (chống attribute breakout XSS)
const siteJs = fs.readFileSync(path.join(themeDir, 'assets', 'js', 'site.js'), 'utf8');
assert.match(siteJs, /\[&<>"'\]/, 'site.js esc() phải thoát đủ & < > " \'');

// 6. ios-sheet.js nối thêm tên sản phẩm thay vì ghi đè ghi chú đã gõ
const sheetJs = fs.readFileSync(path.join(themeDir, 'assets', 'js', 'ios-sheet.js'), 'utf8');
assert.ok(sheetJs.includes("curNote + ' — ' + picked"), 'ios-sheet.js phải nối thêm tên sản phẩm khi đã có ghi chú');

// 7. pccc24-core.php kiểm tra quyền đọc bài private trước khi xuất CSV
const corePhp = fs.readFileSync(path.join(root, 'wp-content', 'plugins', 'pccc24-core', 'pccc24-core.php'), 'utf8');
assert.ok(corePhp.includes("current_user_can('read_private_posts')") && corePhp.includes("current_user_can('edit_others_posts')"), 'pccc24_export_quotes phải siết quyền read_private_posts & edit_others_posts');

console.log('js-syntax.test.mjs OK');
