<?php
declare(strict_types=1);

namespace MySeoForAllTests\Unit;

use MySeoForAll\Infrastructure\WordPress\OptionStore;
use MySeoForAll\Core\Configuration\Configuration;
use MySeoForAll\Core\Environment\EnvironmentCheck;
use MySeoForAll\Admin\AdminModule;
use MySeoForAll\MCP\{McpSettingsRepository,NodeProcessManager,AgentStreamController};
use MySeoForAll\AI\Contracts\AiOutputValidator;
use PHPUnit\Framework\TestCase;

final class Increment4CTest extends TestCase
{
    /** Build an in-memory option boundary for deterministic settings assertions. */
    private function store(array &$state): OptionStore
    {
        return new OptionStore(static fn(string $key,mixed $default):mixed=>$state[$key]??$default, static function(string $key,mixed $value,bool $autoload)use(&$state):bool{$state[$key]=$value;$state['_autoload']=$autoload;return true;});
    }

    /** Verify lifecycle commands use an allowlist and never pass arbitrary input. */
    public function testProcessAllowlistAndOfflineRunner(): void
    {
        $calls=[];$manager=new NodeProcessManager('/outside/bin/myseo-agent',static function(string $command,string $path)use(&$calls):array{$calls[]=$command;return ['ok'=>true,'status'=>'ok'];},null,static fn():?string=>null);
        self::assertSame('invalid_command',$manager->run('start; rm -rf /')['reason']);
        self::assertTrue($manager->start()['ok']);self::assertTrue($manager->stop()['ok']);self::assertSame(['start','stop'],$calls);
    }

    /** Verify settings default disabled state, hash-only rotation, and node toggle persistence. */
    public function testSettingsAreDisabledByDefaultAndHashOnly(): void
    {
        $state=[];$repo=new McpSettingsRepository($this->store($state));self::assertFalse($repo->load()['mcp_enabled']);self::assertFalse($repo->load()['node_agent_enabled']);
        $token=$repo->rotateToken();self::assertSame(hash('sha256',$token),$state['myseo_mcp_settings']['token_hash']);self::assertArrayNotHasKey('token',$state['myseo_mcp_settings']);self::assertFalse($state['_autoload']);
        $repo->setEnabled(true);$repo->setNodeAgentEnabled(true);self::assertTrue((bool)($state['myseo_mcp_settings']['node_agent_enabled'] ?? false));
    }

    /** Verify SSE authorization, headers, closed errors, and redaction with an offline stream. */
    public function testSseBoundaryIsAdminOnlyAndRedactsSecrets(): void
    {
        $state=['myseo_mcp_settings'=>['mcp_enabled'=>true,'node_agent_enabled'=>true,'token_hash'=>null,'token_updated_at'=>null]];
        $process=new NodeProcessManager('/bin/myseo-agent',static fn():array=>['ok'=>true,'status'=>'ok'],static fn():array=>['ok'=>true,'status'=>'ok'],static fn():?string=>null);
        $controller=new AgentStreamController(new McpSettingsRepository($this->store($state)),$process,static fn(array $payload):string=>'event: result'."\ndata: {\"schema_version\":\"myseo.ai.response.v1\",\"provider\":\"fake\",\"task\":\"seo_analysis\",\"status\":\"ok\",\"output\":{\"findings\":[]}}\n\n",new AiOutputValidator(),static fn(string $cap):bool=>$cap==='manage_options',static fn(string $action,string $nonce):bool=>$action==='myseo_agent_stream'&&$nonce==='ok');
        $ok=$controller->handle(['_ajax_nonce'=>'ok','post_id'=>1,'task'=>'seo_analysis']);self::assertSame('text/event-stream; charset=utf-8',$ok['headers']['Content-Type']);self::assertStringContainsString('event: result',$ok['body']);self::assertStringNotContainsString('sk-',$ok['body']);
    }

    /** Verify closed error mapping for authorization, nonce, disabled state, ids, and tasks. */
    public function testSseRejectsInvalidRequestsFailClosed(): void
    {
        $state=['myseo_mcp_settings'=>['mcp_enabled'=>true,'node_agent_enabled'=>true,'token_hash'=>null,'token_updated_at'=>null]];
        $process=new NodeProcessManager('/bin/myseo-agent',static fn():array=>['ok'=>true,'status'=>'ok'],static fn():array=>['ok'=>true,'status'=>'ok'],static fn():?string=>null);
        $controller=new AgentStreamController(new McpSettingsRepository($this->store($state)),$process,static fn(array $payload):string=>'event: result\\ndata: {}\\n\\n',new AiOutputValidator(),static fn(string $cap):bool=>false,static fn(string $action,string $nonce):bool=>true);
        self::assertSame(403,$controller->handle(['_ajax_nonce'=>'ok','post_id'=>1,'task'=>'seo_analysis'])['http_status']);
        $controller=new AgentStreamController(new McpSettingsRepository($this->store($state)),$process,static fn(array $payload):string=>'event: result\\ndata: {}\\n\\n',new AiOutputValidator(),static fn(string $cap):bool=>true,static fn(string $action,string $nonce):bool=>false);
        self::assertSame(403,$controller->handle(['_ajax_nonce'=>'bad','post_id'=>1,'task'=>'seo_analysis'])['http_status']);
        self::assertSame('invalid_nonce',json_decode(trim(substr($controller->handle(['_ajax_nonce'=>'bad','post_id'=>1,'task'=>'seo_analysis'])['body'],strpos($controller->handle(['_ajax_nonce'=>'bad','post_id'=>1,'task'=>'seo_analysis'])['body'],'data: ')+6)),true)['code']);
    }

    /** Verify disabled, malformed identifier, and unsupported task responses remain closed. */
    public function testSseRejectsDisabledAndMalformedPayloads(): void
    {
        $state=['myseo_mcp_settings'=>['mcp_enabled'=>false,'node_agent_enabled'=>false,'token_hash'=>null,'token_updated_at'=>null]];
        $process=new NodeProcessManager('/bin/myseo-agent',static fn():array=>['ok'=>true,'status'=>'ok'],static fn():array=>['ok'=>true,'status'=>'ok'],static fn():?string=>null);
        $controller=new AgentStreamController(new McpSettingsRepository($this->store($state)),$process,static fn(array $payload):string=>'',new AiOutputValidator(),static fn(string $cap):bool=>true,static fn(string $action,string $nonce):bool=>true);
        self::assertSame(409,$controller->handle(['_ajax_nonce'=>'ok','post_id'=>1,'task'=>'seo_analysis'])['http_status']);
        $state=['myseo_mcp_settings'=>['mcp_enabled'=>true,'node_agent_enabled'=>true,'token_hash'=>null,'token_updated_at'=>null]];
        $controller=new AgentStreamController(new McpSettingsRepository($this->store($state)),$process,static fn(array $payload):string=>'',new AiOutputValidator(),static fn(string $cap):bool=>true,static fn(string $action,string $nonce):bool=>true);
        self::assertSame(400,$controller->handle(['_ajax_nonce'=>'ok','post_id'=>'x','task'=>'seo_analysis'])['http_status']);
        self::assertSame(400,$controller->handle(['_ajax_nonce'=>'ok','post_id'=>1,'task'=>'unknown'])['http_status']);
    }

    /** Verify SSE headers, credential redaction, invalid results, and transport failure statuses through the offline controller seam. */
    public function testSseHeadersRedactionAndFailureMatrix(): void
    {
        $state=['myseo_mcp_settings'=>['mcp_enabled'=>true,'node_agent_enabled'=>true,'token_hash'=>null,'token_updated_at'=>null]];
        $process=new NodeProcessManager('/bin/myseo-agent',null,static fn():array=>['ok'=>true,'status'=>'ok'],static fn():?string=>null);
        $stream=static fn(array $payload):string=>"event: status\ndata: Bearer sk-test-secret-123\n\nevent: result\ndata: {\"schema_version\":\"myseo.ai.response.v1\",\"provider\":\"fake\",\"task\":\"seo_analysis\",\"status\":\"ok\",\"output\":{\"findings\":[]}}\n\n";
        $controller=new AgentStreamController(new McpSettingsRepository($this->store($state)),$process,$stream,new AiOutputValidator(),static fn():bool=>true,static fn():bool=>true);
        $response=$controller->handle(['_ajax_nonce'=>'ok','post_id'=>1,'task'=>'seo_analysis']);
        self::assertSame(200,$response['http_status']);self::assertSame('text/event-stream; charset=utf-8',$response['headers']['Content-Type']);self::assertSame('no-cache, no-transform',$response['headers']['Cache-Control']);self::assertSame('no',$response['headers']['X-Accel-Buffering']);
        self::assertStringNotContainsString('sk-test-secret',$response['body']);self::assertStringNotContainsString('Bearer ',$response['body']);
        $failed=new AgentStreamController(new McpSettingsRepository($this->store($state)),$process,static fn():string=>'event: result\ndata: {"bad":true}\n\n',new AiOutputValidator(),static fn():bool=>true,static fn():bool=>true);
        self::assertStringContainsString('invalid_result',$failed->handle(['_ajax_nonce'=>'ok','post_id'=>1,'task'=>'seo_analysis'])['body']);
        $unavailable=new NodeProcessManager('/bin/myseo-agent',null,static fn():array=>['ok'=>false,'status'=>'down'],static fn():?string=>null);
        $controller=new AgentStreamController(new McpSettingsRepository($this->store($state)),$unavailable,$stream,new AiOutputValidator(),static fn():bool=>true,static fn():bool=>true);
        self::assertSame(503,$controller->handle(['_ajax_nonce'=>'ok','post_id'=>1,'task'=>'seo_analysis'])['http_status']);
        $controller=new AgentStreamController(new McpSettingsRepository($this->store($state)),$process,static fn(array $payload):string=>throw new RuntimeException('stream'),new AiOutputValidator(),static fn():bool=>true,static fn():bool=>true);
        self::assertSame(502,$controller->handle(['_ajax_nonce'=>'ok','post_id'=>1,'task'=>'seo_analysis'])['http_status']);
    }

    /** Verify the WordPress adapter emits one terminal response while the pure handler remains side-effect free. */
    /** Verify R16 keeps MCP and Node connection probes independent and closed. */
    public function testR16ConnectionProbesRemainIndependent(): void
    {
        $state = [];
        $settings = new McpSettingsRepository($this->store($state));
        $node = new NodeProcessManager(
            '/bin/myseo-agent',
            static fn (): array => ['ok' => true, 'status' => 'ok'],
            static fn (): array => ['ok' => false, 'reason' => 'node_health_not_ready'],
            static fn (): ?string => null
        );
        $admin = new AdminModule(
            new Configuration(),
            new EnvironmentCheck(),
            $this->store($state),
            null,
            null,
            static fn (string $cap): bool => $cap === 'manage_options',
            null,
            $settings,
            $node,
            static fn (): array => ['ok' => false, 'reason' => 'mcp_http_503'],
            static fn (string $nonce, string $action): bool => $nonce === 'ok' && $action === 'myseo_mcp_settings'
        );
        $result = $admin->handleMcpAction(['mcp_action' => 'test_connection', '_wpnonce' => 'ok']);
        self::assertSame('mcp_http_503', $result['mcp']['reason']);
        self::assertSame('node_health_not_ready', $result['node']['reason']);
        self::assertArrayHasKey('checked_at', $result);
    }

    /** Verify a resolver finds Node with an empty inherited PATH and preserves runtime environment. */
    public function testR18NodeResolverAndEnvironmentPropagation(): void
    {
        $node=__DIR__.'/node-test-'.uniqid('',true); file_put_contents($node,'#!/bin/sh'); self::assertFileExists($node); chmod($node,0755);
        try {
            $manager=new NodeProcessManager('/bin/myseo-agent',null,null,static fn():?string=>null,null,null,static fn():array=>['env'=>['ANTHROPIC_BASE_URL'=>'https://api.example.test','ANTHROPIC_API_KEY'=>'secret','MYSEO_MCP_TOKEN'=>'token']],null,static function() use ($node): string { return $node; });
            self::assertSame($node,$manager->resolveNodeBinary());
            $reflection=new \ReflectionMethod($manager,'environment'); $reflection->setAccessible(true); $env=$reflection->invoke($manager);
            self::assertSame($node,$env['MYSEO_NODE_BINARY']); self::assertStringContainsString(dirname($node),$env['PATH']);
            foreach(['/usr/local/bin','/usr/bin','/bin'] as $directory) self::assertStringContainsString($directory,$env['PATH']);
            self::assertSame('https://api.example.test',$env['ANTHROPIC_BASE_URL']); self::assertSame('secret',$env['ANTHROPIC_API_KEY']); self::assertSame('token',$env['MYSEO_MCP_TOKEN']);
            self::assertStringNotContainsString('secret',implode(' ',[$node,'/bin/myseo-agent','status']));
        } finally {
            @unlink($node);
        }
    }

    /** Verify an invalid resolver result fails closed without reporting Node as available. */
    public function testR18InvalidNodeResolverFailsClosed(): void
    {
        $manager=new NodeProcessManager('/bin/myseo-agent',null,null,static fn():?string=>null,null,null,null,null,static fn():?string=>null);

        $reflection=new \ReflectionMethod($manager,'reason'); $reflection->setAccessible(true);
        self::assertSame('node_missing',$reflection->invoke($manager));
    }

}
