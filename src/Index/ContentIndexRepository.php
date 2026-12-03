<?php

/** Business purpose: persist and query normalized content-index documents and elements. Technical behavior: use wpdb-style persistence when supplied and a deterministic in-memory seam for offline tests. */
declare(strict_types=1);

namespace MySeoForAll\Index;

final class ContentIndexRepository
{
    private array $documents = [];
    private array $elements = [];
    private int $nextDocumentId = 1;
    private int $nextElementId = 1;
    private int $writeCount = 0;

    /** Business purpose: initialize a repository with a database seam. Technical behavior: retain an optional wpdb-compatible object and table prefix. */
    public function __construct(private mixed $db = null, private string $prefix = 'wp_') {}

    /** Business purpose: expose deterministic write accounting. Technical behavior: count inserts, updates and deletes in the active persistence mode. */
    public function writeCount(): int { return $this->writeCount; }

    /** Business purpose: find one source document without cross-type collisions. Technical behavior: query wpdb when present, otherwise match the composite in-memory key. */
    /** Find one indexed document by its stable numeric identifier. */
    public function findDocumentById(int $id): ?array
    {
        if ($id <= 0) return null;
        if ($this->db !== null && method_exists($this->db, 'get_row')) {
            $table = $this->table('myseo_index_documents');
            $format = defined('ARRAY_A') ? constant('ARRAY_A') : 'ARRAY_A';
            return $this->db->get_row($this->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", [$id]), $format) ?: null;
        }
        return $this->documents[$id] ?? null;
    }

    public function findDocument(string $objectType, int $objectId): ?array
    {
        if ($this->db !== null) {
            $table = $this->table('myseo_index_documents');
            if (method_exists($this->db, 'get_row')) {
                $format = defined('ARRAY_A') ? constant('ARRAY_A') : 'ARRAY_A';
                return $this->db->get_row($this->prepare("SELECT * FROM {$table} WHERE object_type = %s AND object_id = %d LIMIT 1", [$objectType, $objectId]), $format) ?: null;
            }
        }
        foreach ($this->documents as $document) if ($document['object_type'] === $objectType && (int) $document['object_id'] === $objectId) return $document;
        return null;
    }

    /** Business purpose: replace a document and its elements atomically. Technical behavior: use wpdb CRUD methods when available and remap parent indexes to generated element IDs. */
    public function upsertDocumentWithElements(array $document, array $elements): int
    {
        $existing = $this->findDocument((string) $document['object_type'], (int) $document['object_id']);
        $document['element_count'] = count($elements);
        $document['word_count'] = array_sum(array_map(static fn ($element): int => (int) ($element['word_count'] ?? 0), $elements));
        if ($this->db !== null && method_exists($this->db, 'insert')) return $this->upsertWpdb($document, $elements, $existing);
        $id = $existing ? (int) $existing['id'] : $this->nextDocumentId++;
        $document['id'] = $id;
        $this->documents[$id] = $document;
        foreach ($this->elements as $elementId => $element) if ((int) $element['document_id'] === $id) unset($this->elements[$elementId]);
        $map = [];
        foreach ($elements as $index => $element) { $elementId = $this->nextElementId++; $map[$index] = $elementId; $element['id'] = $elementId; $element['document_id'] = $id; $this->elements[$elementId] = $element; }
        foreach ($elements as $index => $element) if (is_int($element['parent_element_id'] ?? null) && isset($map[$element['parent_element_id']])) $this->elements[$map[$index]]['parent_element_id'] = $map[$element['parent_element_id']];
        $this->writeCount++;
        return $id;
    }

    /** Business purpose: remove exactly one source object. Technical behavior: delete children by document ID before deleting the composite-key document in either storage mode. */
    public function deleteByObject(string $objectType, int $objectId): void
    {
        $document = $this->findDocument($objectType, $objectId); if (!$document) return;
        $id = (int) $document['id'];
        if ($this->db !== null && method_exists($this->db, 'delete')) { $this->db->delete($this->table('myseo_content_index'), ['document_id' => $id], ['%d']); $this->db->delete($this->table('myseo_index_documents'), ['id' => $id], ['%d']); $this->writeCount++; return; }
        foreach ($this->elements as $elementId => $element) if ((int) $element['document_id'] === $id) unset($this->elements[$elementId]);
        unset($this->documents[$id]); $this->writeCount++;
    }

    /** Business purpose: list indexed sources for retrieval. Technical behavior: apply allowlisted filters against wpdb or memory. */
    public function listDocuments(array $filters = []): array
    {
        if ($this->db !== null && method_exists($this->db, 'get_results')) {
            $where = [];
            $args = [];
            foreach (['object_type' => '%s', 'status' => '%s', 'taxonomy' => '%s'] as $key => $placeholder) {
                if (isset($filters[$key])) { $where[] = "$key = $placeholder"; $args[] = (string) $filters[$key]; }
            }
            if (isset($filters['search']) && trim((string) $filters['search']) !== '') { $where[] = 'title LIKE %s'; $args[] = '%' . trim((string) $filters['search']) . '%'; }
            $limit = max(1, min(1000, (int) ($filters['limit'] ?? 1000)));
            $offset = max(0, (int) ($filters['offset'] ?? 0));
            $sql = "SELECT * FROM {$this->table('myseo_index_documents')}" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT %d OFFSET %d';
            $args[] = $limit; $args[] = $offset;
            $rows = $this->db->get_results($this->prepare($sql, $args), defined('ARRAY_A') ? constant('ARRAY_A') : 'ARRAY_A');
            return is_array($rows) ? $rows : [];
        }
        $result = array_values($this->documents);
        foreach (['object_type', 'status', 'taxonomy'] as $filter) if (isset($filters[$filter])) $result = array_values(array_filter($result, fn ($document): bool => ($document[$filter] ?? null) === $filters[$filter]));
        if (isset($filters['search'])) { $needle = mb_strtolower((string) $filters['search']); $result = array_values(array_filter($result, fn ($document): bool => str_contains(mb_strtolower((string) ($document['title'] ?? '')), $needle))); }
        return array_slice($result, max(0, (int) ($filters['offset'] ?? 0)), max(1, min(1000, (int) ($filters['limit'] ?? 1000))));
    }

    /** Business purpose: retrieve ordered elements for one document. Technical behavior: default to clean rows and apply section/type filters. */
    public function getElements(int $documentId, array $filters = []): array
    {
        if ($this->db !== null && method_exists($this->db, 'get_results')) {
            $where = ['document_id = %d', 'privacy_status = %s']; $args = [$documentId, 'clean'];
            if (($filters['include_blocked'] ?? false) === true) { array_pop($where); array_pop($args); }
            if (isset($filters['section'])) { $where[] = 'section = %s'; $args[] = (string) $filters['section']; }
            if (isset($filters['element_type'])) { $where[] = 'element_type = %s'; $args[] = (string) $filters['element_type']; }
            if (isset($filters['line_start'])) { $where[] = 'line_start >= %d'; $args[] = (int) $filters['line_start']; }
            if (isset($filters['line_end'])) { $where[] = 'line_end <= %d'; $args[] = (int) $filters['line_end']; }
            $sql = "SELECT * FROM {$this->table('myseo_content_index')} WHERE " . implode(' AND ', $where) . ' ORDER BY section, element_index';
            $rows = $this->db->get_results($this->prepare($sql, $args), defined('ARRAY_A') ? constant('ARRAY_A') : 'ARRAY_A'); return is_array($rows) ? $rows : [];
        }
        $result = array_values(array_filter($this->elements, fn ($element): bool => (int) $element['document_id'] === $documentId)); if (($filters['include_blocked'] ?? false) !== true) $result = array_values(array_filter($result, fn ($element): bool => $element['privacy_status'] === 'clean')); if (isset($filters['section'])) $result = array_values(array_filter($result, fn ($element): bool => $element['section'] === $filters['section'])); if (isset($filters['element_type'])) $result = array_values(array_filter($result, fn ($element): bool => ($element['element_type'] ?? null) === $filters['element_type'])); if (isset($filters['line_start'])) $result = array_values(array_filter($result, fn ($element): bool => (int) ($element['line_start'] ?? 0) >= (int) $filters['line_start'])); if (isset($filters['line_end'])) $result = array_values(array_filter($result, fn ($element): bool => (int) ($element['line_end'] ?? 0) <= (int) $filters['line_end'])); usort($result, fn ($a, $b): int => [$a['section'], $a['element_index']] <=> [$b['section'], $b['element_index']]); return $result;
    }

    /** Business purpose: search clean indexed text without exposing blocked content. Technical behavior: use wpdb full-text-compatible matching or a bounded in-memory substring search. */
    public function searchElements(string $query, array $filters = []): array
    {
        $query = trim($query); if ($query === '') return [];
        if ($this->db !== null && method_exists($this->db, 'get_results')) {
            $where = ['e.privacy_status = %s', 'e.text_content LIKE %s']; $args = ['clean', '%' . $query . '%'];
            if (isset($filters['section'])) { $where[] = 'e.section = %s'; $args[] = (string) $filters['section']; }
            $join = '';
            if (isset($filters['taxonomy'])) { $join = ' JOIN ' . $this->table('myseo_index_documents') . ' d ON d.id = e.document_id'; $where[] = 'd.taxonomy = %s'; $args[] = (string) $filters['taxonomy']; }
            $sql = "SELECT e.* FROM {$this->table('myseo_content_index')} e{$join} WHERE " . implode(' AND ', $where) . ' LIMIT %d'; $args[] = max(1, min(100, (int) ($filters['limit'] ?? 100)));
            return (array) $this->db->get_results($this->prepare($sql, $args), defined('ARRAY_A') ? constant('ARRAY_A') : 'ARRAY_A');
        }
        $ids = array_fill_keys(array_map(fn ($document): int => (int) $document['id'], $this->listDocuments($filters)), true); return array_values(array_filter($this->elements, fn ($element): bool => isset($ids[(int) $element['document_id']]) && $element['privacy_status'] === 'clean' && stripos((string) $element['text_content'], $query) !== false));
    }

    /** Business purpose: expose storage counters for deterministic tests. Technical behavior: return aggregate document and element counts. */
    public function counts(): array { return ['documents' => count($this->documents), 'elements' => count($this->elements)]; }

    /** Business purpose: persist a document and its elements through wpdb. Technical behavior: update metadata, replace child rows and map parent references after insert IDs are known. */
    private function upsertWpdb(array $document, array $elements, ?array $existing): int
    {
        $documents = $this->table('myseo_index_documents'); $children = $this->table('myseo_content_index'); $id = $existing ? (int) $existing['id'] : 0;
        $data = $document; unset($data['id']);
        if ($existing) $this->db->update($documents, $data, ['id' => $id]); else { $this->db->insert($documents, $data); $id = (int) ($this->db->insert_id ?? 0); }
        if ($id <= 0) $id = $this->nextDocumentId++;
        if (method_exists($this->db, 'delete')) $this->db->delete($children, ['document_id' => $id], ['%d']);
        $map = [];
        foreach ($elements as $index => $element) { $parent = $element['parent_element_id'] ?? null; unset($element['id'], $element['parent_element_id']); $element['document_id'] = $id; $this->db->insert($children, $element); $map[$index] = (int) ($this->db->insert_id ?? 0); }
        foreach ($elements as $index => $element) if (is_int($element['parent_element_id'] ?? null) && isset($map[$index], $map[$element['parent_element_id']]) && method_exists($this->db, 'update')) $this->db->update($children, ['parent_element_id' => $map[$element['parent_element_id']]], ['id' => $map[$index]]);
        $this->writeCount++; return $id;
    }

    /** Business purpose: build a prepared SQL statement when wpdb supports it. Technical behavior: delegate formatting to wpdb and fall back to the raw query for simple test doubles. */
    private function prepare(string $query, array $args): string { return method_exists($this->db, 'prepare') ? $this->db->prepare($query, ...$args) : $query; }

    /** Business purpose: centralize table naming. Technical behavior: append an approved suffix to the configured WordPress prefix. */
    private function table(string $name): string { return $this->prefix . $name; }
}
