<?php
/**
 * Adapts WordPress REST requests to MCP authentication and JSON-RPC responses.
 * Authentication runs before body parsing, and WordPress receives an explicit REST response status.
 */
declare(strict_types=1);
namespace MySeoForAll\MCP;
final class McpHttpController
{
    /** Business purpose: compose REST boundaries. Technical behavior: retain authentication and dispatcher seams. */
    public function __construct(private McpAuth $auth,private McpJsonRpcDispatcher $dispatcher){}
    /** Business purpose: register the MCP endpoint. Technical behavior: bind POST route and permission callback when WordPress is available. */
    public function registerRoute():void{if(!function_exists('register_rest_route'))return;register_rest_route('myseo/v1','/mcp',['methods'=>'POST','callback'=>[$this,'handle'],'permission_callback'=>[$this,'permission']]);}
    /** Business purpose: keep REST routing alive for protocol errors. Technical behavior: return true and defer all auth decisions to handle(). */
    public function permission(mixed $request):bool{return true;}
    /** Business purpose: serve MCP over REST. Technical behavior: authenticate before reading JSON and return WP_REST_Response or offline status/body. */
    public function handle(mixed $request):mixed
    {
        $h=[];$raw='';if(is_object($request)&&method_exists($request,'get_headers'))$h=(array)$request->get_headers();
        $a=$this->auth->authenticate($h);if(!($a['ok']??false))return$this->response(['jsonrpc'=>'2.0','id'=>null,'error'=>['code'=>$a['code'],'message'=>$a['message']]],(int)$a['http_status']);
        if(is_object($request)&&method_exists($request,'get_body'))$raw=(string)$request->get_body();$r=$this->dispatcher->dispatch($raw,$a);
        if(($r['body']??null)===null)return$this->response(null,(int)($r['status']??202));
        return$this->response($r['body'],(int)($r['status']??200));
    }
    /** Business purpose: preserve HTTP semantics. Technical behavior: construct WP_REST_Response when available or an offline status/body tuple. */
    private function response(?array $body,int $status):mixed{if(class_exists('WP_REST_Response'))return new \WP_REST_Response($body,$status);return['status'=>$status,'body'=>$body];}
}
