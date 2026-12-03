<?php
/**
 * This test fixture verifies the bounded local SEO report contract introduced by Increment 4D.
 * It exercises deterministic grouping, metrics, Unicode-safe input handling, and fail-closed privacy behavior without network or persistence.
 */
declare(strict_types=1);

namespace MySeoForAll\Tests\Unit;

use MySeoForAll\AI\AiSettingsRepository;
use MySeoForAll\AI\Fake\FakeAiProvider;
use MySeoForAll\Index\ContentIndexRepository;
use MySeoForAll\Infrastructure\WordPress\OptionStore;
use MySeoForAll\MCP\AnalyzeSeoRulesTool;
use MySeoForAll\MCP\McpRpcException;
use MySeoForAll\SEO\Analysis\LocalSeoAnalyzer;
use MySeoForAll\SEO\Context\SeoContext;
use MySeoForAll\SEO\Runtime\ContentSeoInspector;
use MySeoForAll\SEO\Runtime\EditorPreviewController;
use MySeoForAll\SEO\Runtime\ProductSeoInspector;
use MySeoForAll\SEO\Runtime\WooCommerceProductReader;
use MySeoForAll\SEO\Runtime\WordPressContentReader;
use PHPUnit\Framework\TestCase;

final class Increment4DTest extends TestCase
{
    /** Build a mixed Vietnamese and English context for deterministic report assertions. */
    private function fixture(): SeoContext
    {
        return SeoContext::fromArray([
            'title' => 'Ultimate SEO Guide 2026',
            'meta_description' => 'Hướng dẫn SEO local cho doanh nghiệp Việt Nam với ví dụ rõ ràng và thực tế.',
            'content' => '<h1>SEO local</h1><h2>Keyword strategy</h2><p>SEO local giúp doanh nghiệp Việt Nam tăng khả năng hiển thị và tiếp cận khách hàng.</p>',
            'url' => 'https://example.test/seo-local',
            'slug' => 'seo-local',
            'focus_keyword' => 'SEO local',
            'images' => [['alt' => 'SEO local illustration'], ['alt' => '']],
            'links' => [['url' => 'https://example.test/about', 'anchor' => 'About'], ['url' => 'https://other.test/guide', 'anchor' => 'Guide']],
        ], 'post');
    }

    /** Confirm the report exposes four fixed groups and eight metric keys. */
    public function testReportContainsFourGroupsAndEightMetrics(): void
    {
        $report = (new LocalSeoAnalyzer())->analyzeReport($this->fixture());
        self::assertSame(['basic_seo', 'additional', 'title_readability', 'content_readability'], array_keys($report['groups']));
        self::assertSame(['word_count', 'keyword_density', 'h1_count', 'h2_count', 'internal_links', 'external_links', 'images_missing_alt', 'long_paragraphs'], array_keys($report['metrics']));
    }

    /** Confirm metric values remain deterministic for the shared bilingual fixture. */
    public function testMetricsAreDeterministicForVietnameseFixture(): void
    {
        $metrics = (new LocalSeoAnalyzer())->analyzeReport($this->fixture())['metrics'];
        self::assertGreaterThan(0, $metrics['word_count']);
        self::assertSame(1, $metrics['h1_count']);
        self::assertSame(1, $metrics['h2_count']);
        self::assertSame(1, $metrics['internal_links']);
        self::assertSame(1, $metrics['external_links']);
        self::assertSame(1, $metrics['images_missing_alt']);
        self::assertSame(0, $metrics['long_paragraphs']);
    }

    /** Confirm empty and invalid fields return bounded metrics without warnings. */
    public function testZeroWordCountAndInvalidTypesFailClosed(): void
    {
        $report = (new LocalSeoAnalyzer())->analyzeReport(SeoContext::fromArray([
            'content' => null,
            'focus_keyword' => null,
            'images' => 'invalid',
            'links' => ['invalid'],
        ], 'post'));
        self::assertSame(0, $report['metrics']['word_count']);
        self::assertSame(0.0, $report['metrics']['keyword_density']);
        self::assertIsArray($report['groups']);
    }

    /** Confirm privacy-shaped fields never expose Rank Math score data in the report. */
    public function testKeywordAndPrivacyBoundariesRemainClosed(): void
    {
        $context = SeoContext::fromArray([
            'content' => 'Public content only',
            'focus_keyword' => 'secret',
            'images' => [['alt' => 'clean']],
            'seo' => ['rank_math_seo_score' => 99],
        ], 'post');
        $report = (new LocalSeoAnalyzer())->analyzeReport($context);
        self::assertStringNotContainsString('rank_math_seo_score', json_encode($report));
    }

    /** Confirm all four groups and advanced Local SEO rules classify deterministically. */
    public function testAllFourGroupsAndNewRulesClassifyDeterministically(): void
    {
        $analyzer = new LocalSeoAnalyzer();
        $longParagraph = implode(' ', array_fill(0, 125, 'alpha'));
        $shortContext = SeoContext::fromArray([
            'title' => 'A simple plain title about local seo',
            'meta_description' => 'Short description without target phrase.',
            'content' => '<h1>Main</h1><p>' . $longParagraph . '</p>',
            'url' => 'https://example.test/short',
            'slug' => str_repeat('very-long-seo-slug-', 5),
            'focus_keyword' => 'local seo',
            'images' => [['alt' => 'unrelated picture']],
            'links' => [['url' => 'https://external.test/ref', 'rel' => 'nofollow']],
        ], 'post');
        $report = $analyzer->analyzeReport($shortContext);
        $codesIn = static fn (array $items): array => array_column($items, 'code');

        self::assertContains('content_word_count_low', $codesIn($report['groups']['basic_seo']));
        self::assertContains('url_too_long', $codesIn($report['groups']['additional']));
        self::assertContains('keyword_in_subheading_missing', $codesIn($report['groups']['additional']));
        self::assertContains('keyword_in_image_alt_missing', $codesIn($report['groups']['additional']));
        self::assertContains('external_dofollow_missing', $codesIn($report['groups']['additional']));
        self::assertContains('keyword_not_in_title_start', $codesIn($report['groups']['title_readability']));
        self::assertContains('title_missing_number', $codesIn($report['groups']['title_readability']));
        self::assertContains('title_missing_power_word', $codesIn($report['groups']['title_readability']));
        self::assertContains('paragraph_too_long', $codesIn($report['groups']['content_readability']));
        self::assertSame(1, $report['metrics']['long_paragraphs']);

        foreach ($report['groups']['title_readability'] as $finding) {
            if (($finding['code'] ?? '') === 'title_missing_number') {
                self::assertSame('info', $finding['severity']);
            }
        }

        $longNoH2Context = SeoContext::fromArray([
            'title' => 'Plain title',
            'content' => '<h1>Main</h1><p>' . implode(' ', array_fill(0, 310, 'beta')) . '</p>',
            'focus_keyword' => 'beta',
        ], 'post');
        $longReport = $analyzer->analyzeReport($longNoH2Context);
        self::assertContains('long_content_missing_h2', $codesIn($longReport['groups']['content_readability']));
        self::assertContains('rich_media_missing', $codesIn($longReport['groups']['content_readability']));
    }

    /** Confirm Vietnamese diacritics normalize cleanly and seo.focus_keyword fallback works. */
    public function testVietnameseDiacriticSlugAndSeoFocusKeywordFallback(): void
    {
        $context = SeoContext::fromArray([
            'title' => 'Hướng dẫn seo địa phương 2026',
            'meta_description' => 'Hướng dẫn seo địa phương chi tiết và hiệu quả cho doanh nghiệp.',
            'content' => '<h1>Hướng dẫn seo địa phương</h1><h2>Hướng dẫn seo địa phương</h2><p>Hướng dẫn seo địa phương hiệu quả.</p>',
            'slug' => 'huong-dan-seo-dia-phuong',
            'seo' => ['focus_keyword' => 'hướng dẫn seo địa phương'],
        ], 'post');
        $report = (new LocalSeoAnalyzer())->analyzeReport($context);
        $codes = array_column($report['findings'], 'code');
        self::assertNotContains('focus_keyword_missing', $codes);
        self::assertNotContains('keyword_in_url_missing', $codes);
    }

    /** Confirm AnalyzeSeoRulesTool validates inputs, excludes blocked elements, and returns groups/metrics. */
    public function testAnalyzeSeoRulesToolValidatesInputsEnforcesPrivacyAndReturnsGroupsMetrics(): void
    {
        $repo = new ContentIndexRepository();
        $repo->upsertDocumentWithElements([
            'object_type' => 'post', 'object_id' => 42, 'source_hash' => 'h42', 'status' => 'publish',
            'title' => 'Hướng dẫn SEO 2026', 'taxonomy' => 'seo', 'indexed_at' => '2026-12-03', 'word_count' => 10,
        ], [
            ['section' => 'content', 'element_index' => 0, 'element_type' => 'p', 'parent_element_id' => null, 'line_start' => 1, 'line_end' => 1, 'privacy_status' => 'clean', 'text_content' => 'Public SEO guide content', 'word_count' => 4],
            ['section' => 'content', 'element_index' => 1, 'element_type' => 'p', 'parent_element_id' => null, 'line_start' => 2, 'line_end' => 2, 'privacy_status' => 'blocked', 'text_content' => 'secret-blocked-token-999', 'word_count' => 1],
        ]);
        $tool = new AnalyzeSeoRulesTool($repo, new LocalSeoAnalyzer());

        $rejectedType = false;
        try { $tool->execute(['object_type' => 'attachment', 'object_id' => 42], []); } catch (McpRpcException) { $rejectedType = true; }
        self::assertTrue($rejectedType);

        $rejectedId = false;
        try { $tool->execute(['object_type' => 'post', 'object_id' => 0], []); } catch (McpRpcException) { $rejectedId = true; }
        self::assertTrue($rejectedId);

        $result = $tool->execute(['object_type' => 'post', 'object_id' => 42], []);
        self::assertSame('ok', $result['status']);
        self::assertSame(1, $result['element_count']);
        self::assertSame(['basic_seo', 'additional', 'title_readability', 'content_readability'], array_keys($result['groups']));
        self::assertSame(['word_count', 'keyword_density', 'h1_count', 'h2_count', 'internal_links', 'external_links', 'images_missing_alt', 'long_paragraphs'], array_keys($result['metrics']));
        $encoded = (string) json_encode($result);
        self::assertStringNotContainsString('secret-blocked-token-999', $encoded);
        self::assertStringNotContainsString('rank_math_seo_score', $encoded);
    }

    /** Confirm Metabox and MCP share LocalSeoAnalyzer::analyzeReport with safe escaping and zero innerHTML. */
    public function testMetaboxAndMcpShareAnalyzeReportContractSafely(): void
    {
        $postSource = [
            'id' => 77, 'post_type' => 'post', 'title' => 'Guide <script>alert(1)</script>',
            'content' => '<p>Short local SEO body without headings.</p>',
            'url' => 'https://example.test/guide',
        ];
        $reader = new WordPressContentReader(static fn (int $id): array => $postSource);
        $inspection = $reader->readPost(77);
        $expectedReport = (new LocalSeoAnalyzer())->analyzeReport($inspection['seo_context']);

        $repo = new ContentIndexRepository();
        $repo->upsertDocumentWithElements([
            'object_type' => 'post', 'object_id' => 77, 'source_hash' => 'h77', 'status' => 'publish',
            'title' => $postSource['title'], 'taxonomy' => 'seo', 'indexed_at' => '2026-12-03', 'word_count' => 6,
        ], [
            ['section' => 'content', 'element_index' => 0, 'element_type' => 'p', 'parent_element_id' => null, 'line_start' => 1, 'line_end' => 1, 'privacy_status' => 'clean', 'text_content' => $postSource['content'], 'word_count' => 6],
        ]);
        $mcpResult = (new AnalyzeSeoRulesTool($repo, new LocalSeoAnalyzer()))->execute(['object_type' => 'post', 'object_id' => 77], []);
        self::assertSame(array_keys($expectedReport['groups']), array_keys($mcpResult['groups']));

        $controller = new EditorPreviewController(
            new FakeAiProvider(),
            new AiSettingsRepository(new OptionStore(static fn (): array => [], static fn (): bool => true)),
            new ContentSeoInspector($reader),
            new ProductSeoInspector(new WooCommerceProductReader()),
            capabilityChecker: static fn (): bool => true,
            ownershipResolver: static fn (): array => ['owner' => 'myseo', 'state' => null, 'message' => 'My SEO active']
        );
        ob_start();
        $controller->renderMetabox((object) ['ID' => 77, 'post_type' => 'post']);
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Local SEO', $html);
        self::assertStringNotContainsString('.innerHTML', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringNotContainsString('data-seo-group=\\"', $html);
        foreach ($expectedReport['groups'] as $group => $items) {
            foreach ($items as $finding) {
                self::assertStringContainsString('data-seo-group="' . $group . '" data-seo-code="' . $finding['code'] . '"', $html);
            }
        }
    }
}
