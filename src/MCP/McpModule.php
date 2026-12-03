<?php
/**
 * Registers the MCP HTTP route as an optional read-only module.
 * The module keeps MCP health outside the four existing module health records.
 */
declare(strict_types=1);
namespace MySeoForAll\MCP;
use MySeoForAll\Core\Contracts\Module;
use MySeoForAll\Core\HookDispatcher;
final class McpModule implements Module
{
    private bool $registered=false;
    /** Business purpose: compose MCP route dependencies. Technical behavior: retain dispatcher and controller seams. */
    public function __construct(private McpHttpController $controller,private ?HookDispatcher $dispatcher=null){}
    /** Business purpose: expose the composed MCP service. Technical behavior: mark registration without side effects. */
    public function register():void{$this->registered=true;}
    /** Business purpose: attach the HTTP endpoint. Technical behavior: register rest_api_init through the guarded dispatcher. */
    public function boot():void{if(!$this->dispatcher||!$this->dispatcher->canDispatch())return;$this->dispatcher->addAction('rest_api_init',[$this->controller,'registerRoute'],10,1);}
    /** Business purpose: report module availability. Technical behavior: return true when the controller exists. */
    public function isAvailable():bool{return$this->registered||$this->controller instanceof McpHttpController;}
    /** Business purpose: expose bounded health. Technical behavior: omit tokens and runtime payloads. */
    public function health():array{return['name'=>'mcp','available'=>$this->isAvailable(),'write_allowed'=>false,'route'=>'/wp-json/myseo/v1/mcp'];}
}
