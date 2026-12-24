<?php
/**
 * Các hàm thuần (không phụ thuộc WordPress global) cho PCCC24 Core & unit test CLI.
 */

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

if (!function_exists('pccc24_quote_statuses')) {
    function pccc24_quote_statuses(): array
    {
        return [
            'new'    => 'Mới',
            'called' => 'Đã gọi',
            'quoted' => 'Đã báo giá',
            'won'    => 'Đã chốt',
            'closed' => 'Đã đóng',
        ];
    }
}

if (!function_exists('pccc24_normalize_quote_status')) {
    function pccc24_normalize_quote_status($status): string
    {
        $s = is_string($status) ? trim($status) : '';
        return array_key_exists($s, pccc24_quote_statuses()) ? $s : 'new';
    }
}

if (!function_exists('pccc24_normalize_specs')) {
    function pccc24_normalize_specs($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $name = trim((string) ($entry['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $out[] = [
                'name'    => $name,
                'content' => trim((string) ($entry['content'] ?? '')),
            ];
        }
        return $out;
    }
}

if (!function_exists('pccc24_sanitize_price')) {
    function pccc24_sanitize_price($raw): int
    {
        return max(0, (int) $raw);
    }
}

if (!function_exists('pccc24_strip_header_breaks')) {
    function pccc24_strip_header_breaks(string $s): string
    {
        return trim((string) preg_replace('/[\r\n]+/', ' ', $s));
    }
}

if (!function_exists('pccc24_strip_html_tags')) {
    function pccc24_strip_html_tags(string $s): string
    {
        // Gỡ thẻ HTML thật nhưng giữ lại dấu so sánh như "gia <5tr, can 10 binh"
        $noCtrl = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s);
        return (string) preg_replace('/<\/?[a-zA-Z][^>]*>/', '', $noCtrl);
    }
}

if (!function_exists('pccc24_safe_http_url')) {
    function pccc24_safe_http_url(string $url): string
    {
        if (preg_match('/[\r\n\0]/', $url)) {
            return '';
        }
        $u = trim($url);
        if ($u === '' || !filter_var($u, FILTER_VALIDATE_URL)) {
            return '';
        }
        $parts = parse_url($u);
        if (!is_array($parts)) {
            return '';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = (string) ($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return '';
        }
        return $u;
    }
}

if (!function_exists('pccc24_sanitize_quote_payload')) {
    function pccc24_sanitize_quote_payload(array $input): array
    {
        if (trim((string) ($input['website'] ?? '')) !== '') {
            return [
                'ok'      => false,
                'code'    => 'spam_detected',
                'message' => 'Yêu cầu không hợp lệ.',
                'status'  => 400,
            ];
        }

        $name  = mb_substr(pccc24_strip_header_breaks(pccc24_strip_html_tags((string) ($input['name'] ?? ''))), 0, 100, 'UTF-8');
        $phone = (string) preg_replace('/[^0-9+]/', '', (string) ($input['phone'] ?? ''));
        $need  = mb_substr(pccc24_strip_header_breaks(pccc24_strip_html_tags((string) ($input['need'] ?? ''))), 0, 100, 'UTF-8');
        if ($need === '') {
            $need = 'Bình chữa cháy';
        }
        $note       = mb_substr(trim(pccc24_strip_html_tags((string) ($input['note'] ?? ''))), 0, 1000, 'UTF-8');
        $source_url = pccc24_safe_http_url((string) ($input['source_url'] ?? ''));

        if ($name === '' || !preg_match('/^(0|\+84)\d{8,10}$/', $phone)) {
            return [
                'ok'      => false,
                'code'    => 'invalid_input',
                'message' => 'Vui lòng nhập họ tên và số điện thoại hợp lệ.',
                'status'  => 422,
            ];
        }

        return [
            'ok'   => true,
            'data' => [
                'name'       => $name,
                'phone'      => $phone,
                'need'       => $need,
                'note'       => $note,
                'source_url' => $source_url,
                'status'     => 'new',
            ],
        ];
    }
}

if (!function_exists('pccc24_csv_cell')) {
    function pccc24_csv_cell(string $value): string
    {
        $v = str_replace("\0", '', $value);
        // Chống CSV formula injection khi mở bằng Excel / Google Sheets.
        if (preg_match('/^(?:[\t\r\n]|[\s]*[=+\-@])/', $v)) {
            $v = "'" . $v;
        }
        return '"' . str_replace('"', '""', $v) . '"';
    }
}

if (!function_exists('pccc24_format_quote_csv')) {
    function pccc24_format_quote_csv(array $rows): string
    {
        $statuses = pccc24_quote_statuses();
        $header   = ['ID', 'Ngày gửi', 'Trạng thái', 'Khách hàng', 'Số điện thoại', 'Nhu cầu', 'Ghi chú', 'Trang gửi'];
        $lines    = [implode(',', array_map('pccc24_csv_cell', $header))];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $stKey   = pccc24_normalize_quote_status($row['status'] ?? 'new');
            $stLabel = $statuses[$stKey] ?? $statuses['new'];
            $cells   = [
                (string) ($row['id'] ?? ''),
                (string) ($row['date'] ?? ''),
                $stLabel,
                (string) ($row['name'] ?? ''),
                (string) ($row['phone'] ?? ''),
                (string) ($row['need'] ?? ''),
                (string) ($row['note'] ?? ''),
                pccc24_safe_http_url((string) ($row['source_url'] ?? '')),
            ];
            $lines[] = implode(',', array_map('pccc24_csv_cell', $cells));
        }

        return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
    }
}

if (!function_exists('pccc24_safe_upload_path')) {
    function pccc24_safe_upload_path(string $url, string $uploads_baseurl, string $uploads_basedir): ?string
    {
        $u = trim($url);
        if ($u === '' || str_contains($u, "\0")) {
            return null;
        }
        $urlParts  = parse_url($u);
        $baseParts = parse_url($uploads_baseurl);
        if (!is_array($urlParts) || !is_array($baseParts)) {
            return null;
        }

        // Nếu URL có host thì phải trùng host với uploads_baseurl.
        $urlHost  = strtolower((string) ($urlParts['host'] ?? ''));
        $baseHost = strtolower((string) ($baseParts['host'] ?? ''));
        if ($urlHost !== '' && $baseHost !== '' && $urlHost !== $baseHost) {
            return null;
        }

        $urlPath  = rawurldecode((string) ($urlParts['path'] ?? ''));
        $basePath = rtrim(rawurldecode((string) ($baseParts['path'] ?? '')), '/');
        if ($urlPath === '' || str_contains($urlPath, "\0")) {
            return null;
        }

        $urlPathNorm = str_replace('\\', '/', $urlPath);
        if ($basePath !== '') {
            if ($urlPathNorm !== $basePath && !str_starts_with($urlPathNorm, $basePath . '/')) {
                return null;
            }
            $rel = ltrim(substr($urlPathNorm, strlen($basePath)), '/');
        } else {
            $rel = ltrim($urlPathNorm, '/');
        }

        if ($rel === '') {
            return null;
        }
        foreach (explode('/', $rel) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') {
                return null;
            }
        }

        $baseDirNorm = rtrim(str_replace('\\', '/', $uploads_basedir), '/');
        if ($baseDirNorm === '') {
            return null;
        }
        $candidate = $baseDirNorm . '/' . $rel;

        $realBase = realpath($baseDirNorm);
        if ($realBase !== false) {
            $realBaseNorm = rtrim(str_replace('\\', '/', $realBase), '/');
            $realFile     = realpath($candidate);
            if ($realFile !== false) {
                $realFileNorm = str_replace('\\', '/', $realFile);
                if (!str_starts_with($realFileNorm, $realBaseNorm . '/')) {
                    return null;
                }
                return $realFile;
            }
            $parentReal = realpath(dirname($candidate));
            if ($parentReal !== false) {
                $parentNorm = rtrim(str_replace('\\', '/', $parentReal), '/');
                if ($parentNorm !== $realBaseNorm && !str_starts_with($parentNorm, $realBaseNorm . '/')) {
                    return null;
                }
            }
        }

        return $candidate;
    }
}

if (!function_exists('pccc24_build_product_json_ld')) {
    function pccc24_build_product_json_ld(array $data): array
    {
        $url   = pccc24_safe_http_url((string) ($data['url'] ?? ''));
        $image = pccc24_safe_http_url((string) ($data['image'] ?? ''));
        $price = pccc24_sanitize_price($data['price'] ?? 0);
        $desc  = trim(pccc24_strip_html_tags((string) ($data['description'] ?? '')));

        $ld = [
            '@context' => 'https://schema.org',
            '@type'    => 'Product',
            'name'     => trim((string) ($data['name'] ?? '')),
            'brand'    => [
                '@type' => 'Organization',
                'name'  => trim((string) ($data['brand'] ?? 'PCCC24')),
            ],
        ];
        if ($url !== '') {
            $ld['url'] = $url;
        }
        if ($image !== '') {
            $ld['image'] = $image;
        }
        if ($desc !== '') {
            $ld['description'] = $desc;
        }
        if ($price > 0) {
            $offer = [
                '@type'         => 'Offer',
                'priceCurrency' => 'VND',
                'price'         => $price,
                'availability'  => 'https://schema.org/InStock',
            ];
            if ($url !== '') {
                $offer['url'] = $url;
            }
            $ld['offers'] = $offer;
        }

        return $ld;
    }
}

if (!function_exists('pccc24_build_local_business_json_ld')) {
    function pccc24_build_local_business_json_ld(array $data): array
    {
        $url  = pccc24_safe_http_url((string) ($data['url'] ?? ''));
        $logo = pccc24_safe_http_url((string) ($data['logo'] ?? ''));
        $same = [];
        foreach ((array) ($data['same_as'] ?? []) as $s) {
            $clean = pccc24_safe_http_url((string) $s);
            if ($clean !== '') {
                $same[] = $clean;
            }
        }

        $ld = [
            '@context' => 'https://schema.org',
            '@type'    => 'LocalBusiness',
            'name'     => trim((string) ($data['name'] ?? 'PCCC24')),
        ];
        if ($url !== '') {
            $ld['url'] = $url;
        }
        if ($logo !== '') {
            $ld['logo']  = $logo;
            $ld['image'] = $logo;
        }
        if (!empty($data['telephone'])) {
            $ld['telephone'] = trim((string) $data['telephone']);
        }
        if (!empty($data['email'])) {
            $ld['email'] = trim((string) $data['email']);
        }
        if (!empty($data['address'])) {
            $ld['address'] = [
                '@type'          => 'PostalAddress',
                'streetAddress'  => trim(pccc24_strip_html_tags((string) $data['address'])),
                'addressCountry' => 'VN',
            ];
        }
        if ($same) {
            $ld['sameAs'] = array_values(array_unique($same));
        }

        return $ld;
    }
}

if (!function_exists('pccc24_build_breadcrumb_json_ld')) {
    function pccc24_build_breadcrumb_json_ld(array $crumbs): array
    {
        $items = [];
        $pos   = 1;
        foreach ($crumbs as $c) {
            if (!is_array($c) || count($c) < 2) {
                continue;
            }
            $name = trim((string) $c[1]);
            if ($name === '') {
                continue;
            }
            $item = [
                '@type'    => 'ListItem',
                'position' => $pos++,
                'name'     => $name,
            ];
            $u = is_string($c[0]) ? pccc24_safe_http_url($c[0]) : '';
            if ($u !== '') {
                $item['item'] = $u;
            }
            $items[] = $item;
        }

        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }
}
