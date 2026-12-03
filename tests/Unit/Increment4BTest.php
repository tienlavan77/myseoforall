<?php
declare(strict_types=1);

namespace MySeoForAll\Tests\Unit;

use MySeoForAll\Core\Plugin;
use MySeoForAll\Core\HookDispatcher;
use MySeoForAll\Index\ContentIndexRepository;
use MySeoForAll\Infrastructure\WordPress\OptionStore;
use MySeoForAll\MCP\{McpAuth,McpHttpController,McpJsonRpcDispatcher,McpRpcException,McpSettingsRepository,McpToolInterface,McpToolRegistry,ListContentTool,GetContentOutlineTool,ReadContentElementsTool,SearchContentIndexTool,ProductSeoContextTool,AnalyzeSeoRulesTool,RankMathSeoContextTool};
use MySeoForAll\SEO\Analysis\LocalSeoAnalyzer;
use MySeoForAll\SEO\Runtime\WooCommerceProductReader;
use MySeoForAll\Integrations\RankMath\RankMathReadAdapter;
use PHPUnit\Framework\TestCase;

final class Increment4BTest extends TestCase
{
    /** Build an in-memory option store while recording the autoload decision. */
    private function store(array &$state): OptionStore
    {
        return new OptionStore(static fn(string $k,mixed $d):mixed=>$state[$k]??$d,static function(string $k,mixed $v,bool $a)use(&$state):bool{$state[$k]=$v;$state['_autoload']=$a;return true;});
    }

    /** Build published, private, product, and blocked indexed fixtures. */
    private function repository(): ContentIndexRepository
    {
        $r=new ContentIndexRepository();
        $r->upsertDocumentWithElements(['object_type'=>'post','object_id'=>10,'source_hash'=>'a','status'=>'publish','title'=>'Public post','taxonomy'=>'news','indexed_at'=>'2026-01-01','word_count'=>8],[
            ['section'=>'content','element_index'=>0,'element_type'=>'h1','parent_element_id'=>null,'line_start'=>1,'line_end'=>1,'privacy_status'=>'clean','text_content'=>'Public heading','word_count'=>2],
            ['section'=>'content','element_index'=>1,'element_type'=>'p','parent_element_id'=>0,'line_start'=>2,'line_end'=>3,'privacy_status'=>'clean','text_content'=>'Searchable body','word_count'=>2],
            ['section'=>'content','element_index'=>2,'element_type'=>'p','parent_element_id'=>null,'line_start'=>4,'line_end'=>5,'privacy_status'=>'blocked','text_content'=>'Secret blocked','word_count'=>2]]);
        $r->upsertDocumentWithElements(['object_type'=>'post','object_id'=>11,'source_hash'=>'b','status'=>'draft','title'=>'Draft post','taxonomy'=>'news','indexed_at'=>'2026-01-01','word_count'=>2],[['section'=>'content','element_index'=>0,'element_type'=>'p','parent_element_id'=>null,'line_start'=>1,'line_end'=>1,'privacy_status'=>'clean','text_content'=>'Draft body','word_count'=>2]]);
        $r->upsertDocumentWithElements(['object_type'=>'product','object_id'=>20,'source_hash'=>'c','status'=>'publish','title'=>'Product','taxonomy'=>'shop','indexed_at'=>'2026-01-01','word_count'=>3],[['section'=>'content','element_index'=>0,'element_type'=>'p','parent_element_id'=>null,'line_start'=>1,'line_end'=>1,'privacy_status'=>'clean','text_content'=>'Product body','word_count'=>3]]);
        return $r;
    }

    /** Compose all seven production MCP tools over one repository seam. */
    private function registry(ContentIndexRepository $r): McpToolRegistry
    {
        return new McpToolRegistry([new ListContentTool($r),new GetContentOutlineTool($r),new ReadContentElementsTool($r),new SearchContentIndexTool($r),new ProductSeoContextTool($r,new WooCommerceProductReader()),new AnalyzeSeoRulesTool($r,new LocalSeoAnalyzer()),new RankMathSeoContextTool($r,new RankMathReadAdapter())]);
    }

    /** Dispatch one production tools/call request and return its JSON-RPC body. */
    private function call(McpToolRegistry $r,string $name,array $args=[],array $ctx=['can_read_private'=>false]):array
    {
        return (new McpJsonRpcDispatcher($r))->dispatch(json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>$name,'arguments'=>$args]],JSON_THROW_ON_ERROR),$ctx)['body'];
    }

    /** Verify disabled requests stop before a real tool is called. */
    public function testDisabledReturns503AndDoesNotDispatch():void
    {
        $s=[];$calls=0;$spy=new class($calls)implements McpToolInterface{public function __construct(private int &$c){}public function name():string{return'spy_tool';}public function description():string{return'spy';}public function inputSchema():array{return['type'=>'object'];}public function execute(array $a,array $c):array{$this->c++;return[];}};
        $c=new McpHttpController(new McpAuth(new McpSettingsRepository($this->store($s))),new McpJsonRpcDispatcher(new McpToolRegistry([$spy])));
        $x=$c->handle(new class{public function get_headers():array{return['authorization'=>'Bearer ignored'];}public function get_body():string{return'{}';}});
        self::assertSame(503,$x['status']);self::assertSame(-32001,$x['body']['error']['code']);self::assertSame(0,$calls);
    }

    /** Verify missing, invalid, and array Bearer headers. */
    public function testUnauthorizedCasesAndArrayBearer():void
    {
        $s=['myseo_mcp_settings'=>['mcp_enabled'=>true,'node_agent_enabled'=>false,'token_hash'=>hash('sha256','good'),'token_updated_at'=>null]];
        $a=new McpAuth(new McpSettingsRepository($this->store($s)),static fn(?int $id):bool=>true);
        self::assertSame(-32002,$a->authenticate()['code']);self::assertSame(-32002,$a->authenticate(['Authorization'=>'Bearer bad'])['code']);self::assertTrue($a->authenticate(['authorization'=>['Bearer good']])['ok']);
    }

    /** Verify digest-only rotation, disabled autoload, and immediate revocation. */
    public function testRotationIsHashOnlyAutoloadFalseAndRevokesOldToken():void
    {
        $s=['myseo_mcp_settings'=>['mcp_enabled'=>true,'node_agent_enabled'=>false,'token_hash'=>null,'token_updated_at'=>null]];$r=new McpSettingsRepository($this->store($s));$old=$r->rotateToken();$r->setEnabled(true);self::assertFalse($s['_autoload']);self::assertArrayNotHasKey('token',$s['myseo_mcp_settings']);$new=$r->rotateToken();$s['myseo_mcp_settings']['mcp_enabled']=true;$a=new McpAuth($r);self::assertSame(-32002,$a->authenticate(['authorization'=>'Bearer '.$old])['code']);self::assertSame(hash('sha256',$new),$s['myseo_mcp_settings']['token_hash']);
    }

    /** Verify private access errors and publication-only listing. */
    public function testPrivateDocumentsReturnForbiddenAndListingHidesThem():void
    {
        $r=$this->registry($this->repository());self::assertCount(2,$this->call($r,'list_content')['result']['structuredContent']);self::assertSame(-32003,$this->call($r,'get_content_outline',['document_id'=>2])['error']['code']);self::assertSame(-32003,$this->call($r,'read_content_elements',['document_id'=>2])['error']['code']);self::assertSame(-32003,$this->call($r,'analyze_seo_rules',['object_type'=>'post','object_id'=>11])['error']['code']);
    }

    /** Verify invalid parameter codes across tool validators. */
    public function testInvalidParamsCoverAllBoundaries():void
    {
        $r=$this->registry($this->repository());foreach([['search_content_index',['query'=>'x','document_id'=>0]],['search_content_index',['query'=>'x','element_types'=>['p',2]]],['search_content_index',['query'=>'x','object_types'=>['invalid']]],['read_content_elements',['document_id'=>1,'line_start'=>4,'line_end'=>2]],['analyze_seo_rules',['object_type'=>'other','object_id'=>1]]]as[$n,$a])self::assertSame(-32602,$this->call($r,$n,$a)['error']['code']);
    }

    /** Verify initialize, notification, tools/list, protocol errors, and all seven executions. */
    public function testProtocolAndAllSevenTools():void
    {
        $r=$this->registry($this->repository());$d=new McpJsonRpcDispatcher($r);self::assertSame('2025-03-26',$d->dispatch(json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'initialize']))['body']['result']['protocolVersion']);self::assertSame(202,$d->dispatch(json_encode(['jsonrpc'=>'2.0','method'=>'notifications/initialized']))['status']);self::assertCount(7,$d->dispatch(json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/list']))['body']['result']['tools']);self::assertSame(-32600,$d->dispatch(json_encode(['jsonrpc'=>'1.0','id'=>1,'method'=>'initialize']))['body']['error']['code']);
        self::assertSame('post',$this->call($r,'list_content')['result']['structuredContent'][0]['object_type']);self::assertNotEmpty($this->call($r,'get_content_outline',['document_id'=>1])['result']['structuredContent']['outline']);self::assertCount(1,$this->call($r,'read_content_elements',['document_id'=>1,'line_start'=>1,'line_end'=>3,'element_types'=>['p']])['result']['structuredContent']['elements']);self::assertNotEmpty($this->call($r,'search_content_index',['query'=>'Searchable','taxonomy'=>'news'])['result']['structuredContent']);self::assertArrayHasKey('status',$this->call($r,'get_product_seo_context',['product_id'=>20])['result']['structuredContent']);$a=$this->call($r,'analyze_seo_rules',['object_type'=>'post','object_id'=>10])['result']['structuredContent'];self::assertSame(['h1'=>1,'h2'=>0,'h3'=>0,'h4'=>0],$a['heading_counts']);self::assertArrayHasKey('findings',$a);self::assertSame('unavailable',$this->call($r,'get_rank_math_seo_context',['post_id'=>10])['result']['structuredContent']['status']);self::assertSame([], $this->repository()->searchElements('Secret'));
    }

    /** Verify in-memory element, line, taxonomy, and privacy filters. */
    public function testRepositoryFiltersAndRpcException():void
    {
        $r=$this->repository();self::assertCount(1,$r->getElements(1,['element_type'=>'p','line_start'=>2,'line_end'=>3]));self::assertCount(1,$r->searchElements('Searchable',['taxonomy'=>'news']));self::assertSame([], $r->searchElements('Searchable',['taxonomy'=>'missing']));$e=new McpRpcException(-12345,'ignored');self::assertSame(-32602,$e->rpcCode());self::assertSame('Invalid params',$e->getMessage());
    }

    /** Verify exception redaction and the stable four-module/four-key health contract. */
    public function testExceptionRedactionAndHealth():void
    {
        $t=new class implements McpToolInterface{public function name():string{return'bad_tool';}public function description():string{return'bad';}public function inputSchema():array{return['type'=>'object'];}public function execute(array $a,array $c):array{throw new \RuntimeException('/secret/path: leaked');}};$x=(new McpJsonRpcDispatcher(new McpToolRegistry([$t])))->dispatch(json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>'bad_tool']]));self::assertSame(-32000,$x['body']['error']['code']);self::assertStringNotContainsString('secret',$x['body']['error']['message']);$h=(new Plugin())->health();self::assertSame(['admin','woocommerce','seo','rank_math'],array_column($h['modules'],'name'));self::assertSame(['ai_enabled','ai_configured','ai_settings_state','ai_credential_state'],array_keys($h['ai']));
    }
    /** Build an authenticated REST controller around the production dispatcher for HTTP assertions. */
    private function httpController(array &$state): McpHttpController
    {
        $settings=new McpSettingsRepository($this->store($state));
        return new McpHttpController(new McpAuth($settings),new McpJsonRpcDispatcher(new McpToolRegistry([])));
    }

    /** Build a deterministic REST request double without invoking WordPress. */
    private function request(string $body,array $headers=[]): object
    {
        return new class($body,$headers){public function __construct(private string $body,private array $headers){}public function get_body():string{return $this->body;}public function get_headers():array{return $this->headers;}};
    }

    /** Verify all unauthorized controller paths return HTTP 401 and -32002. */
    public function testUnauthorizedControllerStatusesAndMissingHash():void
    {
        $state=['myseo_mcp_settings'=>['mcp_enabled'=>true,'node_agent_enabled'=>false,'token_hash'=>null,'token_updated_at'=>null]];
        $c=$this->httpController($state);
        foreach([[],['authorization'=>'Bearer wrong']] as $headers){$x=$c->handle($this->request('{}',$headers));self::assertSame(401,$x['status']);self::assertSame(-32002,$x['body']['error']['code']);}
        $state['myseo_mcp_settings']['token_hash']=hash('sha256','current');
        $x=$c->handle($this->request('{}',['authorization'=>'Bearer wrong']));self::assertSame(401,$x['status']);self::assertSame(-32002,$x['body']['error']['code']);
        $r=new McpSettingsRepository($this->store($state));$old=$r->rotateToken();$r->rotateToken();$state['myseo_mcp_settings']['mcp_enabled']=true;$x=$this->httpController($state)->handle($this->request('{}',['authorization'=>'Bearer '.$old]));self::assertSame(401,$x['status']);self::assertSame(-32002,$x['body']['error']['code']);
    }

    /** Verify controller-level parse and method-not-found JSON-RPC errors. */
    public function testControllerParseAndUnknownMethodErrors():void
    {
        $state=['myseo_mcp_settings'=>['mcp_enabled'=>true,'node_agent_enabled'=>false,'token_hash'=>hash('sha256','token'),'token_updated_at'=>null]];$c=$this->httpController($state);
        $x=$c->handle($this->request('{invalid-json',['authorization'=>'Bearer token']));self::assertSame(-32700,$x['body']['error']['code']);
        $x=$c->handle($this->request(json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'unknown/method']),['authorization'=>'Bearer token']));self::assertSame(-32601,$x['body']['error']['code']);
    }

    /** Verify Plugin wires seven real tools and registers rest_api_init through McpModule. */
    public function testPluginCompositionRootRegistersRoute():void
    {
        $state=['myseo_mcp_settings'=>['mcp_enabled'=>true,'node_agent_enabled'=>false,'token_hash'=>hash('sha256','token'),'token_updated_at'=>null]];$dispatcher=new HookDispatcher(static function(...$args):void{});$plugin=new Plugin(null,null,null,$this->store($state),null,$dispatcher);$plugin->boot();
        self::assertContains('rest_api_init',array_column($dispatcher->registrations(),'hook'));
        $moduleProperty=new \ReflectionProperty($plugin,'mcpModule');$moduleProperty->setAccessible(true);$module=$moduleProperty->getValue($plugin);$controllerProperty=new \ReflectionProperty($module,'controller');$controllerProperty->setAccessible(true);$controller=$controllerProperty->getValue($module);
        $x=$controller->handle($this->request(json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/list']),['authorization'=>'Bearer token']));$names=array_column($x['body']['result']['tools'],'name');self::assertSame(['list_content','get_content_outline','read_content_elements','search_content_index','get_product_seo_context','analyze_seo_rules','get_rank_math_seo_context'],$names);
    }

    /** Verify section, object type, document ID, analysis counts, and blocked privacy filters. */
    public function testRemainingToolFiltersAndBlockedPrivacy():void
    {
        $r=$this->registry($this->repository());$x=$this->call($r,'read_content_elements',['document_id'=>1,'section'=>'content']);self::assertCount(2,$x['result']['structuredContent']['elements']);
        $x=$this->call($r,'search_content_index',['query'=>'Searchable','object_types'=>['post'],'document_id'=>1]);self::assertCount(1,$x['result']['structuredContent']);$a=$this->call($r,'analyze_seo_rules',['object_type'=>'post','object_id'=>10])['result']['structuredContent'];self::assertArrayHasKey('word_count',$a);self::assertArrayHasKey('element_count',$a);
        $outline=$this->call($r,'get_content_outline',['document_id'=>1])['result']['structuredContent'];self::assertStringNotContainsString('Secret blocked',json_encode($outline));$elements=$this->call($r,'read_content_elements',['document_id'=>1])['result']['structuredContent']['elements'];self::assertStringNotContainsString('Secret blocked',json_encode($elements));$search=$this->call($r,'search_content_index',['query'=>'Secret']);self::assertSame([], $search['result']['structuredContent']);
    }
}
