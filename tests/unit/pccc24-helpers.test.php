<?php
/**
 * Unit tests thuần PHP CLI cho wp-content/plugins/pccc24-core/includes/helpers.php
 * Chạy: php tests/unit/pccc24-helpers.test.php
 */

require_once __DIR__ . '/../../wp-content/plugins/pccc24-core/includes/helpers.php';

$passed = 0;
$failed = 0;

function t_assert(bool $cond, string $name): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "OK   $name\n";
    } else {
        $failed++;
        echo "FAIL $name\n";
    }
}

function t_eq($actual, $expected, string $name): void
{
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        echo "OK   $name\n";
    } else {
        $failed++;
        echo "FAIL $name\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
    }
}

// 1. Trạng thái CRM yêu cầu báo giá
$statuses = pccc24_quote_statuses();
t_assert(isset($statuses['new'], $statuses['called'], $statuses['quoted'], $statuses['won'], $statuses['closed']), 'quote statuses complete');
t_eq(pccc24_normalize_quote_status('quoted'), 'quoted', 'valid status kept');
t_eq(pccc24_normalize_quote_status('hacked'), 'new', 'invalid status falls back to new');
t_eq(pccc24_normalize_quote_status(null), 'new', 'null status falls back to new');

// 2. Normalize specs (vá lỗi PHP 8.2 TypeError khi meta rỗng '')
t_eq(pccc24_normalize_specs(''), [], 'empty string specs returns empty array');
t_eq(pccc24_normalize_specs(null), [], 'null specs returns empty array');
t_eq(pccc24_normalize_specs(['', 'bad', null, ['name' => '  ', 'content' => 'x'], ['name' => 'Trọng lượng', 'content' => '4kg']]), [
    ['name' => 'Trọng lượng', 'content' => '4kg'],
], 'filters invalid specs entries cleanly');

// 3. sanitize_price
t_eq(pccc24_sanitize_price(-50000), 0, 'negative price clamped to 0');
t_eq(pccc24_sanitize_price('0'), 0, 'zero price stays 0');
t_eq(pccc24_sanitize_price('250000'), 250000, 'positive price kept');

// 4. safe_http_url & strip_header_breaks
t_eq(pccc24_safe_http_url('https://example.local/san-pham/718'), 'https://example.local/san-pham/718', 'https URL accepted');
t_eq(pccc24_safe_http_url('http://localhost:8080/contacts'), 'http://localhost:8080/contacts', 'http URL accepted');
t_eq(pccc24_safe_http_url('javascript:alert(1)'), '', 'javascript scheme rejected');
t_eq(pccc24_safe_http_url('data:text/html,<script>alert(1)</script>'), '', 'data scheme rejected');
t_eq(pccc24_safe_http_url('ftp://example.com/a'), '', 'ftp scheme rejected');
t_eq(pccc24_safe_http_url("https://example.com/a\r\nBcc:evil"), '', 'CRLF URL rejected outright');
t_eq(pccc24_strip_header_breaks("Nguyen Van A\r\nBcc: evil@x.com"), 'Nguyen Van A Bcc: evil@x.com', 'CRLF replaced in headers');

// 5. sanitize_quote_payload
$spam = pccc24_sanitize_quote_payload(['name' => 'Bot', 'phone' => '0901234567', 'website' => 'https://spam.example']);
t_eq($spam['ok'], false, 'honeypot rejected');
t_eq($spam['status'], 400, 'honeypot returns 400');

$badPhone = pccc24_sanitize_quote_payload(['name' => 'Anh A', 'phone' => '12345']);
t_eq($badPhone['ok'], false, 'invalid phone rejected');
t_eq($badPhone['status'], 422, 'invalid phone returns 422');

$okVn = pccc24_sanitize_quote_payload([
    'name'       => "<b>Anh Minh</b>\r\nBcc: x",
    'phone'      => '0982 765 114',
    'need'       => '',
    'note'       => 'Cần 10 bình bột ABC',
    'source_url' => 'javascript:alert(1)',
]);
t_eq($okVn['ok'], true, 'valid VN phone accepted');
t_eq($okVn['data']['name'], 'Anh Minh Bcc: x', 'tags and CRLF stripped from name');
t_eq($okVn['data']['phone'], '0982765114', 'phone normalized');
t_eq($okVn['data']['need'], 'Bình chữa cháy', 'empty need defaults cleanly');
t_eq($okVn['data']['source_url'], '', 'malicious source_url stripped');
t_eq($okVn['data']['status'], 'new', 'initial quote status is new');

$okPlus84 = pccc24_sanitize_quote_payload([
    'name'       => 'Chị Lan',
    'phone'      => '+84901234567',
    'need'       => 'Binh <5kg',
    'note'       => 'gia <5tr, can 10 binh',
    'source_url' => 'https://example.local/san-pham/binh-abc/1',
]);
t_eq($okPlus84['ok'], true, '+84 phone accepted');
t_eq($okPlus84['data']['need'], 'Binh <5kg', 'comparison < preserved in need');
t_eq($okPlus84['data']['note'], 'gia <5tr, can 10 binh', 'comparison < preserved in note');
t_eq($okPlus84['data']['source_url'], 'https://example.local/san-pham/binh-abc/1', 'safe source_url preserved');

// 6. CSV formula injection defense
t_eq(pccc24_csv_cell('=CMD|"/c calc"!A0'), '"\'=CMD|""/c calc""!A0"', 'formula = prefixed and quotes escaped');
t_eq(pccc24_csv_cell('+123'), '"\'+123"', 'formula + prefixed');
t_eq(pccc24_csv_cell(' -123'), '"\' -123"', 'leading whitespace formula - prefixed');
t_eq(pccc24_csv_cell('@SUM(1,2)'), '"\'@SUM(1,2)"', 'formula @ prefixed');
t_eq(pccc24_csv_cell("\tfoo"), "\"'\tfoo\"", 'leading tab neutralized');
t_eq(pccc24_csv_cell("\rbar"), "\"'\rbar\"", 'leading CR neutralized');
$csv = pccc24_format_quote_csv([[
    'id' => 7, 'date' => '2026-12-24 10:00', 'status' => 'quoted',
    'name' => '=HYPERLINK("http://evil","x")', 'phone' => '0982765114',
    'need' => 'Bảo trì', 'note' => 'Báo giá gấp', 'source_url' => 'javascript:alert(1)',
]]);
t_assert(str_starts_with($csv, "\xEF\xBB\xBF"), 'CSV starts with UTF-8 BOM');
t_assert(str_contains($csv, '"Đã báo giá"'), 'CSV maps status key to Vietnamese label');
t_assert(str_contains($csv, '"\'=HYPERLINK(""http://evil"",""x"")"'), 'CSV neutralizes formula payload');
t_assert(!str_contains($csv, 'javascript:'), 'CSV drops unsafe source URL');

// 7. Upload path confinement (vá Path Traversal ở pccc24_upload_webp)
$tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pccc24_upload_test_' . uniqid();
mkdir($tmpBase . DIRECTORY_SEPARATOR . 'pccc24', 0777, true);
$sampleFile = $tmpBase . DIRECTORY_SEPARATOR . 'pccc24' . DIRECTORY_SEPARATOR . 'demo.jpg';
file_put_contents($sampleFile, 'img');
$resolved = pccc24_safe_upload_path(
    'http://localhost:8080/wp-content/uploads/pccc24/demo.jpg',
    'http://localhost:8080/wp-content/uploads',
    $tmpBase
);
t_assert($resolved !== null && realpath($resolved) === realpath($sampleFile), 'valid upload path allowed');
t_eq(pccc24_safe_upload_path('http://localhost:8080/wp-content/uploads/../../wp-config.php', 'http://localhost:8080/wp-content/uploads', $tmpBase), null, 'traversal .. rejected');
t_eq(pccc24_safe_upload_path('http://localhost:8080/wp-content/uploads/%2e%2e/wp-config.php', 'http://localhost:8080/wp-content/uploads', $tmpBase), null, 'encoded traversal %2e%2e rejected');
t_eq(pccc24_safe_upload_path('https://evil.example/wp-content/uploads/pccc24/demo.jpg', 'http://localhost:8080/wp-content/uploads', $tmpBase), null, 'foreign host rejected');
t_eq(pccc24_safe_upload_path('http://localhost:8080/wp-config.php', 'http://localhost:8080/wp-content/uploads', $tmpBase), null, 'non-upload path rejected');
@unlink($sampleFile);
@rmdir($tmpBase . DIRECTORY_SEPARATOR . 'pccc24');
@rmdir($tmpBase);

// 8. JSON-LD builders
$prodLd = pccc24_build_product_json_ld([
    'name' => 'Bình ABC 4kg', 'url' => 'https://example.local/sp/1', 'image' => 'https://example.local/img.jpg',
    'description' => '<b>Chuẩn PCCC</b>', 'price' => 350000,
]);
t_eq($prodLd['@type'], 'Product', 'Product JSON-LD type');
t_eq($prodLd['description'], 'Chuẩn PCCC', 'Product description stripped HTML');
t_eq($prodLd['offers']['price'], 350000, 'Product Offer price included when > 0');
t_eq($prodLd['offers']['priceCurrency'], 'VND', 'Product Offer currency is VND');

$prodNoPrice = pccc24_build_product_json_ld(['name' => 'Hệ thống Sprinkler', 'price' => 0]);
t_assert(!isset($prodNoPrice['offers']), 'No bogus 0 VND offer when price is 0');

$bizLd = pccc24_build_local_business_json_ld([
    'name' => 'PCCC24', 'url' => 'https://example.local/', 'logo' => 'https://example.local/logo.png',
    'telephone' => '0982765114', 'email' => 'a@example.local', 'address' => '262 Đỗ Mười',
    'same_as' => ['https://facebook.com/pccc24', 'javascript:alert(1)'],
]);
t_eq($bizLd['@type'], 'LocalBusiness', 'LocalBusiness JSON-LD type');
t_eq($bizLd['sameAs'], ['https://facebook.com/pccc24'], 'LocalBusiness filters unsafe sameAs');

$bcLd = pccc24_build_breadcrumb_json_ld([['https://example.local/', 'Trang chủ'], [null, 'Liên hệ']]);
t_eq(count($bcLd['itemListElement']), 2, 'BreadcrumbList has 2 items');
t_eq($bcLd['itemListElement'][0]['position'], 1, 'BreadcrumbList starts at position 1');
t_assert(!isset($bcLd['itemListElement'][1]['item']), 'BreadcrumbList omits item when URL null');

echo "\nTotal: $passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
