<?php
/**
 * Implements bounded MCP JSON-RPC dispatch with safe protocol error mapping.
 * Public MCP exceptions retain allowlisted codes while unexpected failures are redacted.
 */
declare(strict_types=1);
namespace MySeoForAll\MCP;
final class McpJsonRpcDispatcher
{
    /** Business purpose: compose protocol dispatch. Technical behavior: retain registry and advertised version. */
    public function __construct(private McpToolRegistry $registry,private string $version='2025-03-26'){}
    /** Business purpose: process one request. Technical behavior: parse, validate, dispatch and map safe exceptions. */
    public function dispatch(string $raw,array $authContext=[]):array
    {
        try{$r=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\Throwable){return$this->error(null,-32700,'Parse error');}
        if(!is_array($r)||($r['jsonrpc']??null)!=='2.0'||!is_string($r['method']??null)||$r['method']===''||(isset($r['params'])&&!is_array($r['params'])))return$this->error($r['id']??null,-32600,'Invalid Request');
        $id=$r['id']??null;$m=$r['method'];$p=$r['params']??[];
        if($m==='notifications/initialized'&&!array_key_exists('id',$r))return['status'=>202,'body'=>null];
        try{
            if($m==='initialize')return$this->ok($id,['protocolVersion'=>$this->version,'capabilities'=>['tools'=>(object)[]],'serverInfo'=>['name'=>'myseoforall-mcp','version'=>'1.0.0']]);
            if($m==='tools/list')return$this->ok($id,['tools'=>$this->registry->definitions()]);
            if($m==='tools/call'){if(!is_string($p['name']??null)||isset($p['arguments'])&&!is_array($p['arguments']))return$this->error($id,-32602,'Invalid params');$t=$this->registry->get($p['name']);if(!$t)return$this->error($id,-32601,'Method not found');$v=$t->execute($p['arguments']??[],$authContext);return$this->ok($id,['content'=>[['type'=>'text','text'=>json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]],'structuredContent'=>$v,'isError'=>false]);}
            return$this->error($id,-32601,'Method not found');
        }catch(McpRpcException $e){return$this->error($id,$e->rpcCode(),$e->publicMessage());}catch(\Throwable){return$this->error($id,-32000,'Internal error');}
    }
    /** Business purpose: build successful responses. Technical behavior: wrap result in JSON-RPC 2.0 fields. */
    private function ok(mixed $id,array $r):array{return['status'=>200,'body'=>['jsonrpc'=>'2.0','id'=>$id,'result'=>$r]];}
    /** Business purpose: build bounded errors. Technical behavior: map forbidden to HTTP 403 and keep all other protocol errors at HTTP 200. */
    private function error(mixed $id,int $c,string $m):array{$status=$c===-32003?403:200;return['status'=>$status,'body'=>['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>$c,'message'=>$m]]];}
}
