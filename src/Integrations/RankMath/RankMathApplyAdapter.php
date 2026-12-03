<?php
/**
 * Controlled Rank Math write boundary for explicitly confirmed SEO fields.
 *
 * Business purpose: Apply and reverse only the three public SEO fields owned by
 * Rank Math after a bounded snapshot has been persisted.
 * Technical description: Use injected read/write/delete seams so all behavior
 * remains deterministic and offline-testable.
 */
namespace MySeoForAll\Integrations\RankMath;

final class RankMathApplyAdapter
{
    public const ALLOWED_FIELDS = ['title', 'meta_description', 'canonical'];

    private const KEYS = [
        'title' => 'rank_math_title',
        'meta_description' => 'rank_math_description',
        'canonical' => 'rank_math_canonical_url',
    ];

    /** Configure platform and plugin snapshot seams for one controlled write boundary. */
    public function __construct(
        private $reader = null,
        private $writer = null,
        private $deleter = null,
        private $snapshotReader = null,
        private $snapshotWriter = null,
        private $snapshotDeleter = null
    ) {}

    /** Apply one allowlisted value after recording the exact prior presence state. */
    public function apply(int $postId, string $field, string $value): array
    {
        $key = $this->resolve($postId, $field, $value);
        if ($key === null) {
            return $this->error('unsupported_field', $field);
        }

        try {
            $before = is_callable($this->reader) ? ($this->reader)($postId, $key) : null;
            if ($before !== null && !is_string($before)) {
                return $this->error('unreadable', $field);
            }
            $snapshot = ['version' => 1, 'post_id' => $postId, 'field' => $field, 'exists' => $before !== null, 'value' => $before];
            if (!is_callable($this->snapshotWriter) || ($this->snapshotWriter)($postId, $field, $snapshot) !== true) {
                return $this->error('snapshot_failed', $field);
            }
            if (!is_callable($this->writer) || ($this->writer)($postId, $key, $value) !== true) {
                return $this->error('write_failed', $field);
            }
            $after = is_callable($this->reader) ? ($this->reader)($postId, $key) : null;
            if ($after !== $value) {
                return $this->error('verify_failed', $field);
            }
        } catch (\Throwable) {
            return $this->error('storage_failed', $field);
        }

        return ['status' => 'ok', 'code' => 'saved', 'field' => $field, 'message' => 'Đã lưu vào Rank Math.'];
    }

    /** Restore the latest field snapshot and consume it only after verification. */
    public function rollback(int $postId, string $field): array
    {
        if ($postId <= 0 || !in_array($field, self::ALLOWED_FIELDS, true)) {
            return $this->error('unsupported_field', $field);
        }
        $key = self::KEYS[$field];
        try {
            $snapshot = is_callable($this->snapshotReader) ? ($this->snapshotReader)($postId, $field) : null;
            if (!is_array($snapshot) || ($snapshot['version'] ?? null) !== 1 || ($snapshot['post_id'] ?? null) !== $postId
                || ($snapshot['field'] ?? null) !== $field || !is_bool($snapshot['exists'] ?? null) || !array_key_exists('value', $snapshot)) {
                return $this->error('no_rollback_snapshot', $field);
            }
            $exists = $snapshot['exists'] === true;
            $old = $snapshot['value'] ?? null;
            if ($exists ? (!is_string($old) || strlen($old) > 8192) : $old !== null) {
                return $this->error('invalid_snapshot', $field);
            }
            $changed = $exists
                ? (is_callable($this->writer) && ($this->writer)($postId, $key, $old) === true)
                : (is_callable($this->deleter) && ($this->deleter)($postId, $key) === true);
            if (!$changed) {
                return $this->error('write_failed', $field);
            }
            $after = is_callable($this->reader) ? ($this->reader)($postId, $key) : null;
            if (($exists && $after !== $old) || (!$exists && $after !== null)) {
                return $this->error('verify_failed', $field);
            }
            if (!is_callable($this->snapshotDeleter) || ($this->snapshotDeleter)($postId, $field) !== true) {
                return $this->error('snapshot_cleanup_failed', $field);
            }
        } catch (\Throwable) {
            return $this->error('storage_failed', $field);
        }

        return ['status' => 'ok', 'code' => 'rolled_back', 'field' => $field, 'message' => 'Đã khôi phục bản snapshot Rank Math.'];
    }

    /** Return the fixed Rank Math key only for a valid public field and bounded value. */
    private function resolve(int $postId, string $field, string $value): ?string
    {
        if ($postId <= 0 || !isset(self::KEYS[$field]) || trim($value) === ''
            || preg_match('//u', $value) !== 1 || preg_match('/<[^>]*>|javascript:|[\p{Cc}]/iu', $value) !== 0) {
            return null;
        }
        if ($field === 'canonical' && (strlen($value) > 2048 || filter_var($value, FILTER_VALIDATE_URL) === false || !preg_match('#^https?://#i', $value))) {
            return null;
        }
        if ($field !== 'canonical' && preg_match_all('/./us', $value) > ($field === 'title' ? 300 : 1000)) {
            return null;
        }
        return self::KEYS[$field];
    }

    /** Build a closed public result without exposing storage details. */
    private function error(string $code, string $field): array
    {
        return ['status' => 'error', 'code' => $code, 'field' => $field, 'message' => 'Không thể hoàn tất thao tác Rank Math.'];
    }
}
