<?php

/** Business purpose: convert public content into ordered, privacy-aware index elements. Technical behavior: parse supported HTML and Gutenberg blocks, track UTF-8 coordinates and heading ancestry, and blank sensitive text. */
declare(strict_types=1);

namespace MySeoForAll\Index;

final class ContentElementParser
{
    /** Business purpose: parse one source section into stable index records. Technical behavior: recognize supported tags, calculate source coordinates, attach heading parents, and classify privacy markers. */
    public function parse(string $source, string $section = 'content'): array
    {
        $elements = [];
        $pattern = '~<(h[1-4]|p|li|blockquote|table)\b[^>]*>.*?</\1\s*>|<(img)\b[^>]*(?:/>|>)~is';
        preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE);
        if ($matches[0] === []) {
            $offset = 0;
            foreach (preg_split('/\R/u', $source, -1, PREG_SPLIT_OFFSET_CAPTURE) ?: [] as $line => $part) {
                $text = (string) ($part[0] ?? '');
                $offset = (int) ($part[1] ?? 0);
                if (trim($text) !== '') {
                    $type = $section === 'term_description' ? 'description' : 'p';
                    $elements[] = $this->record($section, count($elements), $type, $text, $source, $offset, (int) $line, (int) $line, null, $text);
                }
                $offset += strlen($text) + strlen("\n");
            }
            return $this->parents($elements);
        }
        foreach ($matches[0] as $i => $match) {
            $raw = (string) $match[0];
            $offset = (int) $match[1];
            $tag = (string) (($matches[1][$i][0] ?? '') !== '' ? ($matches[1][$i][0] ?? '') : ($matches[2][$i][0] ?? ''));
            $tag = strtolower($tag);
            if ($tag === 'li') $tag = 'list';
            if ($tag === 'img') {
                preg_match('/\balt=(?:"([^"]*)"|\'([^\']*)\')/i', $raw, $alt);
                $text = (string) ($alt[1] ?? $alt[2] ?? '');
            } else {
                $text = strip_tags($raw);
            }
            $lineStart = substr_count(substr($source, 0, $offset), "\n");
            $lineEnd = $lineStart + substr_count($raw, "\n");
            $block = $this->blockIndex($source, $offset);
            $elements[] = $this->record($section, count($elements), $tag, $text, $source, $offset, $lineStart, $lineEnd, $block, $raw);
        }
        return $this->parents($elements);
    }

    /** Business purpose: add taxonomy and product sections through the same privacy-safe parser. Technical behavior: emit term_name first and parse descriptions or product excerpts separately with corrected parent indexes. */
    public function parseDocument(array $source, string $objectType): array
    {
        if (in_array($objectType, ['category', 'tag', 'product_category'], true)) {
            $name = (string) ($source['title'] ?? $source['name'] ?? '');
            $result = [$this->record('term_name', 0, 'term_name', $name, $name, 0, 0, 0, null, $name)];
            $description = $this->parse((string) ($source['description'] ?? ''), 'term_description');
            $base = count($result);
            foreach ($description as &$element) {
                if ($element['parent_element_id'] !== null) $element['parent_element_id'] += $base;
            }
            unset($element);
            return $this->reindex(array_merge($result, $description));
        }
        $result = $this->parse((string) ($source['content'] ?? $source['post_content'] ?? ''), 'content');
        if ($objectType === 'product') {
            $short = $this->parse((string) ($source['short_description'] ?? $source['post_excerpt'] ?? ''), 'short_description');
            $base = count($result);
            foreach ($short as &$element) {
                if ($element['parent_element_id'] !== null) $element['parent_element_id'] += $base;
            }
            unset($element);
            $result = array_merge($result, $short);
        }
        return $this->reindex($result);
    }

    /** Business purpose: produce one closed element record. Technical behavior: normalize visible text, compute source coordinates and hashes, and replace sensitive plaintext with an empty value. */
    private function record(string $section, int $index, string $type, string $text, string $source, int $offset, int $line, int $end, ?int $block, string $raw): array
    {
        $visible = trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $normalized = trim(preg_replace('/\s+/u', ' ', $visible) ?? $visible);
        $blocked = $this->privateText($normalized);
        $safe = $blocked ? '' : $normalized;
        $charStart = $this->length(substr($source, 0, $offset));
        $charEnd = $charStart + $this->length($raw);
        return ['section' => $section, 'element_index' => $index, 'element_type' => $type, 'parent_element_id' => null, 'line_start' => $line + 1, 'line_end' => $end + 1, 'char_start' => $charStart, 'char_end' => $charEnd, 'block_index' => $block, 'text_content' => $safe, 'word_count' => $safe === '' ? 0 : count(preg_split('/\s+/u', $safe, -1, PREG_SPLIT_NO_EMPTY) ?: []), 'content_hash' => hash('sha256', $section . '|' . $type . '|' . $safe), 'privacy_status' => $blocked ? 'blocked' : 'clean'];
    }

    /** Business purpose: preserve heading hierarchy for retrieval. Technical behavior: assign headings to their nearest higher-level heading and assign content to the nearest active heading. */
    private function parents(array $elements): array
    {
        $stack = [];
        foreach ($elements as $i => &$element) {
            if (preg_match('/^h([1-4])$/', (string) $element['element_type'], $match) === 1) {
                $depth = (int) $match[1];
                while ($stack && $stack[count($stack) - 1][0] >= $depth) array_pop($stack);
                $element['parent_element_id'] = $stack ? $stack[count($stack) - 1][1] : null;
                $stack[] = [$depth, $i];
            } elseif ($stack) {
                $element['parent_element_id'] = $stack[count($stack) - 1][1];
            }
        }
        unset($element);
        return $elements;
    }

    /** Business purpose: expose Gutenberg block order. Technical behavior: count opening block comments before the element offset and return null for non-Gutenberg content. */
    private function blockIndex(string $source, int $offset): ?int
    {
        $prefix = substr($source, 0, $offset);
        if (preg_match_all('/<!--\s*wp:[^>]+-->/i', $prefix, $matches) === 0) return null;
        return count($matches[0]) - 1;
    }

    /** Business purpose: detect values forbidden from the index. Technical behavior: match email, phone, bearer, API-key, credential URL and PEM markers. */
    private function privateText(string $value): bool
    {
        return preg_match('/(?:[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}|\+?\d[\d ().-]{7,}\d|Bearer\s+\S+|sk-[A-Za-z0-9._-]{8,}|(?:api[_-]?key|token|secret|password)\s*[:=]\s*\S+|https?:\/\/[^\s@]+@|-----BEGIN [A-Z ]+ PRIVATE KEY-----)/iu', $value) === 1;
    }

    /** Business purpose: count UTF-8 coordinates consistently. Technical behavior: use mbstring when available and a Unicode regex fallback otherwise. */
    private function length(string $value): int { return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : (preg_match_all('/./us', $value) ?: 0); }

    /** Business purpose: make combined sections deterministic. Technical behavior: rewrite element indexes after concatenation. */
    private function reindex(array $elements): array { foreach ($elements as $i => &$element) $element['element_index'] = $i; unset($element); return $elements; }
}
