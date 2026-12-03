<?php
/**
 * Implements seven read-only MCP tools with strict input, publication, and privacy boundaries.
 * Every invalid request raises an allowlisted protocol exception and every element output is clean.
 */
declare(strict_types=1);
namespace MySeoForAll\MCP;
use MySeoForAll\Index\ContentIndexRepository;
use MySeoForAll\SEO\Analysis\LocalSeoAnalyzer;
use MySeoForAll\SEO\Context\SeoContext;
use MySeoForAll\SEO\Runtime\WooCommerceProductReader;
use MySeoForAll\Integrations\RankMath\RankMathReadAdapter;
use MySeoForAll\Integrations\RankMath\RankMathSourceObserver;
abstract class McpIndexedTool implements McpToolInterface
{
    /** Business purpose: compose indexed retrieval. Technical behavior: retain the repository seam. */
    public function __construct(protected ContentIndexRepository $repository){}
    /** Business purpose: resolve caller selectors. Technical behavior: use direct ID lookup or typed composite lookup. */
    protected function document(array $a):?array{if(isset($a['document_id'])){if(!is_int($a['document_id'])||$a['document_id']<=0)$this->invalid();return$this->repository->findDocumentById($a['document_id']);}if(isset($a['object_type'],$a['object_id'])){if(!is_string($a['object_type'])||!is_int($a['object_id'])||$a['object_id']<=0)$this->invalid();return$this->repository->findDocument($a['object_type'],$a['object_id']);}$this->invalid();return null;}
    /** Business purpose: reject malformed tool arguments. Technical behavior: throw the allowlisted invalid-params exception. */
    protected function invalid():never{throw new McpRpcException(-32602,'Invalid params');}
    /** Business purpose: reject unauthorized private sources. Technical behavior: throw the allowlisted forbidden exception. */
    protected function forbidden():never{throw new McpRpcException(-32003,'FORBIDDEN');}
    /** Business purpose: enforce a bounded integer. Technical behavior: reject non-integers outside the inclusive range. */
    protected function bounded(array $a,string $key,int $min,int $max):?int{if(!array_key_exists($key,$a))return null;if(!is_int($a[$key])||$a[$key]<$min||$a[$key]>$max)$this->invalid();return$a[$key];}
    /** Business purpose: enforce publication and element privacy. Technical behavior: reject private documents and retain clean rows only. */
    protected function guard(?array $d,array $c):void{if($d&&($d['status']??'publish')!=='publish'&&!($c['can_read_private']??false))$this->forbidden();}
    /** Business purpose: remove internal identifiers. Technical behavior: omit only storage row ID. */
    protected function clean(array $r):array{unset($r['id']);return$r;}
    /** Business purpose: publish a closed schema. Technical behavior: add strict object metadata. */
    protected function schema(array $p,array $r=[]):array{return['type'=>'object','properties'=>$p,'required'=>$r,'additionalProperties'=>false];}
}
final class ListContentTool extends McpIndexedTool
{
    private const TYPES=['post','page','product','category','tag','product_category'];
    /** Return the exact list identifier. */ public function name():string{return'list_content';}
    /** Return a safe description. */ public function description():string{return'List indexed content metadata.';}
    /** Return strict list filters. */ public function inputSchema():array{return$this->schema(['object_types'=>['type'=>'array'],'status'=>['type'=>'string'],'taxonomy'=>['type'=>'string'],'search'=>['type'=>'string'],'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>100],'offset'=>['type'=>'integer','minimum'=>0]]);}
    /** Execute publication-filtered metadata listing. */ public function execute(array $a,array $c):array{$types=$a['object_types']??null;if($types!==null&&(!is_array($types)||array_diff($types,self::TYPES)))$this->invalid();$limit=$this->bounded($a,'limit',1,100)??20;$offset=$this->bounded($a,'offset',0,PHP_INT_MAX)??0;if(!($c['can_read_private']??false)&&isset($a['status'])&&$a['status']!=='publish')return[];$f=['limit'=>$limit,'offset'=>$offset];foreach(['status','taxonomy','search']as$k)if(isset($a[$k]))$f[$k]=(string)$a[$k];if(!($c['can_read_private']??false))$f['status']='publish';$rows=$this->repository->listDocuments($f);if($types!==null)$rows=array_values(array_filter($rows,fn($r)=>in_array($r['object_type']??null,$types,true)));return array_map(fn($r)=>$this->clean($r),$rows);}
}
final class GetContentOutlineTool extends McpIndexedTool
{
    /** Return the exact outline identifier. */ public function name():string{return'get_content_outline';}
    /** Return a safe description. */ public function description():string{return'Read a clean content outline.';}
    /** Return outline selectors. */ public function inputSchema():array{return$this->schema(['document_id'=>['type'=>'integer'],'object_type'=>['type'=>'string'],'object_id'=>['type'=>'integer']]);}
    /** Execute a clean outline read. */ public function execute(array $a,array $c):array{$d=$this->document($a);if(!$d)return['status'=>'not_found'];$this->guard($d,$c);$els=$this->repository->getElements((int)($d['id']??0),['include_blocked'=>false]);$els=array_values(array_filter($els,fn($e)=>($e['privacy_status']??'clean')==='clean'));$o=[];foreach($els as$e)if(in_array($e['element_type']??'', ['h1','h2','h3','h4','term_name'],true))$o[]=$this->clean($e);return['document'=>$this->clean($d),'outline'=>$o,'element_count'=>count($els),'paragraph_count'=>count(array_filter($els,fn($e)=>($e['element_type']??'')==='p'))];}
}
final class ReadContentElementsTool extends McpIndexedTool
{
    /** Return the exact element identifier. */ public function name():string{return'read_content_elements';}
    /** Return a safe description. */ public function description():string{return'Read clean indexed elements.';}
    /** Return strict element filters. */ public function inputSchema():array{return$this->schema(['document_id'=>['type'=>'integer'],'object_type'=>['type'=>'string'],'object_id'=>['type'=>'integer'],'section'=>['type'=>'string'],'element_types'=>['type'=>'array'],'element_indexes'=>['type'=>'array'],'line_start'=>['type'=>'integer'],'line_end'=>['type'=>'integer'],'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>100]]);}
    /** Execute bounded clean-element retrieval. */ public function execute(array $a,array $c):array{$d=$this->document($a);if(!$d)return['status'=>'not_found','elements'=>[]];$this->guard($d,$c);$ls=$this->bounded($a,'line_start',0,PHP_INT_MAX);$le=$this->bounded($a,'line_end',0,PHP_INT_MAX);if($ls!==null&&$le!==null&&$ls>$le)$this->invalid();$limit=$this->bounded($a,'limit',1,100)??50;$f=['include_blocked'=>false];foreach(['section','line_start','line_end']as$k)if(isset($a[$k]))$f[$k]=$a[$k];$rows=$this->repository->getElements((int)($d['id']??0),$f);$rows=array_values(array_filter($rows,fn($e)=>($e['privacy_status']??'clean')==='clean'));if(isset($a['element_types'])&&(!is_array($a['element_types'])))$this->invalid();if(isset($a['element_types']))$rows=array_values(array_filter($rows,fn($e)=>in_array($e['element_type']??null,$a['element_types'],true)));if(isset($a['element_indexes'])&&(!is_array($a['element_indexes'])))$this->invalid();if(isset($a['element_indexes']))$rows=array_values(array_filter($rows,fn($e)=>in_array((int)($e['element_index']??-1),array_map('intval',$a['element_indexes']),true)));return['status'=>'ok','elements'=>array_slice(array_map(fn($e)=>$this->clean($e),$rows),0,$limit)];}
}
final class SearchContentIndexTool extends McpIndexedTool
{
    private const TYPES=['post','page','product','category','tag','product_category'];
    /** Return the exact search identifier. */ public function name():string{return'search_content_index';}
    /** Return a safe description. */ public function description():string{return'Search clean indexed content.';}
    /** Return strict search filters. */ public function inputSchema():array{return$this->schema(['query'=>['type'=>'string','minLength'=>1,'maxLength'=>200],'object_types'=>['type'=>'array'],'element_types'=>['type'=>'array'],'taxonomy'=>['type'=>'string'],'document_id'=>['type'=>'integer'],'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>50]],['query']);}
    /** Execute a bounded publication and privacy-filtered search. */ public function execute(array $a,array $c):array{$q=$a['query']??'';if(!is_string($q)||trim($q)===''||strlen($q)>200)$this->invalid();$types=$a['object_types']??null;if($types!==null&&(!is_array($types)||array_diff($types,self::TYPES)))$this->invalid();if(isset($a['document_id'])&&(!is_int($a['document_id'])||$a['document_id']<=0))$this->invalid();if(isset($a['element_types'])&&(!is_array($a['element_types'])||array_filter($a['element_types'],static fn($v):bool=>!is_string($v))) )$this->invalid();$limit=$this->bounded($a,'limit',1,50)??20;$f=['limit'=>$limit,'include_blocked'=>false];if(isset($a['taxonomy']))$f['taxonomy']=(string)$a['taxonomy'];$rows=$this->repository->searchElements(trim($q),$f);$out=[];foreach($rows as$e){if(($e['privacy_status']??'clean')!=='clean')continue;$d=$this->repository->findDocumentById((int)($e['document_id']??0));if(!$d||(!($c['can_read_private']??false)&&($d['status']??'publish')!=='publish'))continue;if(isset($a['document_id'])&&$a['document_id']!==(int)($d['id']??0))continue;if($types!==null&&!in_array($d['object_type']??null,$types,true))continue;if(isset($a['element_types'])&&!in_array($e['element_type']??null,$a['element_types'],true))continue;if(isset($a['taxonomy'])&&($d['taxonomy']??null)!==$a['taxonomy'])continue;$out[]=$this->clean($e);}return$out;}
}
final class ProductSeoContextTool extends McpIndexedTool
{
    /** Compose product retrieval with the existing sanitized reader. */ public function __construct(ContentIndexRepository $r,private WooCommerceProductReader $reader){parent::__construct($r);}
    /** Return the exact product identifier. */ public function name():string{return'get_product_seo_context';}
    /** Return a safe description. */ public function description():string{return'Read sanitized product SEO context.';}
    /** Return strict product ID constraints. */ public function inputSchema():array{return$this->schema(['product_id'=>['type'=>'integer','minimum'=>1]],['product_id']);}
    /** Execute the existing privacy-filtered reader after source authorization. */ public function execute(array $a,array $c):array{if(!is_int($a['product_id']??null)||$a['product_id']<=0)$this->invalid();$d=$this->repository->findDocument('product',$a['product_id']);$this->guard($d,$c);return$this->reader->readProduct($a['product_id']);}
}
final class AnalyzeSeoRulesTool extends McpIndexedTool
{
    /** Compose local analysis with indexed retrieval. */ public function __construct(ContentIndexRepository $r,private LocalSeoAnalyzer $analyzer){parent::__construct($r);}
    /** Return the exact analysis identifier. */ public function name():string{return'analyze_seo_rules';}
    /** Return a safe description. */ public function description():string{return'Run local SEO rules without network or AI.';}
    /** Return strict analysis selectors. */ public function inputSchema():array{return$this->schema(['object_type'=>['type'=>'string'],'object_id'=>['type'=>'integer','minimum'=>1]],['object_type','object_id']);}
    /** Execute bounded local analysis over clean indexed elements. */ public function execute(array $a,array $c):array{$types=['post','page','product'];if(!is_string($a['object_type']??null)||!in_array($a['object_type'],$types,true)||!is_int($a['object_id']??null)||$a['object_id']<=0)$this->invalid();$d=$this->repository->findDocument($a['object_type'],$a['object_id']);if(!$d)return['status'=>'not_found','findings'=>[]];$this->guard($d,$c);$els=array_values(array_filter($this->repository->getElements((int)($d['id']??0),['include_blocked'=>false]),fn($e)=>($e['privacy_status']??'clean')==='clean'));$content=implode("\n",array_map(fn($e)=>(string)($e['text_content']??''),$els));$source=['id'=>$a['object_id'],'title'=>$d['title']??null,'content'=>$content,'meta_description'=>$d['meta_description']??null,'url'=>$d['url']??null,'canonical'=>$d['canonical']??null,'focus_keyword'=>$d['focus_keyword']??null,'images'=>$d['images']??[],'links'=>$d['links']??[],'internal_links'=>$d['internal_links']??[],'media'=>$d['media']??[],'slug'=>$d['slug']??null];$ctx=SeoContext::fromArray($source,$a['object_type']);$h=['h1'=>0,'h2'=>0,'h3'=>0,'h4'=>0];foreach($els as$e)if(isset($h[$e['element_type']??'']))$h[$e['element_type']]++;$report=$this->analyzer->analyzeReport($ctx);return['status'=>'ok','findings'=>$report['findings'],'groups'=>$report['groups'],'metrics'=>$report['metrics'],'word_count'=>$report['metrics']['word_count'],'element_count'=>count($els),'heading_counts'=>$h];}
}
final class RankMathSeoContextTool extends McpIndexedTool
{
    /** Compose Rank Math adapter and observer factory seam. */ public function __construct(ContentIndexRepository $r,private RankMathReadAdapter $adapter,private mixed $observerFactory=null){parent::__construct($r);}
    /** Return the exact Rank Math identifier. */ public function name():string{return'get_rank_math_seo_context';}
    /** Return a safe description. */ public function description():string{return'Read allowlisted Rank Math SEO fields.';}
    /** Return strict post ID constraints. */ public function inputSchema():array{return$this->schema(['post_id'=>['type'=>'integer','minimum'=>1]],['post_id']);}
    /** Execute allowlisted Rank Math reads after publication authorization. */ public function execute(array $a,array $c):array{if(!is_int($a['post_id']??null)||$a['post_id']<=0)$this->invalid();$d=$this->repository->findDocument('post',$a['post_id']);$this->guard($d,$c);if(!is_callable($this->observerFactory))return['status'=>'unavailable','reason'=>'observer_unavailable'];$o=($this->observerFactory)($a['post_id']);if(!$o instanceof RankMathSourceObserver)return['status'=>'unavailable','reason'=>'observer_unavailable'];return$this->adapter->readAll($o,null);}
}
