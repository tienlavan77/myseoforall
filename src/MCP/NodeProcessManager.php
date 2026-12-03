<?php
/**
 * Process boundary for the local My SEO agent.
 *
 * Business purpose: start, stop, and inspect the agent without allowing user
 * input to become a shell command. Technical behavior: execute one fixed CLI
 * path through an injected runner, bound process I/O, and private loopback health.
 */
namespace MySeoForAll\MCP;

final class NodeProcessManager
{
    public const ALLOWED = ['start', 'stop', 'status'];

    /** Construct the process boundary with optional offline seams and loopback settings. */
    public function __construct(
        private readonly ?string $binary = null,
        private readonly mixed $runner = null,
        private readonly mixed $healthProbe = null,
        private readonly mixed $capabilityProbe = null,
        private readonly ?int $port = null,
        private readonly mixed $httpProbe = null,
        private readonly mixed $envResolver = null,
        private readonly mixed $internalTokenResolver = null,
        private readonly mixed $nodeBinaryResolver = null
    ) {}

    /** Resolve one executable Node binary through closed, deterministic search rules. */
    public function resolveNodeBinary(): ?string
    {
        if (is_callable($this->nodeBinaryResolver)) {
            $resolved = ($this->nodeBinaryResolver)();
            return is_string($resolved) && $resolved !== '' && is_executable($resolved) ? $resolved : null;
        }
        $configured = getenv('MYSEO_NODE_BINARY');
        $name = is_string($configured) && $configured !== '' ? $configured : 'node';
        if (str_contains($name, '/') || str_contains($name, '\\\\')) {
            return is_executable($name) ? $name : null;
        }
        $directories = array_merge(
            explode(PATH_SEPARATOR, (string) (getenv('PATH') ?: '')),
            ['/usr/local/bin', '/usr/bin', '/bin']
        );
        $seen = [];
        foreach ($directories as $directory) {
            $directory = trim($directory);
            if ($directory === '' || isset($seen[$directory])) {
                continue;
            }
            $seen[$directory] = true;
            $candidate = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $name;
            if (is_executable($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    /** Return the only executable path permitted for agent lifecycle commands. */
    public function commandPath(): string { return $this->binary ?? dirname(__DIR__,2).'/bin/myseo-agent'; }

    /** Execute one allowlisted lifecycle command and return a closed result record. */
    public function run(string $command): array
    {
        if (!in_array($command,self::ALLOWED,true)) return ['ok'=>false,'status'=>'rejected','reason'=>'invalid_command'];
        $reason=$this->reason(); if($reason!==null) return ['ok'=>false,'status'=>'unavailable','reason'=>$reason];
        try{$result=is_callable($this->runner)?($this->runner)($command,$this->commandPath()):$this->execute($command);return is_array($result)?array_replace(['ok'=>false,'status'=>'unknown','reason'=>'runner_failed'],$result):['ok'=>false,'status'=>'unknown','reason'=>'runner_failed'];}
        catch(\Throwable){return ['ok'=>false,'status'=>'failed','reason'=>'process_failed'];}
    }

    /** Start the agent through the fixed lifecycle boundary. */
    public function start(): array { return $this->run('start'); }

    /** Stop the agent through the fixed lifecycle boundary. */
    public function stop(): array { return $this->run('stop'); }

    /** Inspect the agent through the fixed lifecycle boundary. */
    public function status(): array { return $this->run('status'); }

    /** Probe loopback health and never treat a status command as a health success. */
    public function health(): array
    {
        if(is_callable($this->healthProbe)){try{$result=($this->healthProbe)();return is_array($result)?$result:['ok'=>false,'reason'=>'health_invalid'];}catch(\Throwable){return ['ok'=>false,'reason'=>'health_failed'];}}
        if(is_callable($this->httpProbe)){try{$result=($this->httpProbe)($this->healthUrl(),$this->headers());return is_array($result)?$result:['ok'=>false,'reason'=>'health_invalid'];}catch(\Throwable){return ['ok'=>false,'reason'=>'health_failed'];}}
        return $this->requestHealth();
    }

    /** Resolve a bounded loopback URL without accepting request-provided hosts. */
    private function healthUrl(): string { return 'http://127.0.0.1:'.($this->port??(int)(getenv('MYSEO_AGENT_PORT')?:4317)).'/health'; }

    /** Build the internal authentication header without exposing its value. */
    private function headers(): array { $token=is_callable($this->internalTokenResolver)?($this->internalTokenResolver)():getenv('MYSEO_INTERNAL_TOKEN'); return is_string($token)&&$token!==''?['X-MySeo-Internal-Token: '.$token]:[]; }

    /** Request and normalize loopback health using cURL or WordPress HTTP APIs. */
    private function requestHealth(): array
    {
        $url=$this->healthUrl();
        if(function_exists('curl_init')){
            $curl=curl_init($url); if($curl===false)return ['ok'=>false,'reason'=>'health_failed'];
            curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>2,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_HTTPHEADER=>$this->headers()]);
            $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
            $decoded=is_string($body)?json_decode($body,true):null;
            return is_array($decoded)&&$status>=200&&$status<300&&($decoded['status']??null)==='ok'&&(($decoded['ready']??true)===true)?['ok'=>true,'status'=>'ok','mcp_ready'=>($decoded['mcp_ready']??false)===true]:['ok'=>false,'status'=>$status?:0,'reason'=>($decoded['reason']??'node_health_not_ready')];
        }
        if(function_exists('wp_remote_get')){
            $response=wp_remote_get($url,['timeout'=>2,'headers'=>$this->headerMap()]);
            if(is_wp_error($response))return ['ok'=>false,'reason'=>'health_failed'];
            $decoded=json_decode((string)wp_remote_retrieve_body($response),true);$status=(int)wp_remote_retrieve_response_code($response);
            return is_array($decoded)&&$status>=200&&$status<300&&($decoded['status']??null)==='ok'?['ok'=>true,'status'=>'ok','mcp_ready'=>($decoded['mcp_ready']??false)===true]:['ok'=>false,'status'=>$status,'reason'=>'health_failed'];
        }
        return ['ok'=>false,'reason'=>'health_failed'];
    }

    /** Convert cURL-style headers into the WordPress HTTP map. */
    private function headerMap(): array { $token=getenv('MYSEO_INTERNAL_TOKEN'); return is_string($token)&&$token!==''?['X-MySeo-Internal-Token'=>$token]:[]; }

    /** Return a closed capability failure reason without shell_exec dependency. */
    private function reason(): ?string
    {
        if (is_callable($this->capabilityProbe)) {
            try {
                $reason = ($this->capabilityProbe)();
                if (is_string($reason) && $reason !== '') {
                    return $reason;
                }
            } catch (\Throwable) {
                return 'proc_open_disabled';
            }
        }
        if(!function_exists('proc_open'))return 'proc_open_disabled';
        return $this->resolveNodeBinary() !== null ? null : 'node_missing';
    }

    /** Execute the fixed CLI with nonblocking pipes and a bounded lifecycle timeout. */
    private function execute(string $command): array
    {
        $descriptor=[1=>['pipe','w'],2=>['pipe','w']];
        $nodeBinary=$this->resolveNodeBinary();
        $argv=$nodeBinary!==null?[$nodeBinary,$this->commandPath(),$command]:[$this->commandPath(),$command];
        $process=@proc_open($argv,$descriptor,$pipes,null,$this->environment());
        if(!is_resource($process))return ['ok'=>false,'status'=>'failed','reason'=>'process_failed'];
        foreach($pipes as $pipe)if(is_resource($pipe))stream_set_blocking($pipe,false);
        $stdout='';$stderr='';$deadline=microtime(true)+2.0;$running=true;
        while($running&&microtime(true)<$deadline){$state=proc_get_status($process);$running=(bool)($state['running']??false);foreach($pipes as $index=>$pipe)if(is_resource($pipe)){$chunk=stream_get_contents($pipe);if(is_string($chunk)){if($index===1)$stdout.=$chunk;else$stderr.=$chunk;}}if($running)usleep(20000);}
        if($running){@proc_terminate($process);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);@proc_close($process);return ['ok'=>false,'status'=>'timeout','reason'=>$command==='start'?'start_timeout':'process_failed'];}
        foreach($pipes as $pipe)if(is_resource($pipe)){$chunk=stream_get_contents($pipe);if(is_string($chunk))$stdout.=$chunk;fclose($pipe);}
        $code=proc_close($process);return ['ok'=>$code===0,'status'=>$code===0?'ok':'failed','reason'=>$code===0?null:'process_failed','output'=>$this->redact($stdout.$stderr)];
    }

    /** Preserve PATH and pass only approved runtime secrets to the child. */
    private function environment(): array
    {
        $env=['PATH'=>(string)(getenv('PATH')?:'')];
        if (is_callable($this->envResolver)) { $resolved=($this->envResolver)(); if (is_array($resolved)) $env=array_merge($env,$resolved['env']??$resolved); }
        $nodeBinary=$this->resolveNodeBinary();
        $directories=explode(PATH_SEPARATOR,(string)($env['PATH']??''));
        if($nodeBinary!==null)$directories[]=dirname($nodeBinary);
        $directories=array_merge($directories,['/usr/local/bin','/usr/bin','/bin']);
        $seen=[];$paths=[];
        foreach($directories as $directory){$directory=trim((string)$directory);if($directory!==''&&!isset($seen[$directory])){$seen[$directory]=true;$paths[]=$directory;}}
        $env['PATH']=implode(PATH_SEPARATOR,$paths);
        if($nodeBinary!==null)$env['MYSEO_NODE_BINARY']=$nodeBinary;
        return $env;
    }

    /** Remove credentials and bound process output before returning it. */
    private function redact(string $text): string
    {
        $text=preg_replace('/(?:Bearer\s+|sk-[A-Za-z0-9_-]+|(?:api|mcp|internal)[_-]?token\s*[=:]\s*)\S+/i','[REDACTED]',$text)??'';return function_exists('mb_substr')?mb_substr($text,0,2000):substr($text,0,2000);
    }
}
