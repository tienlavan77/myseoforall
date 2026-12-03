<?php
/**
 * Provides exact registration and metadata projection for the seven read-only MCP tools.
 * The registry rejects malformed names and duplicate registrations before dispatch.
 */
declare(strict_types=1);
namespace MySeoForAll\MCP;
final class McpToolRegistry
{
    private array $tools=[];
    /** Business purpose: compose the closed registry. Technical behavior: register each supplied tool. */
    public function __construct(array $tools=[]){foreach($tools as $tool)$this->register($tool);}
    /** Business purpose: close the callable surface. Technical behavior: validate names and reject duplicates. */
    public function register(McpToolInterface $tool):void{$n=$tool->name();if(!preg_match('/^[a-z][a-z0-9_]{1,63}$/',$n))throw new \InvalidArgumentException('invalid_tool_name');if(isset($this->tools[$n]))throw new \LogicException('duplicate_tool');$this->tools[$n]=$tool;}
    /** Business purpose: resolve one requested tool. Technical behavior: exact lookup only. */
    public function get(string $name):?McpToolInterface{return$this->tools[$name]??null;}
    /** Business purpose: expose registry state for tests. Technical behavior: return tools in insertion order. */
    public function all():array{return array_values($this->tools);}
    /** Business purpose: serve tools/list. Technical behavior: project safe metadata only. */
    public function definitions():array{return array_map(static fn(McpToolInterface $t):array=>['name'=>$t->name(),'description'=>$t->description(),'inputSchema'=>$t->inputSchema()],$this->all());}
}
