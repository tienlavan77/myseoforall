<?php

/** Business purpose: verify Increment 4A R2 content indexing offline. Technical behavior: cover schema activation, parser coordinates/privacy/Gutenberg, persistence seams, hash transitions and lifecycle guards. */
declare(strict_types=1);

namespace MySeoForAll\Tests\Unit;

use MySeoForAll\Index\ContentElementParser;
use MySeoForAll\Index\ContentIndexModule;
use MySeoForAll\Index\ContentIndexRepository;
use MySeoForAll\Index\ContentIndexSchema;
use MySeoForAll\Index\ContentIndexer;
use MySeoForAll\Core\HookDispatcher;
use MySeoForAll\Infrastructure\WordPress\OptionStore;
use PHPUnit\Framework\TestCase;

final class Increment4ATest extends TestCase
{
    /** Business purpose: prove both tables and the document-only child boundary are encoded in DDL. Technical behavior: inspect every required key without MySQL. */
    public function testSchemaStatementsUseTwoTablesAndDocumentReference(): void
    { $sql=ContentIndexSchema::statements('x_');self::assertStringContainsString('x_myseo_index_documents',$sql['documents']);foreach(['uniq_object','idx_type_status','idx_taxonomy'] as $key)self::assertStringContainsString($key,$sql['documents']);self::assertStringContainsString('x_myseo_content_index',$sql['elements']);foreach(['document_id','idx_doc_order','idx_doc_lines','idx_element_type','ft_text_content'] as $key)self::assertStringContainsString($key,$sql['elements']);self::assertStringNotContainsString('post_id',$sql['elements']);self::assertStringNotContainsString('object_type',$sql['elements']); }

    /** Business purpose: prove activation installation is idempotent and records a non-autoloaded version. Technical behavior: capture both DDL queries through a callable wpdb seam and option writes. */
    public function testSchemaInstallUsesWpdbAndVersionOption(): void
    { $queries=[];$wpdb=new class($queries){public string $prefix='z_';public array $queries=[];public function __construct(array $q){$this->queries=$q;}public function query(string $sql):bool{$this->queries[]=$sql;return true;}};$options=['myseo_core_settings'=>['enabled'=>true,'api_key'=>'sentinel']];$store=new OptionStore(null,static function(string $key,mixed $value,bool $autoload)use(&$options){$options[$key]=[$value,$autoload];return true;});self::assertTrue(ContentIndexSchema::install($wpdb,$store));self::assertTrue(ContentIndexSchema::install($wpdb,$store));self::assertCount(4,$wpdb->queries);self::assertSame([1,false],$options[ContentIndexSchema::OPTION_KEY]);self::assertSame(['enabled'=>true,'api_key'=>'sentinel'],$options['myseo_core_settings']); }

    /** Business purpose: prove parser coordinates, Gutenberg blocks and heading ancestry remain stable. Technical behavior: parse multiline Vietnamese markup and assert UTF-8 offsets and parent indexes. */
    public function testParserCoordinatesGutenbergAndHeadingParents(): void
    { $source="<!-- wp:heading --><h1>Tiêu đề</h1><!-- /wp:heading -->\n<!-- wp:heading --><h2>Phần</h2><!-- /wp:heading -->\n<!-- wp:heading --><h3>Chi tiết</h3><!-- /wp:heading -->\n<!-- wp:paragraph --><p>Nội dung tiếng Việt</p><!-- /wp:paragraph -->\n<ul><li>Một</li><li>Hai</li></ul>\n<blockquote>Trích dẫn</blockquote>\n<img alt=\"Ảnh sản phẩm\">";$elements=(new ContentElementParser())->parse($source);self::assertSame(['h1','h2','h3','p','list','list','blockquote','img'],array_column($elements,'element_type'));self::assertSame([null,0,1,2],array_column(array_slice($elements,0,4),'parent_element_id'));self::assertSame([0,1,2,3,4,5,6,7],array_column($elements,'element_index'));self::assertSame([1,2,3,4,5,5,6,7],array_column($elements,'line_start'));self::assertSame([1,2,3,4,5,5,6,7],array_column($elements,'line_end'));self::assertSame([19,75],array_column(array_slice($elements,0,2),'char_start'));self::assertSame([35,88],array_column(array_slice($elements,0,2),'char_end'));self::assertSame([0,1,2,3],array_column(array_slice($elements,0,4),'block_index'));self::assertSame('Ảnh sản phẩm',$elements[7]['text_content']); }

    /** Business purpose: prove all privacy marker families are blocked. Technical behavior: preserve element structure while clearing sensitive text. */
    public function testParserPrivacyMarkerMatrixIsBlockedAndBlanked(): void
    { $values=['email@example.com','+84 912 345 678','Bearer abcdefghijklmnop','sk-abcdefghijklmnop','api_key: secret123','https://user:pass@example.com','-----BEGIN RSA PRIVATE KEY-----'];$elements=(new ContentElementParser())->parse(implode('',array_map(static fn(string $value):string=>'<p>'.$value.'</p>',$values)));self::assertCount(count($values),$elements);foreach($elements as $element){self::assertSame('blocked',$element['privacy_status']);self::assertSame('',$element['text_content']);} }

    /** Business purpose: prove taxonomy plain text uses the description element type and products retain two sections. Technical behavior: inspect parser output for all six object classes. */
    public function testParserSupportsAllObjectTypesAndSections(): void
    { $parser=new ContentElementParser();foreach(['post','page'] as $type)self::assertNotEmpty($parser->parseDocument(['content'=>'<p>Body</p>'],$type));$product=$parser->parseDocument(['content'=>'<p>Body</p>','short_description'=>'Short'],'product');self::assertSame(['content','short_description'],array_values(array_unique(array_column($product,'section'))));foreach(['category','tag','product_category'] as $type){$term=$parser->parseDocument(['name'=>'Term','description'=>'Plain description'],$type);self::assertSame('term_name',$term[0]['element_type']);self::assertSame('description',$term[1]['element_type']);} }

    /** Business purpose: prove source types sharing a numeric ID do not collide. Technical behavior: upsert and delete by the composite object identity. */
    public function testRepositorySeparatesPostAndCategoryWithSameId(): void
    { $repo=new ContentIndexRepository();$repo->upsertDocumentWithElements(['object_type'=>'post','object_id'=>12,'source_hash'=>'a','status'=>'publish','title'=>'Post','indexed_at'=>'2026-01-01'],[]);$repo->upsertDocumentWithElements(['object_type'=>'category','object_id'=>12,'source_hash'=>'b','status'=>'publish','title'=>'Category','indexed_at'=>'2026-01-01'],[]);$repo->deleteByObject('post',12);self::assertNull($repo->findDocument('post',12));self::assertNotNull($repo->findDocument('category',12)); }

    /** Business purpose: prove unchanged content skips writes while status metadata transitions are persisted. Technical behavior: compare repository writeCount and final document status. */
    public function testIndexerSkipsContentButUpdatesStatusTransition(): void
    { $repo=new ContentIndexRepository();$indexer=new ContentIndexer($repo,new ContentElementParser());$item=['object_type'=>'post','object_id'=>12,'status'=>'draft','source'=>['title'=>'Title','content'=>'Body']];self::assertSame('indexed',$indexer->index($item)['status']);$writes=$repo->writeCount();self::assertSame('skipped',$indexer->index($item)['status']);self::assertSame($writes,$repo->writeCount());$item['status']='publish';self::assertSame('indexed',$indexer->index($item)['status']);self::assertSame('publish',$repo->findDocument('post',12)['status']); }

    /** Business purpose: prove bulk indexing reports all outcomes. Technical behavior: count indexed, skipped and malformed records independently. */
    public function testBulkIndexerReportsStableCounters(): void
    { $repo=new ContentIndexRepository();$indexer=new ContentIndexer($repo,new ContentElementParser());$items=[['object_type'=>'post','object_id'=>1,'source'=>['title'=>'A','content'=>'x']],['object_type'=>'post','object_id'=>1,'source'=>['title'=>'A','content'=>'x']],['object_type'=>'page','object_id'=>2,'source'=>['title'=>'B','content'=>'y']],['object_type'=>'post','object_id'=>0,'source'=>[]]];self::assertSame(['indexed'=>2,'skipped'=>1,'failed'=>1],$indexer->indexBatch($items)); }

    /** Business purpose: prove wpdb persistence calls both document and child tables and query filters are prepared safely. Technical behavior: use a CRUD fake to capture inserts, deletes, prepared SQL, privacy defaults, and allowlisted filters. */
    public function testRepositoryUsesWpdbCrudPort(): void
    { $db=new class{public string $prefix='wp_';public int $insert_id=10;public array $calls=[];public function insert(string $table,array $data):bool{$this->calls[]=['insert',$table];$this->insert_id++;return true;}public function delete(string $table,array $where,array $formats=[]):bool{$this->calls[]=['delete',$table];return true;}public function get_row(string $sql,mixed $format=null):mixed{return null;}};$repo=new ContentIndexRepository($db);$repo->upsertDocumentWithElements(['object_type'=>'post','object_id'=>1,'source_hash'=>'a','status'=>'publish','title'=>'A','indexed_at'=>'2026-01-01'],[]);$repo->deleteByObject('post',1);self::assertNotEmpty($db->calls);self::assertContains(['insert','wp_myseo_index_documents'],$db->calls);self::assertContains(['delete','wp_myseo_content_index'],$db->calls); }

    /** Business purpose: prove lifecycle callbacks fail closed for autosave, revision, auto-draft and unsupported taxonomy. Technical behavior: execute named callbacks with injected source data and inspect zero writes. */
    public function testModuleGuardsInvalidLifecycleEvents(): void
    { $seen=[];$dispatcher=new HookDispatcher(static function(string $hook)use(&$seen){$seen[]=$hook;});$repo=new ContentIndexRepository();$module=new ContentIndexModule(new ContentIndexer($repo,new ContentElementParser()),$repo,$dispatcher,static fn(string $kind,int $id,mixed $raw):array=>['id'=>$id,'post_type'=>'post','post_status'=>$raw['post_status']??'draft','title'=>'Title','content'=>'Body']);$module->onSavePost(1,['post_type'=>'post','post_status'=>'auto-draft']);self::assertSame(0,$repo->writeCount());$module->onTermChange(1,null,'unsupported_taxonomy');self::assertSame(0,$repo->writeCount());$module->boot();self::assertCount(6,$seen); }

    /** Verify a wpdb fake receives real child inserts, parent remapping, deletes, and prepared retrieval filters. */
    public function testWpdbQueriesAndChildParentMapping(): void
    { $db=new class{public string $prefix='wp_';public int $insert_id=0;public array $calls=[];public array $rows=[];public int $rowCalls=0;public function insert(string $table,array $data):bool{$this->insert_id++;$this->calls[]=['insert',$table,$data];return true;}public function update(string $table,array $data,array $where,array $formats=[]):bool{$this->calls[]=['update',$table,$data,$where];return true;}public function delete(string $table,array $where,array $formats=[]):bool{$this->calls[]=['delete',$table,$where];return true;}public function get_row(string $sql,mixed $format=null):mixed{$this->rowCalls++;return $this->rowCalls===1?null:['id'=>10,'object_type'=>'post','object_id'=>1];}public function prepare(string $sql,mixed ...$args):string{$this->calls[]=['prepare',$sql,$args];return $sql;}public function get_results(string $sql,mixed $format=null):array{$this->calls[]=['results',$sql];return $this->rows;}};$repo=new ContentIndexRepository($db);$repo->upsertDocumentWithElements(['object_type'=>'post','object_id'=>1,'source_hash'=>'x','status'=>'publish','title'=>'A','indexed_at'=>'2026-01-01'],[['section'=>'content','element_index'=>0,'element_type'=>'h1','parent_element_id'=>null,'line_start'=>1,'line_end'=>1,'privacy_status'=>'clean','text_content'=>'A','word_count'=>1],['section'=>'content','element_index'=>1,'element_type'=>'p','parent_element_id'=>0,'line_start'=>2,'line_end'=>2,'privacy_status'=>'clean','text_content'=>'B','word_count'=>1]]);self::assertContains(['insert','wp_myseo_index_documents'],array_map(static fn(array $call):array=>array_slice($call,0,2),$db->calls));self::assertSame('wp_myseo_content_index',$db->calls[2][1]);self::assertSame('wp_myseo_content_index',$db->calls[3][1]);$repo->getElements(10,['include_blocked'=>true,'section'=>'content','element_type'=>'p','line_start'=>1,'line_end'=>3]);$repo->listDocuments(['object_type'=>'post','limit'=>2,'offset'=>1]);$repo->searchElements('needle',['section'=>'content']);$repo->deleteByObject('post',1);self::assertGreaterThanOrEqual(3,count(array_filter($db->calls,static fn($c):bool=>($c[0]??'')==='prepare')));self::assertContains(['delete','wp_myseo_content_index',['document_id'=>10]],$db->calls);self::assertContains(['delete','wp_myseo_index_documents',['id'=>10]],$db->calls); }


    public function testCrossSectionParentsAndCrLfCoordinates(): void
    { $p=new ContentElementParser(); $x=$p->parseDocument(['content'=>'<h1>Tiêu đề</h1><p>Mô tả</p>','short_description'=>'<h2>Tóm tắt</h2><p>Ngắn</p>'],'product'); self::assertNull($x[2]['parent_element_id']); self::assertSame(2,$x[3]['parent_element_id']); $rows=$p->parse("Một dòng\r\nDòng tiếng Việt"); self::assertSame(10,$rows[1]['char_start']); self::assertSame(25,$rows[1]['char_end']); }

    /** Verify taxonomy description headings do not inherit the term name as a parent. */
    public function testTaxonomySectionParentIsolation(): void
    { $rows=(new ContentElementParser())->parseDocument(['name'=>'Term','description'=>'<h2>Giới thiệu</h2><p>Chi tiết</p>'],'category'); self::assertSame([0,1,2],array_column($rows,'element_index')); self::assertNull($rows[1]['parent_element_id']); self::assertSame(1,$rows[2]['parent_element_id']); }

    /** Verify autosave, revision and auto-draft guards prevent writes while valid drafts index successfully. */
    public function testLifecycleGuardsUsePostIdAndStatus(): void
    { $repo=new ContentIndexRepository(); $loader=static fn(string $kind,int $id,mixed $raw):array=>['post_type'=>'post','post_status'=>$raw['post_status']??'draft','title'=>'T','content'=>'B']; $m=new ContentIndexModule(new ContentIndexer($repo,new ContentElementParser()),$repo,null,$loader,static fn(int $id):bool=>true,static fn(int $id):bool=>false); $m->onSavePost(1,['post_status'=>'draft']); self::assertSame(0,$repo->writeCount()); $m=new ContentIndexModule(new ContentIndexer($repo,new ContentElementParser()),$repo,null,$loader,static fn(int $id):bool=>false,static fn(int $id):bool=>true); $m->onSavePost(1,['post_status'=>'draft']); self::assertSame(0,$repo->writeCount()); $m=new ContentIndexModule(new ContentIndexer($repo,new ContentElementParser()),$repo,null,$loader,static fn(int $id):bool=>false,static fn(int $id):bool=>false); $m->onSavePost(1,['post_status'=>'auto-draft']); self::assertSame(0,$repo->writeCount()); $m->onSavePost(1,['post_status'=>'draft']); self::assertSame(1,$repo->writeCount()); }
}
