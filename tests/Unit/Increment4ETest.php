<?php
/**
 * Offline behavior tests for the controlled Rank Math apply boundary.
 *
 * Business purpose: prove allowlist, snapshot ordering, verification, rollback,
 * and ownership routing without WordPress, database, network, or DNS access.
 */
declare(strict_types=1);

namespace MySeoForAll\Tests\Unit;

use MySeoForAll\Integrations\RankMath\RankMathApplyAdapter;
use MySeoForAll\SEO\Runtime\ApplyController;
use MySeoForAll\SEO\Runtime\ApplyFingerprint;
use MySeoForAll\SEO\Runtime\ApplyToken;
use PHPUnit\Framework\TestCase;

final class Increment4ETest extends TestCase
{
    /** Record writes by object and key so the tests can distinguish each storage destination. */
    private function adapter(array &$values, array &$snapshots, array &$events): RankMathApplyAdapter
    {
        return new RankMathApplyAdapter(
            static function ($id, $key) use (&$values, &$events) {
                $events[] = 'read';
                return $values[$id][$key] ?? null;
            },
            static function ($id, $key, $value) use (&$values, &$events): bool {
                $events[] = 'write';
                $values[$id][$key] = $value;
                return true;
            },
            static function ($id, $key) use (&$values, &$events): bool {
                $events[] = 'delete';
                unset($values[$id][$key]);
                return true;
            },
            static function ($id, $field) use (&$snapshots): ?array { return $snapshots[$id][$field] ?? null; },
            static function ($id, $field, $snapshot) use (&$snapshots, &$events): bool {
                $events[] = 'snapshot';
                $snapshots[$id][$field] = $snapshot;
                return true;
            },
            static function ($id, $field) use (&$snapshots): bool { unset($snapshots[$id][$field]); return true; }
        );
    }

    /** Verify exact metadata keys, snapshot ordering, and rejection before any storage operation. */
    public function testAllowlistAndVerifiedApply(): void
    {
        $values = $snapshots = $events = [];
        $adapter = $this->adapter($values, $snapshots, $events);
        foreach (['rank_math_seo_score', 'rank_math_focus_keyword', 'rank_math_robots', 'description', 'price', 'sku'] as $field) {
            self::assertSame('unsupported_field', $adapter->apply(7, $field, 'x')['code']);
        }
        foreach (['', ' ', str_repeat('x', 301), "a\x01b", '<script>x</script>'] as $value) {
            self::assertSame('unsupported_field', $adapter->apply(7, 'title', $value)['code']);
        }
        self::assertSame('unsupported_field', $adapter->apply(0, 'title', 'x')['code']);
        self::assertSame('unsupported_field', $adapter->rollback(0, 'title')['code']);
        self::assertSame([], $events);
        foreach (['title' => 'Title', 'meta_description' => 'Summary', 'canonical' => 'https://example.test/'] as $field => $value) {
            $events = [];
            self::assertSame('saved', $adapter->apply(7, $field, $value)['code']);
            self::assertSame(['read', 'snapshot', 'write', 'read'], $events);
        }
        self::assertSame(['rank_math_title' => 'Title', 'rank_math_description' => 'Summary', 'rank_math_canonical_url' => 'https://example.test/'], $values[7]);
    }

    /** Verify that each persistence failure returns a closed error at its own stage. */
    public function testApplyStorageFailuresFailClosed(): void
    {
        foreach (['snapshot_failed', 'write_failed', 'verify_failed'] as $code) {
            $writes = 0;
            $adapter = new RankMathApplyAdapter(
                static fn () => 'Old',
                static function () use (&$writes, $code): bool { ++$writes; return $code !== 'write_failed'; },
                snapshotWriter: static fn () => $code !== 'snapshot_failed'
            );
            $result = $adapter->apply(7, 'title', 'New');
            self::assertSame('error', $result['status']);
            self::assertSame($code, $result['code']);
            self::assertSame((int) ($code !== 'snapshot_failed'), $writes);
        }
    }

    /** Verify that rollback restores both empty and nonempty metadata, or deletes a previously absent key. */
    public function testRollbackRestoresExactPresenceAndConsumesSnapshot(): void
    {
        foreach (['Old', '', null] as $old) {
            $values = $old === null ? [] : [7 => ['rank_math_title' => $old]];
            $snapshots = $events = [];
            $adapter = $this->adapter($values, $snapshots, $events);
            self::assertSame('saved', $adapter->apply(7, 'title', 'New')['code']);
            self::assertSame('New', $values[7]['rank_math_title']);
            $events = [];
            self::assertSame('no_rollback_snapshot', $adapter->rollback(8, 'title')['code']);
            self::assertSame('rolled_back', $adapter->rollback(7, 'title')['code']);
            self::assertSame($old, $values[7]['rank_math_title'] ?? null);
            self::assertSame([$old === null ? 'delete' : 'write', 'read'], $events);
            self::assertSame('no_rollback_snapshot', $adapter->rollback(7, 'title')['code']);
        }
    }

    /** Create an authentic signed proposal and confirmation for the requested destination fixture. */
    private function request(ApplyToken $token, string $resource, string $field, string $fingerprint): array
    {
        $task = $resource === 'product' ? 'product_description_draft' : 'title_meta_suggestion';
        $claims = ['post_id' => 7, 'resource_type' => $resource, 'task' => $task, 'field' => $field, 'fingerprint' => $fingerprint];
        $apply = $token->issue($claims + ['value' => 'New']);
        return array_diff_key($claims, ['fingerprint' => true]) + [
            '_method' => 'POST', '_ajax_nonce' => 'ok', 'proposal' => ['value' => 'New'],
            'source_fingerprint' => $fingerprint, 'apply_token' => $apply,
            'confirmation' => $token->issue($claims + ['purpose' => 'ownership_confirmation', 'apply_token_hash' => hash('sha256', $apply)]),
        ];
    }

    /** Check explicit confirmation, stale data and validation before comparing all three write destinations. */
    public function testApplyRoutingAndSecurityGates(): void
    {
        $values = $snapshots = $events = $canonical = [];
        $product = null;
        $owned = true;
        $current = ['value' => 'Old'];
        $fingerprints = new ApplyFingerprint();
        $fingerprint = $fingerprints->fingerprint($current);
        $token = new ApplyToken('test-key', 900, static fn (): int => 1000);
        $repository = new \MySeoForAll\SEO\Runtime\CanonicalSeoMetaRepository(
            static function ($id, $key) use (&$canonical) { return $canonical[$key] ?? null; },
            static function ($id, $key, $value) use (&$canonical): bool { $canonical[$key] = $value; return true; }
        );
        $description = new \MySeoForAll\SEO\Runtime\WooCommerceDescriptionWriter(
            static function () use (&$product) { return $product; },
            static function ($id, $value) use (&$product): bool { $product = $value; return true; }
        );
        $controller = new ApplyController(
            $token, $fingerprints,
            static function () use (&$current): array { return ['status' => 'ok', 'snapshot' => $current]; },
            static fn () => true, static fn ($action, $nonce) => $nonce === 'ok',
            static function () use (&$owned): array { return ['owned' => $owned]; },
            $repository, $description, $this->adapter($values, $snapshots, $events)
        );
        $request = $this->request($token, 'article', 'title', $fingerprint);
        foreach ([
            ['confirmation' => null, 'code' => 'ownership_conflict'],
            ['confirmation' => 'wrong', 'code' => 'ownership_conflict'],
            ['_ajax_nonce' => 'wrong', 'code' => 'invalid_nonce'],
            ['field' => 'rank_math_title', 'code' => 'ownership_conflict'],
            ['field' => 'price', 'code' => 'protected_field'],
            ['proposal' => ['value' => '<script>x</script>'], 'code' => 'invalid_proposal'],
            ['proposal' => ['value' => str_repeat('x', 301)], 'code' => 'invalid_proposal'],
        ] as $case) {
            self::assertSame($case['code'], $controller->handleApplyRequest(array_replace($request, $case))['body']['code']);
        }
        $current['value'] = 'Changed';
        self::assertSame('stale_preview', $controller->handleApplyRequest($request)['body']['code']);
        self::assertSame([], $events);
        $current['value'] = 'Old';
        self::assertSame('saved', $controller->handleApplyRequest($request)['body']['code']);
        self::assertSame('New', $values[7]['rank_math_title']);
        $events = [];
        self::assertSame('saved', $controller->handleApplyRequest($this->request($token, 'product', 'description', $fingerprint))['body']['code']);
        self::assertSame('New', $product);
        $owned = false;
        self::assertSame('saved', $controller->handleApplyRequest($request)['body']['code']);
        self::assertSame(['_myseo_title' => 'New'], $canonical);
        self::assertSame([], $events);
    }

    /** Check rollback HTTP status and permissions without calling WordPress or reusing an Apply token. */
    public function testRollbackRequestGatesAndSingleUse(): void
    {
        $values = $snapshots = $events = [];
        $adapter = $this->adapter($values, $snapshots, $events);
        $adapter->apply(7, 'title', 'New');
        $events = [];
        $controller = new ApplyController(
            new ApplyToken('test-key'), new ApplyFingerprint(), null,
            static fn ($capability, $id) => $id === 7, static fn ($action, $nonce) => $nonce === 'ok',
            rankMathApplyAdapter: $adapter
        );
        $request = ['_method' => 'POST', 'post_id' => 7, '_ajax_nonce' => 'ok', 'field' => 'title'];
        foreach ([
            [['_method' => 'GET'], 400, 'malformed_request'],
            [['post_id' => 0], 400, 'invalid_post_id'],
            [['post_id' => 8], 403, 'forbidden'],
            [['_ajax_nonce' => 'wrong'], 403, 'invalid_nonce'],
            [['field' => 'rank_math_title'], 409, 'ownership_conflict'],
            [['field' => 'price'], 422, 'protected_field'],
            [['field' => 'other'], 400, 'unsupported_field'],
        ] as [$override, $status, $code]) {
            $result = $controller->handleRollbackRequest($override + $request);
            self::assertSame($status, $result['http_status']);
            self::assertSame($code, $result['body']['code']);
        }
        self::assertSame([], $events);
        $result = $controller->handleRollbackRequest($request);
        self::assertSame(200, $result['http_status']);
        self::assertSame('rolled_back', $result['body']['code']);
        $result = $controller->handleRollbackRequest($request);
        self::assertSame(404, $result['http_status']);
        self::assertSame('no_rollback_snapshot', $result['body']['code']);
    }
}
