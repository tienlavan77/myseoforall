<?php
/** Bridges persisted AI and MCP settings into one bounded runtime configuration for the local Agent process. */
declare(strict_types=1);
namespace MySeoForAll\MCP;
use MySeoForAll\AI\AiSettingsRepository;
use MySeoForAll\Infrastructure\WordPress\OptionStore;
final class AgentRuntimeConfig {
    private ?array $resolved=null;
    /** Construct the bridge with settings repositories and injectable URL/runtime seams. */
    public function __construct(private readonly AiSettingsRepository $ai,private readonly McpSettingsRepository $mcp,private readonly OptionStore $options,private readonly mixed $siteUrlResolver=null,private readonly mixed $runtimeDirResolver=null){}
    /** Resolve gateway settings and provision bounded runtime secrets without exposing them to options. */
    public function resolve(): array {if($this->resolved!==null)return $this->resolved;$g=$this->ai->resolveAgentGatewayConfig();if(($g['ok']??false)!==true)return $this->resolved=$g;$d=$this->runtimeDir();if(!is_dir($d)&&!@mkdir($d,0700,true)&&!is_dir($d))return $this->resolved=['ok'=>false,'reason'=>'runtime_dir_unavailable'];@chmod($d,0700);$s=$this->mcp->load();$m=$this->secret('mcp_token',$s['token_hash']??null);$i=$this->secret('internal_token',null);if($m===null){$m=bin2hex(random_bytes(32));$this->writeSecret('mcp_token',$m);$this->mcp->setTokenHash($m);}if($i===null){$i=bin2hex(random_bytes(32));$this->writeSecret('internal_token',$i);}return $this->resolved=['ok'=>true,'base_url'=>$g['base_url'],'model'=>$g['model'],'api_key'=>$g['api_key'],'mcp_token'=>$m,'internal_token'=>$i,'mcp_url'=>$this->mcpUrl(),'runtime_dir'=>$d];}
    /** Build the exact environment allowlist consumed by Node. */
    public function buildProcessEnv(): array {$r=$this->resolve();if(($r['ok']??false)!==true)return $r;return ['ok'=>true,'env'=>['ANTHROPIC_BASE_URL'=>$r['base_url'],'ANTHROPIC_API_KEY'=>$r['api_key'],'ANTHROPIC_MODEL'=>$r['model'],'MYSEO_WP_MCP_URL'=>$r['mcp_url'],'MYSEO_MCP_TOKEN'=>$r['mcp_token'],'MYSEO_INTERNAL_TOKEN'=>$r['internal_token'],'MYSEO_AGENT_RUNTIME_DIR'=>$r['runtime_dir']]];}
    /** Return the internal loopback token for request headers. */
    public function internalToken(): ?string {$r=$this->resolve();return ($r['ok']??false)===true?$r['internal_token']:null;}
    /** Return the MCP bearer token for probes and runtime configuration. */
    public function mcpToken(): ?string {$r=$this->resolve();return ($r['ok']??false)===true?$r['mcp_token']:null;}
    /** Synchronize a rotated MCP bearer token with the private runtime secret and digest-only settings boundary. */
    public function syncMcpToken(string $token): void { if (!preg_match('/^[a-f0-9]{64}$/', $token)) return; $this->writeSecret('mcp_token', $token); $this->resolved = null; }
    /** Derive the fixed WordPress MCP endpoint from the site URL. */
    public function mcpUrl(): string {$r=$this->siteUrlResolver;$u=is_callable($r)?(string)$r():((function_exists('home_url')?(string)home_url('/wp-json/myseo/v1/mcp'):'')?:'/wp-json/myseo/v1/mcp');return rtrim($u,'/');}
    /** Resolve a private runtime directory outside the plugin web root. */
    private function runtimeDir(): string {$r=$this->runtimeDirResolver;$d=is_callable($r)?(string)$r():(string)(getenv('MYSEO_AGENT_RUNTIME_DIR')?:sys_get_temp_dir().'/myseo-agent');return rtrim($d,'/');}
    /** Read one provisioned secret only when its stored digest matches. */
    private function secret(string $n,?string $h): ?string {$p=$this->runtimeDir().'/'.$n.'.secret';if(!is_file($p))return null;$v=@file_get_contents($p);if(!is_string($v)||!preg_match('/^[a-f0-9]{64}$/',$v))return null;if($h!==null&&!hash_equals($h,hash('sha256',$v)))return null;return $v;}
    /** Persist one runtime secret with restrictive filesystem permissions. */
    private function writeSecret(string $n,string $v): void {$p=$this->runtimeDir().'/'.$n.'.secret';@file_put_contents($p,$v,LOCK_EX);@chmod($p,0600);}
}
