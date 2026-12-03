<?php

declare(strict_types=1);

namespace MySeoForAll\SEO\Analysis;

use MySeoForAll\SEO\Context\SeoContext;

/**
 * Analyze normalized SEO context using deterministic, local-only rules.
 */
final class LocalSeoAnalyzer
{
    private const TITLE_MIN = 30;
    private const TITLE_MAX = 60;
    private const META_MIN = 70;
    private const META_MAX = 160;

    /** @var array<string,int> Stable registry order for equal-severity findings. */
    private const CODE_ORDER = [
        'title_missing' => 10, 'title_invalid' => 11, 'content_missing' => 20, 'content_invalid' => 21,
        'product_fields_missing' => 30, 'product_fields_invalid' => 31,
        'variation_relationship_missing' => 35, 'variation_relationship_invalid' => 36, 'variation_id_conflict' => 37,
        'offer_invalid' => 40, 'offer_mismatch' => 41, 'title_length' => 50,
        'meta_description_missing' => 60, 'meta_description_invalid' => 61, 'meta_description_length' => 70,
        'heading_primary_count' => 80, 'heading_hierarchy' => 81, 'heading_structure_missing' => 82,
        'canonical_missing' => 90, 'canonical_invalid' => 91, 'internal_links_missing' => 100,
        'internal_links_invalid' => 101, 'internal_links_external_only' => 102,
        'internal_link_anchor_missing' => 103, 'image_alt_missing' => 110,
    ];

    /**
     * Analyze one normalized object and return a stable, bounded finding list.
     * @return list<array{code:string,severity:string,message:string,field:string,evidence:mixed,suggested_fix:string}>
     */
    public function analyze(SeoContext $context): array
    {
        $findings = [];
        $titleValue = $context->get('title');
        $metaValue = $context->get('meta_description');
        $contentValue = $context->get('content');
        $title = $this->scalarText($titleValue);
        $meta = $this->scalarText($metaValue);
        $content = $this->scalarText($contentValue);

        if ($titleValue !== null && !is_scalar($titleValue)) {
            $findings[] = $this->finding('title_invalid', 'warning', 'Tiêu đề SEO có kiểu dữ liệu không hợp lệ.', 'title', ['reason' => 'type']);
        } elseif ($title === '') {
            $findings[] = $this->finding('title_missing', 'blocker', 'Thiếu tiêu đề SEO.', 'title', null);
        } elseif (($length = $this->textLength($title)) < self::TITLE_MIN || $length > self::TITLE_MAX) {
            $findings[] = $this->finding('title_length', 'warning', 'Độ dài tiêu đề SEO nằm ngoài khoảng khuyến nghị.', 'title', $length);
        }
        if ($metaValue !== null && !is_scalar($metaValue)) {
            $findings[] = $this->finding('meta_description_invalid', 'warning', 'Meta description có kiểu dữ liệu không hợp lệ.', 'meta_description', ['reason' => 'type']);
        } elseif ($meta === '') {
            $findings[] = $this->finding('meta_description_missing', 'warning', 'Thiếu meta description.', 'meta_description', null);
        } elseif (($length = $this->textLength($meta)) < self::META_MIN || $length > self::META_MAX) {
            $findings[] = $this->finding('meta_description_length', 'warning', 'Độ dài meta description nằm ngoài khoảng khuyến nghị.', 'meta_description', $length);
        }
        if ($contentValue !== null && !is_scalar($contentValue)) {
            $findings[] = $this->finding('content_invalid', 'warning', 'Nội dung có kiểu dữ liệu không hợp lệ.', 'content', ['reason' => 'type']);
        } elseif (trim((string) preg_replace('/\s+/', ' ', strip_tags($content))) === '') {
            $findings[] = $this->finding('content_missing', 'blocker', 'Không có nội dung để phân tích.', 'content', null);
        }

        $this->appendHeadingFinding($findings, $content);
        $this->appendCanonicalFinding($findings, $context);
        $this->appendImageFindings($findings, $context);
        $this->appendInternalLinkFinding($findings, $context);
        $this->appendProductFindings($findings, $context);

        usort($findings, static function (array $left, array $right): int {
            $severity = ['blocker' => 0, 'warning' => 1, 'info' => 2];
            $result = ($severity[$left['severity']] ?? 99) <=> ($severity[$right['severity']] ?? 99);
            if ($result !== 0) return $result;
            $result = (self::CODE_ORDER[$left['code']] ?? 999) <=> (self::CODE_ORDER[$right['code']] ?? 999);
            if ($result !== 0) return $result;
            $result = strcmp($left['field'], $right['field']);
            if ($result !== 0) return $result;
            return strcmp((string) json_encode($left['evidence'], JSON_UNESCAPED_UNICODE), (string) json_encode($right['evidence'], JSON_UNESCAPED_UNICODE));
        });
        return $findings;
    }

    /** Add findings for primary heading count and skipped levels in supplied markup. */
    private function appendHeadingFinding(array &$findings, string $content): void
    {
        $safeContent = preg_replace('/<!--.*?-->|<script\b[^>]*>.*?<\/script\s*>/is', '', $content) ?? '';
        preg_match_all('/<h1\b[^>]*>/i', $safeContent, $h1);
        preg_match_all('/<h([1-6])\b[^>]*>/i', $safeContent, $headings);
        if (count($h1[0]) !== 1) {
            $findings[] = $this->finding('heading_primary_count', 'warning', 'Nội dung nên có đúng một thẻ H1.', 'content', count($h1[0]));
        }
        $levels = array_map('intval', $headings[1] ?? []);
        for ($index = 1, $count = count($levels); $index < $count; $index++) {
            if ($levels[$index] > $levels[$index - 1] + 1) {
                $findings[] = $this->finding('heading_hierarchy', 'warning', 'Cấu trúc heading bị nhảy cấp khi đi sâu.', 'content', ['from' => $levels[$index - 1], 'to' => $levels[$index]]);
                break;
            }
        }
        if ($content !== '' && $levels === []) {
            $findings[] = $this->finding('heading_structure_missing', 'info', 'Chưa phát hiện cấu trúc heading trong nội dung.', 'content', 0);
        }
    }

    /** Check public and canonical URL syntax without fetching either URL. */
    private function appendCanonicalFinding(array &$findings, SeoContext $context): void
    {
        $url = trim($this->scalarText($context->get('url', '')));
        $canonical = trim($this->scalarText($context->get('canonical', '')));
        if ($url !== '' && !$this->isPublicUrl($url)) {
            $findings[] = $this->finding('canonical_invalid', 'warning', 'URL công khai không hợp lệ để phân tích canonical.', 'url', ['reason' => 'invalid_public_url']);
            return;
        }
        if ($url !== '' && $canonical === '') {
            $findings[] = $this->finding('canonical_missing', 'warning', 'Có URL công khai nhưng chưa có canonical.', 'canonical', ['reason' => 'missing']);
            return;
        }
        if ($canonical !== '' && !$this->isPublicUrl($canonical)) {
            $findings[] = $this->finding('canonical_invalid', 'warning', 'Canonical phải là URL HTTP(S) tuyệt đối hợp lệ.', 'canonical', ['reason' => 'invalid_canonical']);
        }
    }

    /** Count images without usable alternative text. */
    private function appendImageFindings(array &$findings, SeoContext $context): void
    {
        $images = $context->get('images', []);
        if (!is_array($images)) return;
        $missing = 0;
        foreach ($images as $image) {
            if (!is_array($image) || trim($this->scalarText($image['alt'] ?? '')) === '') $missing++;
        }
        if ($missing > 0) {
            $findings[] = $this->finding('image_alt_missing', 'warning', 'Một hoặc nhiều hình ảnh thiếu alt text.', 'images', $missing);
        }
    }

    /** Check supplied links without assuming missing base URL means internal. */
    private function appendInternalLinkFinding(array &$findings, SeoContext $context): void
    {
        $links = $context->get('internal_links', []);
        if (!is_array($links)) {
            $findings[] = $this->finding('internal_links_invalid', 'warning', 'Dữ liệu liên kết nội bộ không hợp lệ.', 'internal_links', ['reason' => 'not_list']);
            return;
        }
        if ($links === []) {
            $findings[] = $this->finding('internal_links_missing', 'info', 'Chưa có liên kết nội bộ được cung cấp để phân tích.', 'internal_links', 0);
            return;
        }
        $baseHost = $this->urlHost(trim($this->scalarText($context->get('url', ''))));
        $invalid = $external = $emptyAnchor = $internal = 0;
        foreach ($links as $link) {
            if (!is_array($link)) { $invalid++; continue; }
            $url = trim($this->scalarText($link['url'] ?? ''));
            if ($url === '' || !$this->isPublicUrl($url)) { $invalid++; continue; }
            if (trim($this->scalarText($link['anchor'] ?? '')) === '') $emptyAnchor++;
            if ($baseHost !== '' && $this->urlHost($url) === $baseHost) $internal++; else $external++;
        }
        if ($invalid > 0) $findings[] = $this->finding('internal_links_invalid', 'warning', 'Một hoặc nhiều liên kết có URL không hợp lệ.', 'internal_links', $invalid);
        if ($emptyAnchor > 0) $findings[] = $this->finding('internal_link_anchor_missing', 'info', 'Một hoặc nhiều liên kết thiếu anchor text.', 'internal_links', $emptyAnchor);
        if ($baseHost !== '' && $internal === 0 && $external > 0) {
            $findings[] = $this->finding('internal_links_external_only', 'info', 'Chỉ có liên kết ngoài; chưa xác định được liên kết nội bộ.', 'internal_links', $external);
        }
    }

    /** Check product commerce fields and variation relationship structure without mutation. */
    private function appendProductFindings(array &$findings, SeoContext $context): void
    {
        $type = $this->scalarText($context->get('type', ''));
        if (!in_array($type, ['product', 'variation'], true)) return;
        $missing = [];
        $invalid = [];
        foreach (['sku', 'price', 'stock'] as $field) {
            $value = $context->get($field);
            if ($value === null || $value === '') {
                $missing[] = $field;
                continue;
            }
            $valid = match ($field) {
                'sku' => is_string($value) && trim($value) !== '',
                'price' => $this->canonicalDecimal($value) !== null,
                'stock' => is_int($value),
                default => false,
            };
            if (!$valid) $invalid[] = $field;
        }
        if ($missing !== []) {
            $findings[] = $this->finding('product_fields_missing', 'blocker', 'Sản phẩm còn thiếu dữ liệu thương mại cần kiểm tra.', 'product', $missing);
        }
        if ($invalid !== []) {
            $findings[] = $this->finding('product_fields_invalid', 'warning', 'Dữ liệu thương mại của sản phẩm có kiểu hoặc định dạng không hợp lệ.', 'product', $invalid); 
        }
        $offer = $context->get('offer');
        if ($offer !== null) {
            if (!is_array($offer) || !array_key_exists('price', $offer) || !array_key_exists('currency', $offer) || !array_key_exists('availability', $offer)) {
                $findings[] = $this->finding('offer_invalid', 'warning', 'Offer thiếu trường bắt buộc hoặc sai kiểu dữ liệu.', 'offer', ['reason' => 'shape']);
            } elseif (!is_scalar($offer['price']) || !is_scalar($offer['currency']) || !is_scalar($offer['availability'])) {
                $findings[] = $this->finding('offer_invalid', 'warning', 'Offer có trường không thuộc kiểu scalar.', 'offer', ['reason' => 'type']);
            } elseif (($offerPrice = $this->canonicalDecimal($offer['price'])) === null) {
                $findings[] = $this->finding('offer_invalid', 'warning', 'Offer có giá decimal không hợp lệ.', 'offer', ['reason' => 'price']);
            } elseif (($productPrice = $this->canonicalDecimal($context->get('price'))) !== null && $productPrice !== $offerPrice) {
                $findings[] = $this->finding('offer_mismatch', 'warning', 'Giá offer không khớp với giá sản phẩm được cung cấp.', 'offer', ['reason' => 'price_conflict']);
            }
        }
        if ($type !== 'variation') return;
        $variation = $context->get('variation');
        if (!is_array($variation) || !array_key_exists('id', $variation) || !array_key_exists('parent_id', $variation)) {
            $findings[] = $this->finding('variation_relationship_missing', 'blocker', 'Variation thiếu quan hệ parent hợp lệ.', 'variation', ['reason' => 'missing']);
            return;
        }
        if (!is_int($variation['id']) || !is_int($variation['parent_id']) || $variation['id'] <= 0 || $variation['parent_id'] <= 0 || $variation['id'] === $variation['parent_id']) {
            $findings[] = $this->finding('variation_relationship_invalid', 'blocker', 'Quan hệ parent của variation không hợp lệ.', 'variation', ['reason' => 'invalid']);
        }
        $topLevelId = $context->get('id');
        if (is_int($topLevelId) && $topLevelId > 0 && $topLevelId !== $variation['id']) {
            $findings[] = $this->finding('variation_id_conflict', 'warning', 'ID cấp đầu không khớp với ID của variation.', 'id', ['top_level' => $topLevelId, 'variation' => $variation['id']]);
        }
    }

    /**
     * Build a bounded report shared by MCP and editor surfaces.
     * @return array{findings:list<array<string,mixed>>,groups:array<string,list<array<string,mixed>>>,metrics:array<string,int|float>}
     */
    public function analyzeReport(SeoContext $context): array
    {
        $findings = $this->analyze($context);
        $seo = is_array($context->get('seo', [])) ? $context->get('seo', []) : [];
        $keyword = trim($this->scalarText($context->get('focus_keyword', $seo['focus_keyword'] ?? '')));
        $title = $this->scalarText($context->get('title'));
        $rawContent = $this->scalarText($context->get('content'));
        $content = strip_tags($rawContent);
        $slug = trim($this->scalarText($context->get('slug', $context->get('url', ''))));
        if ($slug !== '' && $this->textLength($slug) > 75) {
            $findings[] = $this->finding('url_too_long', 'warning', 'Đường dẫn/slug dài hơn 75 ký tự.', 'slug', $this->textLength($slug));
        }
        $wordCount = $this->wordCount($content);
        $density = 0.0;
        $contains = static function (string $haystack, string $needle): bool {
            return $needle !== '' && (function_exists('mb_stripos') ? mb_stripos($haystack, $needle) !== false : stripos($haystack, $needle) !== false);
        };
        if ($keyword !== '') {
            $normalizedKeyword = $this->normalizeKeyword($keyword);
            $normalizedSlug = $this->normalizeKeyword($slug);
            $keywordRules = [
                [$title, 'keyword_in_title_missing', 'title'],
                [$this->scalarText($context->get('meta_description')), 'keyword_in_meta_missing', 'meta_description'],
                [$normalizedSlug, 'keyword_in_url_missing', 'slug'],
                [trim(substr($content, 0, 300)), 'keyword_in_intro_missing', 'content'],
                [$content, 'keyword_in_content_missing', 'content'],
            ];
            foreach ($keywordRules as [$haystack, $code, $field]) {
                $needle = $code === 'keyword_in_url_missing' ? $normalizedKeyword : $keyword;
                if ($haystack !== '' && !$contains($haystack, $needle)) $findings[] = $this->finding($code, 'warning', 'Focus keyword chưa xuất hiện ở vị trí được kiểm tra.', $field, $keyword);
            }
            $occurrences = $this->keywordOccurrences($content, $keyword);
            $density = $wordCount > 0 ? round(($occurrences / $wordCount) * 100, 2) : 0.0;
            if ($wordCount > 0 && $occurrences === 0) $findings[] = $this->finding('keyword_density_zero', 'warning', 'Mật độ focus keyword bằng 0.', 'content', $density);
            elseif ($density > 2.5) $findings[] = $this->finding('keyword_density_high', 'warning', 'Mật độ focus keyword vượt ngưỡng 2.5%.', 'content', $density);
            if (!preg_match('/<h[2-4]\b[^>]*>.*?'.preg_quote($keyword, '/').'.*?<\/h[2-4]>/isu', $rawContent)) $findings[] = $this->finding('keyword_in_subheading_missing', 'warning', 'Focus keyword chưa xuất hiện trong subheading.', 'content', $keyword);
        } else {
            $findings[] = $this->finding('focus_keyword_missing', 'warning', 'Chưa cung cấp focus keyword.', 'focus_keyword', null);
        }
        $images = is_array($context->get('images', [])) ? $context->get('images', []) : [];
        $missingAlt = 0; $hasKeywordAlt = false;
        foreach ($images as $image) {
            $alt = is_array($image) ? trim($this->scalarText($image['alt'] ?? '')) : '';
            if ($alt === '') $missingAlt++;
            if ($keyword !== '' && $contains($alt, $keyword)) $hasKeywordAlt = true;
        }
        if ($keyword !== '' && $images !== [] && !$hasKeywordAlt) $findings[] = $this->finding('keyword_in_image_alt_missing', 'warning', 'Không có alt hình ảnh chứa focus keyword.', 'images', $keyword);
        $links = is_array($context->get('links', $context->get('internal_links', []))) ? $context->get('links', $context->get('internal_links', [])) : [];
        $internal = $external = 0; $externalDofollow = false;
        $baseHost = $this->urlHost($this->scalarText($context->get('url', '')));
        foreach ($links as $link) {
            if (!is_array($link) || !$this->isPublicUrl($this->scalarText($link['url'] ?? ''))) continue;
            if ($baseHost !== '' && $this->urlHost($this->scalarText($link['url'])) === $baseHost) $internal++;
            else { $external++; $rel = strtolower($this->scalarText($link['rel'] ?? '')); if (!str_contains($rel, 'nofollow')) $externalDofollow = true; }
        }
        if ($external > 0 && !$externalDofollow) $findings[] = $this->finding('external_dofollow_missing', 'warning', 'Tất cả liên kết ngoài đều nofollow.', 'links', $external);
        $h1 = $h2 = 0;
        preg_match_all('/<h1\b[^>]*>/i', $rawContent, $m1);
        preg_match_all('/<h2\b[^>]*>/i', $rawContent, $m2);
        $h1 = count($m1[0] ?? []); $h2 = count($m2[0] ?? []);
        $paragraphs = preg_split('#\R\s*\R|</p>|<p\b[^>]*>#i', $rawContent) ?: [];
        $longParagraphs = 0;
        foreach ($paragraphs as $paragraph) {
            $plainParagraph = trim(strip_tags((string) $paragraph));
            if ($plainParagraph !== '' && $this->wordCount($plainParagraph) > 120) $longParagraphs++;
        }
        if ($longParagraphs > 0) $findings[] = $this->finding('paragraph_too_long', 'warning', 'Có đoạn văn dài hơn 120 từ.', 'content', $longParagraphs);
        if ($wordCount >= 300 && $h2 === 0) $findings[] = $this->finding('long_content_missing_h2', 'warning', 'Nội dung dài chưa có H2.', 'content', $wordCount);
        $media = $context->get('media', []);
        $hasMedia = $images !== [] || (is_array($media) && $media !== []) || preg_match('/<(img|video|iframe)\b/i', $rawContent) === 1;
        if (!$hasMedia) $findings[] = $this->finding('rich_media_missing', 'info', 'Nội dung chưa có hình ảnh hoặc media.', 'content', null);
        $type = $this->scalarText($context->get('type', 'post'));
        $threshold = $type === 'page' ? 200 : ($type === 'product' ? 100 : 300);
        if ($wordCount > 0 && $wordCount < $threshold) $findings[] = $this->finding('content_word_count_low', 'warning', 'Số từ nội dung thấp hơn ngưỡng khuyến nghị.', 'content', ['actual' => $wordCount, 'minimum' => $threshold]);
        if ($title !== '' && $keyword !== '' && $contains($title, $keyword) && mb_strlen($title) > 0 && mb_stripos($title, $keyword) >= (int) ceil(mb_strlen($title) / 2)) $findings[] = $this->finding('keyword_not_in_title_start', 'info', 'Focus keyword không nằm ở nửa đầu tiêu đề.', 'title', $keyword);
        if ($title !== '' && !preg_match('/\d/u', $title)) $findings[] = $this->finding('title_missing_number', 'info', 'Tiêu đề chưa có chữ số.', 'title', null);
        $powerWords = ['hướng dẫn', 'bí quyết', 'tối ưu', 'chi tiết', 'hiệu quả', 'ultimate', 'guide', 'best', 'complete', 'proven', 'essential'];
        $hasPower = false; foreach ($powerWords as $power) if ($contains($title, $power)) { $hasPower = true; break; }
        if ($title !== '' && !$hasPower) $findings[] = $this->finding('title_missing_power_word', 'info', 'Tiêu đề chưa có power word.', 'title', null);
        $groups = ['basic_seo' => [], 'additional' => [], 'title_readability' => [], 'content_readability' => []];
        foreach ($findings as $finding) $groups[$this->groupForCode((string) ($finding['code'] ?? ''))][] = $finding;
        return ['findings' => array_values($findings), 'groups' => $groups, 'metrics' => [
            'word_count' => $wordCount, 'keyword_density' => $density, 'h1_count' => $h1, 'h2_count' => $h2,
            'internal_links' => $internal, 'external_links' => $external, 'images_missing_alt' => $missingAlt, 'long_paragraphs' => $longParagraphs,
        ]];
    }

    /** Map every finding code to one stable report group. */
    private function groupForCode(string $code): string
    {
        $basic = ['focus_keyword_missing', 'title_missing', 'title_invalid', 'meta_description_missing', 'meta_description_invalid', 'meta_description_length', 'content_missing', 'content_invalid', 'keyword_in_title_missing', 'keyword_in_meta_missing', 'keyword_in_url_missing', 'keyword_in_intro_missing', 'keyword_in_content_missing', 'content_word_count_low'];
        $title = ['title_length', 'keyword_not_in_title_start', 'title_missing_number', 'title_missing_power_word'];
        $content = ['paragraph_too_long', 'h1_missing', 'h1_multiple', 'heading_skipped_level', 'long_content_missing_h2', 'rich_media_missing', 'heading_primary_count', 'heading_hierarchy', 'heading_structure_missing'];
        if (in_array($code, $title, true)) return 'title_readability';
        if (in_array($code, $content, true)) return 'content_readability';
        if (in_array($code, $basic, true)) return 'basic_seo';
        return 'additional';
    }

    /** Normalize Vietnamese and ASCII keyword text for slug comparisons. */
    private function normalizeKeyword(string $value): string
    {
        $value = trim($value);
        $value = strtr($value, [
            'đ' => 'd', 'Đ' => 'D',
            'á' => 'a', 'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a', 'ă' => 'a', 'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a', 'â' => 'a', 'ấ' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
            'é' => 'e', 'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e', 'ê' => 'e', 'ế' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
            'í' => 'i', 'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o', 'ô' => 'o', 'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o', 'ơ' => 'o', 'ớ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u', 'ư' => 'u', 'ứ' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
            'ý' => 'y', 'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
            'Á' => 'A', 'À' => 'A', 'Ả' => 'A', 'Ã' => 'A', 'Ạ' => 'A', 'Ă' => 'A', 'Ắ' => 'A', 'Ằ' => 'A', 'Ẳ' => 'A', 'Ẵ' => 'A', 'Ặ' => 'A', 'Â' => 'A', 'Ấ' => 'A', 'Ầ' => 'A', 'Ẩ' => 'A', 'Ẫ' => 'A', 'Ậ' => 'A',
            'É' => 'E', 'È' => 'E', 'Ẻ' => 'E', 'Ẽ' => 'E', 'Ẹ' => 'E', 'Ê' => 'E', 'Ế' => 'E', 'Ề' => 'E', 'Ể' => 'E', 'Ễ' => 'E', 'Ệ' => 'E',
            'Í' => 'I', 'Ì' => 'I', 'Ỉ' => 'I', 'Ĩ' => 'I', 'Ị' => 'I',
            'Ó' => 'O', 'Ò' => 'O', 'Ỏ' => 'O', 'Õ' => 'O', 'Ọ' => 'O', 'Ô' => 'O', 'Ố' => 'O', 'Ồ' => 'O', 'Ổ' => 'O', 'Ỗ' => 'O', 'Ộ' => 'O', 'Ơ' => 'O', 'Ớ' => 'O', 'Ờ' => 'O', 'Ở' => 'O', 'Ỡ' => 'O', 'Ợ' => 'O',
            'Ú' => 'U', 'Ù' => 'U', 'Ủ' => 'U', 'Ũ' => 'U', 'Ụ' => 'U', 'Ư' => 'U', 'Ứ' => 'U', 'Ừ' => 'U', 'Ử' => 'U', 'Ữ' => 'U', 'Ự' => 'U',
            'Ý' => 'Y', 'Ỳ' => 'Y', 'Ỷ' => 'Y', 'Ỹ' => 'Y', 'Ỵ' => 'Y',
        ]);
        $transliterated = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) : $value;
        $value = is_string($transliterated) ? strtolower($transliterated) : strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/i', '-', $value) ?? '';
        return trim($value, '-');
    }

    /** Count words deterministically without network or platform helpers. */
    private function wordCount(string $text): int
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($text === '') return 0;
        preg_match_all('/[\p{L}\p{N}]+/u', $text, $matches);
        return count($matches[0] ?? []);
    }

    /** Count case-insensitive keyword occurrences without division by zero. */
    private function keywordOccurrences(string $text, string $keyword): int
    {
        if ($text === '' || $keyword === '') return 0;
        $pattern = '/' . preg_quote($keyword, '/') . '/iu';
        return preg_match_all($pattern, $text, $matches) ?: 0;
    }

    /** Build one bounded finding with the stable six-field public contract. */

    private function finding(string $code, string $severity, string $message, string $field, mixed $evidence, string $suggestedFix = ''): array
    {
        return ['code' => $code, 'severity' => $severity, 'message' => $message, 'field' => $field, 'evidence' => $evidence, 'suggested_fix' => $suggestedFix !== '' ? $suggestedFix : 'Rà soát và cập nhật trường này theo dữ liệu nguồn.'];
    }

    /** Count UTF-8 code points consistently and use a deterministic fallback for invalid input. */
    private function textLength(string $value): int
    {
        if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
        $matches = [];
        if (preg_match_all('/./us', $value, $matches) !== false) return count($matches[0]);
        return strlen($value);
    }

    /** Convert normalized scalar context values to text without inventing object data. */
    private function scalarText(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** Normalize a non-negative decimal string without float conversion for commerce comparison. */
    private function canonicalDecimal(mixed $value): ?string
    {
        if (!is_int($value) && !is_string($value)) return null;
        $text = trim((string) $value);
        if (!preg_match('/^(?:0|[1-9][0-9]*)(?:\\.[0-9]+)?$/', $text)) return null;
        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
        $whole = ltrim($whole, '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = rtrim($fraction, '0');
        return $fraction === '' ? $whole : $whole . '.' . $fraction;
    }

    /** Validate an absolute public HTTP(S) URL without DNS or network access. */
    private function isPublicUrl(string $url): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f]/', $url) === 1) return false;
        $parts = parse_url($url);
        return is_array($parts) && isset($parts['scheme'], $parts['host']) && in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true) && !isset($parts['user'], $parts['pass']) && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /** Extract a normalized hostname for same-host link classification. */
    private function urlHost(string $url): string
    {
        $parts = parse_url($url);
        return is_array($parts) && isset($parts['host']) ? strtolower((string) $parts['host']) : '';
    }
}
