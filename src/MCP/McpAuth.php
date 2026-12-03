<?php
/**
 * Enforces MCP enablement, bearer authentication, and private-content capability.
 * It returns stable protocol codes without reading content before authentication succeeds.
 */
declare(strict_types=1);
namespace MySeoForAll\MCP;
final class McpAuth
{
    public const DISABLED=-32001;public const UNAUTHORIZED=-32002;public const FORBIDDEN=-32003;
    /** Business purpose: compose the authentication policy. Technical behavior: retain settings and capability seams. */
    public function __construct(private McpSettingsRepository $settings,private mixed $canReadPrivate=null){}
    /** Business purpose: gate every request. Technical behavior: check disabled state, digest, and optional target capability. */
    public function authenticate(array $headers=[],?int $postId=null):array{$s=$this->settings->load();if(!$s['mcp_enabled'])return['ok'=>false,'code'=>self::DISABLED,'message'=>'MCP_DISABLED','http_status'=>503];$h='';foreach($headers as $k=>$v)if(strtolower((string)$k)==='authorization'){$h=is_array($v)?(string)($v[0]??''):(string)$v;}if(!preg_match('/^Bearer\s+(.+)$/i',trim($h),$m)||!is_string($s['token_hash'])||!hash_equals($s['token_hash'],hash('sha256',trim($m[1]))))return['ok'=>false,'code'=>self::UNAUTHORIZED,'message'=>'UNAUTHORIZED','http_status'=>401];if($postId!==null&&!$this->canRead($postId))return['ok'=>false,'code'=>self::FORBIDDEN,'message'=>'FORBIDDEN','http_status'=>403];return['ok'=>true,'http_status'=>200,'can_read_private'=>$this->canRead(null)];}
    /** Business purpose: resolve private access. Technical behavior: use the seam or guarded WordPress capability APIs. */
    public function canRead(?int $id):bool{if(is_callable($this->canReadPrivate))return(bool)($this->canReadPrivate)($id);if(function_exists('current_user_can'))return$id===null?(bool)current_user_can('manage_options'):(bool)(current_user_can('manage_options')||current_user_can('edit_post',$id));return false;}
}
