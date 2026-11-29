<?php

/** Business purpose: coordinate hash-aware indexing and bulk backfills. Technical behavior: normalize source arrays, skip unchanged documents before parsing, and return stable batch counters. */
declare(strict_types=1);

namespace MySeoForAll\Index;

final class ContentIndexer
{
    /** Business purpose: compose indexing collaborators. Technical behavior: retain the repository and pure parser without accessing WordPress or the network. */
    public function __construct(private ContentIndexRepository $repository, private ContentElementParser $parser) {}

    /** Business purpose: index one public source document. Technical behavior: hash normalized input, skip identical hashes before parsing, then persist document metadata and parsed elements. */
    public function index(array $item): array
    { $type=(string)($item['object_type']??$item['type']??'');$id=(int)($item['object_id']??$item['id']??0);if($type===''||$id<=0)throw new \InvalidArgumentException('invalid index source');$source=$this->normalize($item['source']??$item);$hash=hash('sha256',json_encode($source,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));$existing=$this->repository->findDocument($type,$id);$status=(string)($item['status']??$source['status']??'publish');$title=(string)($source['title']??$source['name']??'');if($existing&&hash_equals((string)$existing['source_hash'],$hash)&&$existing['status']===$status&&$existing['title']===$title)return ['status'=>'skipped','document_id'=>(int)$existing['id'],'source_hash'=>$hash];$elements=$this->parser->parseDocument($source,$type);$document=['object_type'=>$type,'object_id'=>$id,'taxonomy'=>$item['taxonomy']??null,'title'=>$title,'status'=>$status,'source_hash'=>$hash,'index_status'=>'ready','source_updated_at'=>$item['source_updated_at']??null,'indexed_at'=>gmdate('Y-m-d H:i:s')];$documentId=$this->repository->upsertDocumentWithElements($document,$elements);return ['status'=>'indexed','document_id'=>$documentId,'source_hash'=>$hash,'element_count'=>count($elements)]; }

    /** Business purpose: process legacy content in bounded batches. Technical behavior: continue after per-item failures and report indexed, skipped and failed counts. */
    public function indexBatch(array $items): array
    { $stats=['indexed'=>0,'skipped'=>0,'failed'=>0];foreach($items as $item){try{$result=$this->index(is_array($item)?$item:[]);$stats[$result['status']]++;}catch(\Throwable){$stats['failed']++;}}return $stats; }

    /** Business purpose: create a deterministic source representation. Technical behavior: retain only scalar and nested array data, recursively sort associative keys, and remove runtime-only fields. */
    private function normalize(mixed $value): array
    { $value=is_array($value)?$value:[];foreach(['object_type','object_id','id','type','status','taxonomy','source_updated_at'] as $key)unset($value[$key]);$clean=$this->clean($value);return is_array($clean)?$clean:[]; }

    /** Business purpose: sanitize arbitrary source input before hashing. Technical behavior: recursively retain scalar values and stable list ordering. */
    private function clean(mixed $value): mixed
    { if(is_array($value)){ $result=[];foreach($value as $key=>$item)$result[$key]=$this->clean($item);if(array_keys($result)!==range(0,count($result)-1))ksort($result);return $result;}return is_scalar($value)||$value===null?$value:(string)$value; }
}
