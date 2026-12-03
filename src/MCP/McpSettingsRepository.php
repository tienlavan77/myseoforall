<?php
namespace MySeoForAll\MCP;
use MySeoForAll\Infrastructure\WordPress\OptionStore;

/** Business purpose: isolate MCP and local agent settings from controllers. Technical behavior: normalize approved fields and persist without autoload. */
final class McpSettingsRepository
{
    public const OPTION_KEY = 'myseo_mcp_settings';

    /** Construct the settings boundary with an injectable WordPress option store. */
    public function __construct(private OptionStore $options = new OptionStore()) {}

    /** Return disabled-by-default settings with no secret material. */
    public function defaults(): array { return ['mcp_enabled'=>false,'node_agent_enabled'=>false,'token_hash'=>null,'token_updated_at'=>null]; }

    /** Load and normalize only the closed MCP settings schema. */
    public function load(): array
    {
        $r=$this->options->get(self::OPTION_KEY,null); if(!is_array($r)) return $this->defaults();
        return ['mcp_enabled'=>($r['mcp_enabled']??false)===true,'node_agent_enabled'=>($r['node_agent_enabled']??false)===true,'token_hash'=>is_string($r['token_hash']??null)&&preg_match('/^[a-f0-9]{64}$/',$r['token_hash'])?$r['token_hash']:null,'token_updated_at'=>is_string($r['token_updated_at']??null)?$r['token_updated_at']:null];
    }

    /** Toggle the MCP endpoint while preserving the agent setting and token digest. */
    public function setEnabled(bool $enabled): bool { $s=$this->load(); $s['mcp_enabled']=$enabled; return $this->options->update(self::OPTION_KEY,$s); }

    /** Toggle the local Node agent while preserving the MCP setting and token digest. */
    public function setNodeAgentEnabled(bool $enabled): bool { $s=$this->load(); $s['node_agent_enabled']=$enabled; return $this->options->update(self::OPTION_KEY,$s); }

    /** Rotate the bearer token and persist only its SHA-256 digest. */
    /** Persist a runtime bearer digest while keeping plaintext outside the option schema. */
    public function setTokenHash(string $token): bool { $s=$this->load(); $s['token_hash']=hash('sha256',$token); $s['token_updated_at']=gmdate('c'); return $this->options->update(self::OPTION_KEY,$s); }

    /** Rotate the bearer token and persist only its SHA-256 digest. */
    public function rotateToken(): string { $t=bin2hex(random_bytes(32)); $s=$this->load(); $s['token_hash']=hash('sha256',$t); $s['token_updated_at']=gmdate('c'); if(!$this->options->update(self::OPTION_KEY,$s)) throw new \RuntimeException('settings_write_failed'); return $t; }
}
