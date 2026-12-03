<?php
/**
 * Represents a public MCP JSON-RPC failure that may safely cross the protocol boundary.
 * Only the allowlisted code and message values are retained; internal exceptions remain redacted.
 */
declare(strict_types=1);
namespace MySeoForAll\MCP;
final class McpRpcException extends \RuntimeException
{
    private const ALLOWED=[-32601=>'Method not found',-32602=>'Invalid params',-32003=>'FORBIDDEN'];
    /** Business purpose: create a safe protocol error. Technical behavior: reject non-allowlisted codes and normalize the public message. */
    public function __construct(private int $rpcCode,string $message)
    {
        $this->rpcCode = isset(self::ALLOWED[$rpcCode]) ? $rpcCode : -32602;
        parent::__construct(self::ALLOWED[$this->rpcCode]);
    }
    /** Business purpose: expose the protocol code. Technical behavior: return the normalized allowlisted integer. */
    public function rpcCode():int{return $this->rpcCode;}
    /** Business purpose: expose the public error text. Technical behavior: return RuntimeException's already-safe message. */
    public function publicMessage():string{return$this->getMessage();}
}
