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

// 4. header.php encode JSON-LD với JSON_HEX_TAG
const header = fs.readFileSync(path.join(themeDir, 'header.php'), 'utf8');
assert.ok(header.includes('JSON_HEX_TAG'), 'header.php phải dùng JSON_HEX_TAG khi xuất JSON-LD');

console.log('js-syntax.test.mjs OK');
