<?php

/** Business purpose: connect the content index engine to WordPress lifecycle events. Technical behavior: register named hooks, filter autosaves and unsupported taxonomies, and fail closed when platform APIs are absent. */
declare(strict_types=1);

namespace MySeoForAll\Index;

use MySeoForAll\Core\Contracts\Module;
use MySeoForAll\Core\HookDispatcher;

final class ContentIndexModule implements Module
{
    private bool $busy = false;

    /** Business purpose: compose index services and lifecycle seams. Technical behavior: accept pure collaborators and an optional source loader for offline tests. */
    public function __construct(private ContentIndexer $indexer, private ContentIndexRepository $repository, private ?HookDispatcher $dispatcher = null, private mixed $sourceLoader = null, private mixed $autosaveGuard = null, private mixed $revisionGuard = null) {}

    /** Business purpose: expose the already-composed index services. Technical behavior: keep registration side-effect free. */
    public function register(): void {}

    /** Business purpose: attach all required index synchronization hooks. Technical behavior: use named listeners and WordPress argument counts through HookDispatcher. */
    public function boot(): void
    { if($this->dispatcher===null||!$this->dispatcher->canDispatch())return;$this->dispatcher->addAction('save_post',[$this,'onSavePost'],10,3);$this->dispatcher->addAction('wp_trash_post',[$this,'onDeletePost'],10,1);$this->dispatcher->addAction('before_delete_post',[$this,'onDeletePost'],10,1);$this->dispatcher->addAction('created_term',[$this,'onTermChange'],10,3);$this->dispatcher->addAction('edited_term',[$this,'onTermChange'],10,3);$this->dispatcher->addAction('delete_term',[$this,'onTermDelete'],10,4); }

    /** Business purpose: report index availability without exposing source data. Technical behavior: return stable module health fields. */
    public function health(): array
    { return ['name'=>'index','available'=>true,'message'=>'Content Index sẵn sàng.','write_allowed'=>true,'frontend_owned'=>false,'dependency_ready'=>true]; }

    /** Business purpose: indicate that the pure index engine is always usable. Technical behavior: return true even when WordPress hooks are unavailable for offline bulk indexing. */
    public function isAvailable(): bool { return true; }

    /** Business purpose: synchronize a post, page or product after save. Technical behavior: reject autosave, revisions and auto-drafts before loading or writing source data. */
    public function onSavePost($postId,$post=null,$update=true): void
    { if($this->busy||$this->isAutosave((int)$postId)||$this->isRevision((int)$postId))return;$raw=$this->loadPost((int)$postId,$post);if(!is_array($raw))return;$type=(string)($raw['post_type']??$raw['object_type']??'');if(!in_array($type,['post','page','product'],true)||($raw['post_status']??'publish')==='auto-draft')return;$this->busy=true;try{$this->indexer->index(['object_type'=>$type,'object_id'=>(int)$postId,'status'=>(string)($raw['post_status']??'publish'),'source'=>$raw]);}finally{$this->busy=false;} }

    /** Business purpose: remove a post-family document when trashed or deleted. Technical behavior: use the exact allowlisted post type and object ID. */
    public function onDeletePost($postId): void
    { $raw=$this->loadPost((int)$postId,null);$type=is_array($raw)?(string)($raw['post_type']??'post'):'post';if(in_array($type,['post','page','product'],true))$this->repository->deleteByObject($type,(int)$postId); }

    /** Business purpose: synchronize an allowed taxonomy term. Technical behavior: map WordPress taxonomy names to closed object types and ignore all other taxonomies. */
    public function onTermChange($termId,$ttId=null,$taxonomy=''): void
    { $type=$this->taxonomyType((string)$taxonomy);if($type===null)return;$term=$this->loadTerm((int)$termId);if(!is_array($term))return;$this->indexer->index(['object_type'=>$type,'object_id'=>(int)$termId,'taxonomy'=>(string)$taxonomy,'status'=>'publish','source'=>$term]); }

    /** Business purpose: remove an allowed taxonomy term. Technical behavior: map only category, post_tag and product_cat before deletion. */
    public function onTermDelete($termId,$ttId=null,$taxonomy='',$deletedTerm=null): void
    { $type=$this->taxonomyType((string)$taxonomy);if($type!==null)$this->repository->deleteByObject($type,(int)$termId); }

    /** Business purpose: load a post snapshot safely. Technical behavior: prefer the injected seam, then guarded WordPress APIs, and project only scalar public fields. */
    private function loadPost(int $id,mixed $post): ?array
    { $raw=is_callable($this->sourceLoader)?($this->sourceLoader)('post',$id,$post):($post??(function_exists('get_post')?get_post($id):null));if(is_array($raw))return $raw;if(!is_object($raw))return null;return ['id'=>$raw->ID??$id,'post_type'=>$raw->post_type??'','post_status'=>$raw->post_status??'publish','title'=>$raw->post_title??'','content'=>$raw->post_content??'','short_description'=>$raw->post_excerpt??'']; }

    /** Business purpose: load a taxonomy snapshot safely. Technical behavior: prefer the injected seam and otherwise use guarded term APIs without fatal errors. */
    private function loadTerm(int $id): ?array
    { $raw=is_callable($this->sourceLoader)?($this->sourceLoader)('term',$id,null):(function_exists('get_term')?get_term($id):null);if(is_array($raw))return $raw;if(!is_object($raw))return null;return ['id'=>$raw->term_id??$id,'name'=>$raw->name??'','description'=>$raw->description??'']; }

    /** Business purpose: map taxonomy names to the closed index vocabulary. Technical behavior: return null for unsupported taxonomies. */
    private function taxonomyType(string $taxonomy): ?string { return ['category'=>'category','post_tag'=>'tag','product_cat'=>'product_category'][$taxonomy]??null; }

    /** Business purpose: avoid indexing autosaves. Technical behavior: call the WordPress guard only when available. */
    private function isAutosave(int $postId): bool
    { if (is_callable($this->autosaveGuard)) return (bool) ($this->autosaveGuard)($postId); return (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || (function_exists('wp_is_post_autosave') && (bool) wp_is_post_autosave($postId)); }

    /** Business purpose: avoid indexing revisions. Technical behavior: call the WordPress guard only when available. */
    private function isRevision(int $postId): bool
    { if (is_callable($this->revisionGuard)) return (bool) ($this->revisionGuard)($postId); return function_exists('wp_is_post_revision') && (bool) wp_is_post_revision($postId); }
}
