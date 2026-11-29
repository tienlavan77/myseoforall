<?php

/** Business purpose: define and install normalized content-index tables. Technical behavior: emit dbDelta-compatible SQL and persist a non-autoloaded schema version. */
declare(strict_types=1);

namespace MySeoForAll\Index;

use MySeoForAll\Infrastructure\WordPress\OptionStore;

final class ContentIndexSchema
{
    public const VERSION = 1;
    public const OPTION_KEY = 'myseo_content_index_schema_version';

    /** Business purpose: expose deterministic table DDL for activation and offline review. Technical behavior: return two SQL statements with the document foreign-key boundary represented by document_id only. */
    public static function statements(string $prefix = 'wp_'): array
    {
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '', $prefix) ?: 'wp_';
        return [
            'documents' => "CREATE TABLE {$prefix}myseo_index_documents (id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT, object_type VARCHAR(32) NOT NULL, object_id BIGINT(20) UNSIGNED NOT NULL, taxonomy VARCHAR(32) NULL DEFAULT NULL, title VARCHAR(255) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'publish', source_hash CHAR(64) NOT NULL, element_count INT(10) UNSIGNED NOT NULL DEFAULT 0, word_count INT(10) UNSIGNED NOT NULL DEFAULT 0, index_status VARCHAR(20) NOT NULL DEFAULT 'ready', source_updated_at DATETIME NULL DEFAULT NULL, indexed_at DATETIME NOT NULL, PRIMARY KEY  (id), UNIQUE KEY uniq_object (object_type,object_id), KEY idx_type_status (object_type,status), KEY idx_taxonomy (taxonomy)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",
            'elements' => "CREATE TABLE {$prefix}myseo_content_index (id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT, document_id BIGINT(20) UNSIGNED NOT NULL, section VARCHAR(32) NOT NULL DEFAULT 'content', element_index INT(10) UNSIGNED NOT NULL, element_type VARCHAR(20) NOT NULL, parent_element_id BIGINT(20) UNSIGNED NULL DEFAULT NULL, line_start INT(10) UNSIGNED NOT NULL DEFAULT 1, line_end INT(10) UNSIGNED NOT NULL DEFAULT 1, char_start INT(10) UNSIGNED NOT NULL DEFAULT 0, char_end INT(10) UNSIGNED NOT NULL DEFAULT 0, block_index INT(10) UNSIGNED NULL DEFAULT NULL, text_content MEDIUMTEXT NOT NULL, word_count INT(10) UNSIGNED NOT NULL DEFAULT 0, content_hash CHAR(64) NOT NULL, privacy_status VARCHAR(20) NOT NULL DEFAULT 'clean', PRIMARY KEY  (id), KEY idx_doc_order (document_id,section,element_index), KEY idx_doc_lines (document_id,section,line_start,line_end), KEY idx_element_type (element_type), FULLTEXT KEY ft_text_content (text_content)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",
        ];
    }

    /** Business purpose: install or upgrade both index tables safely during activation. Technical behavior: call dbDelta when available, otherwise an injected wpdb query seam, and update the schema option only after success. */
    public static function install($wpdb = null, ?OptionStore $options = null): bool
    {
        if (!function_exists('dbDelta') && defined('ABSPATH') && is_string(ABSPATH)) {
            $upgrade = ABSPATH . 'wp-admin/includes/upgrade.php';
            if (is_file($upgrade)) require_once $upgrade;
        }
        $wpdb ??= $GLOBALS['wpdb'] ?? null;
        $prefix = is_object($wpdb) && isset($wpdb->prefix) ? (string) $wpdb->prefix : 'wp_';
        $ok = true;
        foreach (self::statements($prefix) as $sql) {
            if (function_exists('dbDelta')) $ok = $ok && dbDelta($sql) !== false;
            elseif (is_object($wpdb) && is_callable($wpdb->query ?? null)) $ok = $ok && ($wpdb->query)($sql) !== false;
            elseif (is_object($wpdb) && method_exists($wpdb, 'query')) $ok = $ok && $wpdb->query($sql) !== false;
        }
        $options ??= new OptionStore();
        if ($ok) $options->update(self::OPTION_KEY, self::VERSION);
        return $ok;
    }
}
