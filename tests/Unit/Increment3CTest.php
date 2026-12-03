<?php
/**
 * Business purpose: provide focused offline regression coverage for Increment 3C ownership, commerce privacy, editor safety, and prompt contracts.
 * Technical behavior: use deterministic seams and source assertions without WordPress, WooCommerce, network, DNS, or AI gateway calls.
 */
declare(strict_types=1);

use MySeoForAll\AI\AiSettingsRepository;
use MySeoForAll\AI\Contracts\AiProvider;
use MySeoForAll\AI\Contracts\AiProviderException;
use MySeoForAll\AI\Contracts\GatewayResolver;
use MySeoForAll\AI\Contracts\GatewayTransport;
use MySeoForAll\AI\Fake\FakeAiProvider;
use MySeoForAll\AI\GatewayAiProvider;
use MySeoForAll\Core\Container;
use MySeoForAll\Core\HookDispatcher;
use MySeoForAll\Infrastructure\WordPress\OptionStore;
use MySeoForAll\Integrations\RankMath\OwnershipRegistry;
use MySeoForAll\SEO\Context\ProviderPayloadBuilder;
use MySeoForAll\SEO\Runtime\CanonicalSeoMetaRepository;
use MySeoForAll\SEO\Runtime\ContentSeoInspector;
use MySeoForAll\SEO\Runtime\EditorPreviewController;
use MySeoForAll\SEO\Runtime\ProductSeoInspector;
use MySeoForAll\SEO\Runtime\SeoModule;
use MySeoForAll\SEO\Runtime\WordPressContentReader;
use MySeoForAll\SEO\Runtime\FrontendSeoEmitter;
use MySeoForAll\SEO\Runtime\WooCommerceProductReader;
use PHPUnit\Framework\TestCase;

final class Increment3CTest extends TestCase
{
    /** Verify owned frontend emission escapes values and competitor ownership disables every tag. */
    public function testFrontendOwnershipEmission(): void
    {
        $values = ['_myseo_title' => '<b>Title</b>', '_myseo_meta_description' => 'Meta & detail',
            '_myseo_canonical' => 'https://example.com/post?a=1&b=2'];
        $repo = new CanonicalSeoMetaRepository(static fn (int $id, string $key): ?string => $values[$key] ?? null);
        $context = static fn (): array => ['post_id' => 1, 'post_type' => 'post', 'status' => 'publish', 'singular' => true];
        $owned = ['owner' => 'myseo_for_all', 'state' => 'owned', 'duplicate_risk' => 'none'];
        $cases = [
            'owned' => [$owned, 'inactive', []],
            'Rank Math' => [$owned, 'active', []],
            'other competitor' => [$owned, 'inactive', ['other_seo']],
            'unowned' => [array_replace($owned, ['state' => 'unknown']), 'inactive', []],
            'duplicate risk' => [array_replace($owned, ['duplicate_risk' => 'possible']), 'inactive', []],
        ];
        foreach ($cases as $name => [$decision, $activation, $competitors]) {
            $emitter = new FrontendSeoEmitter($repo, $context, static fn (): array => $decision,
                static fn (): array => ['activation' => $activation], static fn (): array => ['rank_math_mode' => 'disabled'],
                static fn (): array => $competitors);
            $head = self::capture([$emitter, 'renderHead']);
            if ($name === 'owned') {
                self::assertSame('Title', $emitter->filterTitle('Original'));
                self::assertStringContainsString('content="Meta &amp; detail"', $head);
                self::assertStringContainsString('href="https://example.com/post?a=1&amp;b=2"', $head);
                self::assertSame(1, substr_count($head, 'name="description"'));
                self::assertSame(1, substr_count($head, 'rel="canonical"'));
            } else {
                self::assertSame('Original', $emitter->filterTitle('Original'), $name);
                self::assertSame('', $head, $name);
            }
        }
    }

    /** Verify public URL validation accepts public HTTPS and rejects credential or local targets. */
    public function testFrontendPublicUrlBoundary(): void
    {
        $emitter = new FrontendSeoEmitter(new CanonicalSeoMetaRepository(), static fn (): array => ['post_id' => 1, 'post_type' => 'post', 'status' => 'publish', 'singular' => true], static fn (): array => ['owner' => 'myseo_for_all', 'state' => 'owned', 'duplicate_risk' => 'none'], static fn (): array => ['activation' => 'inactive'], static fn (): array => ['rank_math_mode' => 'disabled'], static fn (): array => []);
        $reflection = new ReflectionMethod($emitter, 'publicUrl');
        $reflection->setAccessible(true);
        self::assertSame('https://example.com/post', $reflection->invoke($emitter, 'https://example.com/post'));
        foreach (['javascript:alert(1)', 'https://admin@example.com', 'http://localhost/x', 'https://site.local/x', 'http://127.0.0.1/x'] as $url) self::assertSame('', $reflection->invoke($emitter, $url));
    }

    /** Verify array and object variable products normalize to accepted product resources. */
    public function testVariableArrayAndObjectProductsAreAccepted(): void
    {
        $arrayReader = new WooCommerceProductReader(static fn (int $id): array => ['id' => $id, 'type' => 'variable', 'product_name' => 'Variable', 'description' => 'Description', 'short_description' => 'Short', 'url' => 'https://example.com/product']);
        $arrayResult = $arrayReader->readProduct(7);
        self::assertSame('product', $arrayResult['resource_type']);
        self::assertSame('accepted', $arrayResult['payload_status']);

        $object = new class {
            /** Return the deterministic fixture product identity for normalization. */
            public function get_id(): int { return 8; }
            /** Return the deterministic variable fixture type. */
            public function get_type(): string { return 'variable'; }
            /** Return the deterministic fixture product title. */
            public function get_name(): string { return 'Object variable'; }
            /** Return the deterministic fixture description. */
            public function get_description(): string { return 'Description'; }
            /** Return the deterministic fixture short description. */
            public function get_short_description(): string { return 'Short'; }
            /** Return the deterministic fixture public URL. */
            public function get_permalink(): string { return 'https://example.com/object'; }
        };
        $objectResult = (new WooCommerceProductReader(static fn (int $id) => $object))->readProduct(8);
        self::assertSame('product', $objectResult['resource_type']);
        self::assertSame('accepted', $objectResult['payload_status']);
    }

    /** Verify privacy markers are rejected before projection truncation across all provider text fields. */
    public function testPrivacyMarkersAcrossProductAndSeoFields(): void
    {
        $markers = [
            'email' => 'email@example.com',
            'phone' => '+84 912 345 678',
            'bearer' => 'Bearer abcdefghijklmnop',
            'token prefix' => 'sk-abcdefghijklmnop',
            'API key assignment' => 'api_key: fixture-value',
            'token assignment' => 'token = fixture-value',
            'secret assignment' => 'secret: fixture-value',
            'password assignment' => 'password = fixture-value',
            'credential URL' => 'https://user:pass@example.com',
            'credential URL without email-shaped userinfo' => 'https://user:pass@localhost/p',
            'PEM block' => '-----BEGIN RSA PRIVATE KEY-----',
        ];
        $safe = ['id' => 9, 'resource_type' => 'product', 'product_name' => 'Product',
            'description' => str_repeat('safe ', 401), 'short_description' => 'Short',
            'seo' => ['title' => 'Title', 'meta_description' => 'Meta description']];
        $baseline = (new WooCommerceProductReader(static fn (): array => $safe))->readProduct(9);
        self::assertSame('accepted', $baseline['payload_status']);
        self::assertSame(rtrim(substr($safe['description'], 0, 2000)), $baseline['provider_payload']['description']);

        foreach (['description', 'short_description', 'seo.title', 'seo.meta_description'] as $field) {
            foreach ($markers as $name => $marker) {
                $source = $safe;
                $text = str_repeat('safe ', 401) . $marker;
                if (str_starts_with($field, 'seo.')) {
                    $source['seo'][substr($field, 4)] = $text;
                } else {
                    $source[$field] = $text;
                }
                $result = (new WooCommerceProductReader(static fn (): array => $source))->readProduct(9);
                self::assertSame('rejected', $result['payload_status'], "$field: $name");
                self::assertSame('privacy_policy', $result['payload_reason'], "$field: $name");
                self::assertNull($result['provider_payload'], "$field: $name");
            }
        }
    }

    /** Verify local URLs disappear from the provider projection while public URLs and SEO canonical remain. */
    public function testProductUrlAndCanonicalFiltering(): void
    {
        $source = ['id' => 10, 'resource_type' => 'product', 'product_name' => 'Product', 'description' => 'Description'];
        foreach ([
            'http://127.0.0.1/p', 'https://site.local/p', 'http://[::1]/p', 'http://:',
            'https://user:pass@example.com/p', 'https://0@example.com/p', 'https://example.com/p',
        ] as $url) {
            $fixture = $source + ['url' => $url, 'seo' => ['title' => 'SEO title', 'canonical' => $url]];
            $result = (new WooCommerceProductReader(static fn (): array => $fixture))->readProduct(10);
            self::assertSame('accepted', $result['payload_status'], $url);
            $payload = $result['provider_payload'];
            self::assertSame('SEO title', $payload['seo']['title'], $url);
            if ($url === 'https://example.com/p') {
                self::assertSame($url, $payload['url']);
                self::assertSame($url, $payload['seo']['canonical']);
            } else {
                self::assertArrayNotHasKey('url', $payload, $url);
                self::assertArrayNotHasKey('canonical', $payload['seo'], $url);
                self::assertArrayNotHasKey('canonical', $payload, $url);
            }
        }
    }

    /** Verify variation parents are required and invalid variation sources fail closed. */
    public function testVariationParentContract(): void
    {
        $loader = static fn (int $id): array => $id === 12
            ? ['id' => 12, 'resource_type' => 'variation', 'parent_id' => 13, 'product_name' => 'Variation', 'description' => 'Description']
            : ['id' => 13, 'resource_type' => 'product', 'type' => 'variable', 'product_name' => 'Parent', 'description' => 'Description'];
        self::assertSame('ok', (new WooCommerceProductReader($loader))->readProduct(12)['status']);
        self::assertSame('parent_product_missing', (new WooCommerceProductReader(static fn (int $id): ?array => $id === 12 ? ['id' => 12, 'resource_type' => 'variation', 'parent_id' => 13, 'product_name' => 'Variation', 'description' => 'Description'] : null))->readProduct(12)['reason']);
    }

    /** Verify SEO composition supplies registry ownership and canonical metadata to the editor. */
    public function testSavedSeoWiringAndEditorMarkup(): void
    {
        $settings = self::configuredSettings();
        $provider = new FakeAiProvider();
        $meta = new CanonicalSeoMetaRepository(static fn (int $id, string $key): ?string =>
            $id === 1 && $key === '_myseo_title' ? '<em>Saved & title</em>' : null);
        $container = new Container();
        $container->set(AiProvider::class, $provider);
        $container->set(AiSettingsRepository::class, $settings);
        $container->set(CanonicalSeoMetaRepository::class, $meta);
        (new SeoModule($container, new HookDispatcher()))->register();
        $wired = $container->get(EditorPreviewController::class);
        self::assertInstanceOf(EditorPreviewController::class, $wired);
        $saved = (new \ReflectionProperty($wired, 'savedSeoReader'))->getValue($wired);
        self::assertSame(['title' => '<em>Saved & title</em>', 'meta_description' => null, 'canonical' => null], $saved(1));
        self::assertSame(['title' => null, 'meta_description' => null, 'canonical' => null], $saved(2));

        $ownership = (new \ReflectionProperty($wired, 'ownershipResolver'))->getValue($wired);
        self::assertNull($ownership()['state']);
        $registry = new OwnershipRegistry();
        $container->set(OwnershipRegistry::class, $registry);
        $decision = $registry->resolve()['outputs']['title_meta'];
        self::assertSame($decision['owner'], $ownership()['owner']);
        self::assertSame($decision['state'], $ownership()['state']);

        $posts = new WordPressContentReader(static fn (int $id): array => [
            'id' => $id, 'post_type' => 'post', 'title' => 'Article title',
            'content' => 'Article content for the local preview.', 'url' => 'https://example.com/post',
        ]);
        $controller = new EditorPreviewController($provider, $settings, new ContentSeoInspector($posts),
            new ProductSeoInspector(new WooCommerceProductReader()), capabilityChecker: static fn (): bool => true,
            ownershipResolver: $ownership, savedSeoReader: $saved);
        $html = self::capture(static fn () => $controller->renderMetabox((object) ['ID' => 1, 'post_type' => 'post']));
        $empty = self::capture(static fn () => $controller->renderMetabox((object) ['ID' => 2, 'post_type' => 'post']));

        $document = new \DOMDocument();
        self::assertTrue($document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING));
        $xpath = new \DOMXPath($document);
        $section = '//div[@class="myseo-for-all-metabox"]/section[contains(@class,"myseo-for-all-metabox__saved-seo")]';
        self::assertSame(1.0, $xpath->evaluate("count($section)"));
        self::assertSame(3.0, $xpath->evaluate("count($section//li[@data-seo-field])"));
        self::assertSame(2.0, $xpath->evaluate("count($section//li[contains(@class,'__saved-item--empty')])"));
        self::assertSame(0.0, $xpath->evaluate('count(//table)'));
        self::assertStringContainsString('&lt;em&gt;Saved &amp; title&lt;/em&gt;', $html);
        self::assertStringNotContainsString('<em>Saved & title</em>', $html);
        self::assertSame(3, substr_count($empty, '__saved-item--empty" data-seo-field='));
        $script = $xpath->evaluate('string(//script)');
        $artifact = __DIR__ . '/../fixtures/myseo-agent-rendered.js';
        if (!is_dir(dirname($artifact))) mkdir(dirname($artifact), 0777, true);
        self::assertNotFalse(file_put_contents($artifact, $script));
        $provenance = [
            'source_path' => 'src/SEO/Runtime/EditorPreviewController.php',
            'source_sha256' => hash_file('sha256', dirname(__DIR__, 2) . '/src/SEO/Runtime/EditorPreviewController.php'),
            'html_sha256' => hash('sha256', $html),
            'script_sha256' => hash('sha256', $script),
            'artifact_path' => 'tests/fixtures/myseo-agent-rendered.js',
            'extraction' => 'DOMDocument/XPath script text from renderMetabox output',
            'generated_at' => gmdate('c'),
        ];
        self::assertNotFalse(file_put_contents(dirname($artifact) . '/myseo-agent-rendered.provenance.json', json_encode($provenance, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL));
        foreach (['loading', 'alert--error', 'alert--success', 'compare', 'compare-card',
            'preview-actions', 'confirm', 'apply-feedback'] as $class) {
            self::assertStringContainsString("myseo-for-all-metabox__$class", $script);
            self::assertStringContainsString(".myseo-for-all-metabox__$class{", $html);
        }
        self::assertStringContainsString("closest('.myseo-for-all-metabox')", $script);
        self::assertStringContainsString('box.querySelector(\'[data-seo-field=', $script);
        self::assertStringContainsString('savedValue.textContent = value', $script);
        self::assertStringNotContainsString('.innerHTML', $script);
    }

    /** Verify each gateway task sends a strict prompt and accepts only a validator-compatible response. */
    public function testGatewayUsesStrictTaskPromptsWithoutLeakingCredentials(): void
    {
        $transport = new class implements GatewayTransport {
            public array $bodies = [];
            public string $reply = '';

            /** Capture request bodies and return a deterministic response without opening a connection. */
            public function send(string $url, array $headers, array $body, int $timeout, array $ips): array
            {
                $this->bodies[] = $body;
                return ['status' => 200, 'sent' => true, 'body' => json_encode([
                    'role' => 'assistant', 'stop_reason' => 'end_turn',
                    'content' => [['type' => 'text', 'text' => $this->reply]],
                ], JSON_THROW_ON_ERROR)];
            }
        };
        $resolver = new class implements GatewayResolver {
            public int $calls = 0;

            /** Return a fixed public address so validation does not query DNS. */
            public function resolve(string $host, int $timeoutSeconds = 5): array
            {
                ++$this->calls;
                return ['8.8.8.8'];
            }
        };
        $provider = new GatewayAiProvider(self::configuredSettings($transport, $resolver));
        $builder = new ProviderPayloadBuilder();
        $article = $builder->build(['id' => 1, 'title' => 'Title', 'content' => 'Body'], 'article');
        $product = $builder->build(['id' => 1, 'product_name' => 'Product', 'description' => 'Body'], 'product');
        $outputs = [
            'seo_analysis' => ['findings' => [['code' => 'title_length', 'field' => 'title', 'severity' => 'warning',
                'message' => 'Review the title', 'evidence' => 'Title present', 'suggested_fix' => 'Clarify the title']]],
            'title_meta_suggestion' => ['target_field' => 'title', 'value' => 'Clear title', 'language' => 'en', 'provenance' => 'editor'],
            'product_description_draft' => ['target' => 'product', 'content' => 'A clear draft', 'language' => 'en',
                'provenance' => 'editor', 'uses_commercial_facts' => false],
        ];
        foreach ($outputs as $task => $output) {
            $context = $task === 'product_description_draft' ? $product : $article;
            $request = ['schema_version' => AiProvider::REQUEST_SCHEMA, 'task' => $task, 'context' => $context];
            $reply = json_encode($output, JSON_THROW_ON_ERROR);
            $transport->reply = $reply;
            self::assertSame($output, $provider->generate($request)['output']);
            $body = $transport->bodies[array_key_last($transport->bodies)];
            foreach (['Return exactly one raw JSON object', 'never use Markdown code fences', 'extra keys',
                'email, phone, token, or secret data', ...array_keys($output)] as $rule) {
                self::assertStringContainsString($rule, $body['system'], $task);
            }
            foreach ($task === 'seo_analysis' ? ['title_length', 'warning'] :
                ($task === 'product_description_draft' ? ['uses_commercial_facts must be false'] : ['plain-text line']) as $rule) {
                self::assertStringContainsString($rule, $body['system'], $task);
            }
            self::assertSame(['task' => $task, 'context' => $context],
                json_decode($body['messages'][0]['content'], true, 32, JSON_THROW_ON_ERROR));
            self::assertStringNotContainsString('sk-offline-r8-fixture-123456', json_encode($body, JSON_THROW_ON_ERROR));

            $transport->reply = chr(96) . chr(96) . chr(96) . "json\n" . $reply . "\n" . str_repeat(chr(96), 3);
            try {
                $provider->generate($request);
                self::fail("A fenced $task response was accepted.");
            } catch (AiProviderException $error) {
                self::assertSame(AiProviderException::INVALID_RESPONSE, $error->category());
            }
        }
        self::assertCount(6, $transport->bodies);
        self::assertSame(6, $resolver->calls);
    }

    /** Build ready settings backed by memory and optional offline gateway ports. */
    private static function configuredSettings(?GatewayTransport $transport = null, ?GatewayResolver $resolver = null): AiSettingsRepository
    {
        $values = [];
        $store = new OptionStore(
            static function (string $key, mixed $default) use (&$values): mixed { return $values[$key] ?? $default; },
            static function (string $key, mixed $value) use (&$values): bool { $values[$key] = $value; return true; }
        );
        $settings = new AiSettingsRepository($store, str_repeat('r', 32), transport: $transport, resolver: $resolver);
        $saved = $settings->save(['ai_enabled' => true, 'base_url' => 'https://gw.example.test',
            'default_model' => 'model-1', 'max_retries' => 0], 0, 'sk-offline-r8-fixture-123456');
        self::assertSame('saved', $saved['status']);
        self::assertTrue($saved['settings']['ai_enabled']);
        return $settings;
    }

    /** Capture output from a rendered hook or editor callback without changing global output state. */
    private static function capture(callable $render): string
    {
        ob_start();
        try {
            $render();
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
